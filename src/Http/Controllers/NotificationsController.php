<?php

/**
 * Notification templates controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\NotificationTemplateException;
use ArtisanPackUI\Ecommerce\Mail\NotificationTemplateMail;
use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use ArtisanPackUI\Ecommerce\Services\NotificationTemplateService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications\AddNotificationTranslationRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications\NotificationTemplateRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications\NotificationTemplateSourceRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications\SaveNotificationTemplateRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications\UpdateNotificationActiveRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Notifications\NotificationTemplatesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Notifications\TemplateEditor;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\NotificationTemplates;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * The notification templates list (`EcommerceAdmin/Notifications/Index`) and
 * editor (`EcommerceAdmin/Notifications/Edit`), spec §7.8.
 *
 * - The list syncs the engine's catalog once per deploy, so every registered
 *   template has a default-locale row, and filters by `?channel=` and
 *   `?locale=`.
 * - The editor's live preview is `POST notifications/{template}/preview`
 *   (JSON). It renders the unsaved sources against the preview data through
 *   `NotificationTemplateService::preview()`, so sandbox and
 *   undeclared-variable errors show as they are typed. Saving runs the same
 *   checks and is refused while any remain; a failed save sends back every
 *   error, not only the first in each field, in the `saveErrors` prop.
 * - Turning a template on or off, resetting it to the catalog's copy, adding
 *   a translation (copied from the current one) and mailing the unsaved
 *   preview to the signed-in admin are their own writes.
 *
 * Every write needs `update` on the template; the screens need `viewAny`
 * and `view`. The HTML preview is shown in a sandboxed iframe by the page,
 * so template markup can never run script in the admin.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class NotificationsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The session key a failed save's errors are flashed under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SAVE_ERRORS_KEY = 'ecommerce-admin-inertia.notifications.save-errors';

    /**
     * The notification templates list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', NotificationTemplate::class );

        NotificationTemplates::syncOnce();

        return Inertia::render( Pages::NOTIFICATIONS_INDEX, NotificationTemplatesPresenter::index(
            self::filterValue( $request->query( 'channel' ) ),
            self::filterValue( $request->query( 'locale' ) ),
        ) );
    }

    /**
     * A template's editor, with the preview of its stored copy.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  string   $template  The template id.
     *
     * @return Response
     */
    public function edit( Request $request, string $template ): Response
    {
        $model = NotificationTemplate::query()->find( (int) $template );

        if ( null === $model ) {
            $this->authorizeEcommerce( 'viewAny', NotificationTemplate::class );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        $form       = NotificationTemplatesPresenter::form( $model );
        $saveErrors = $request->session()->get( self::SAVE_ERRORS_KEY, [] );

        return Inertia::render( Pages::NOTIFICATIONS_EDIT, NotificationTemplatesPresenter::edit(
            $model,
            $this->canEcommerce( 'update', $model ),
            TemplateEditor::preview( $model, $form['subject'], $form['body'], $form['preview_json'], $this->actorId() ),
            is_array( $saveErrors ) ? array_values( $saveErrors ) : [],
        ) );
    }

    /**
     * Renders the unsaved sources (JSON, typed as `NotificationPreview`).
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplateSourceRequest  $request  The request.
     *
     * @return JsonResponse
     */
    public function preview( NotificationTemplateSourceRequest $request ): JsonResponse
    {
        $template = $request->template();

        return new JsonResponse( NotificationTemplatesPresenter::preview(
            $template,
            TemplateEditor::preview( $template, $request->source( 'subject' ), $request->source( 'body' ), $request->source( 'preview_json' ), $this->actorId() ),
        ) );
    }

    /**
     * Saves the subject, body and preview data.
     *
     * @since 1.0.0
     *
     * @param  SaveNotificationTemplateRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveNotificationTemplateRequest $request ): RedirectResponse
    {
        $template = $request->template();
        $subject  = $request->source( 'subject' );
        $body     = $request->source( 'body' );
        $json     = $request->source( 'preview_json' );
        $limit    = TemplateEditor::limitError( $subject, $body, $json );

        if ( null !== $limit ) {
            return $this->saveFailed( $request, [ $limit ] );
        }

        $data = TemplateEditor::previewData( $json );

        if ( null === $data ) {
            return $this->saveFailed( $request, [ TemplateEditor::notAnObject() ] );
        }

        $attributes = [ 'body' => $body, 'preview_data' => $data ];

        if ( TemplateEditor::hasSubject( $template ) ) {
            $attributes['subject'] = $subject;
        }

        try {
            app( NotificationTemplateService::class )->update( $template, $attributes );
        } catch ( NotificationTemplateException $exception ) {
            Toasts::error( __( 'The template was not saved.' ), __( 'Fix the errors shown under the fields.' ) );

            return $this->saveFailed( $request, TemplateEditor::errorsFrom( $exception ) );
        }

        Toasts::success( __( 'Template saved.' ) );

        return back( 303 );
    }

    /**
     * Turns the template on or off.
     *
     * @since 1.0.0
     *
     * @param  UpdateNotificationActiveRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function active( UpdateNotificationActiveRequest $request ): RedirectResponse
    {
        $active = $request->boolean( 'is_active' );

        app( NotificationTemplateService::class )->update( $request->template(), [ 'is_active' => $active ] );

        Toasts::success( $active ? __( 'Template turned on.' ) : __( 'Template turned off. It will not be sent.' ) );

        return back( 303 );
    }

    /**
     * Restores the catalog's default subject and body for the template's
     * locale.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplateRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function reset( NotificationTemplateRequest $request ): RedirectResponse
    {
        $template   = $request->template();
        $definition = $template->definition();

        if ( null === $definition ) {
            Toasts::error( __( 'This template has no default copy.' ) );

            return back( 303 );
        }

        $locale     = (string) $template->locale;
        $attributes = [ 'body' => $definition->defaultBody( $locale ) ];

        if ( TemplateEditor::hasSubject( $template ) ) {
            $attributes['subject'] = $definition->defaultSubject( $locale );
        }

        try {
            app( NotificationTemplateService::class )->update( $template, $attributes );
        } catch ( NotificationTemplateException $exception ) {
            return $this->saveFailed( $request, TemplateEditor::errorsFrom( $exception ) );
        }

        Toasts::success( __( 'Template reset to the default copy.' ) );

        return back( 303 );
    }

    /**
     * Adds a translation in `locale`, copied from this one, and opens it.
     *
     * @since 1.0.0
     *
     * @param  AddNotificationTranslationRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function storeTranslation( AddNotificationTranslationRequest $request ): RedirectResponse
    {
        $template = $request->template();

        $copy = NotificationTemplate::query()->createOrFirst(
            [ 'key' => $template->key, 'channel' => $template->channel, 'locale' => (string) $request->validated( 'locale' ) ],
            [
                'subject'      => $template->subject,
                'body'         => $template->body,
                'variables'    => $template->variables,
                'preview_data' => $template->preview_data,
                'is_active'    => $template->is_active,
            ],
        );

        Toasts::success( __( 'Translation added. Edit it below.' ) );

        return redirect( AdminRoutes::url( 'notifications.edit', [ 'template' => $copy->id ] ), 303 );
    }

    /**
     * Mails the unsaved preview to the signed-in admin.
     *
     * @since 1.0.0
     *
     * @param  NotificationTemplateSourceRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function test( NotificationTemplateSourceRequest $request ): RedirectResponse
    {
        $template = $request->template();
        $user     = $request->user();
        $email    = is_object( $user ) ? (string) ( $user->email ?? '' ) : '';

        if ( 'mail' !== $template->channel ) {
            Toasts::error( __( 'Only email templates can be sent as a test.' ) );

            return back( 303 );
        }

        if ( '' === $email || false === filter_var( $email, FILTER_VALIDATE_EMAIL ) ) {
            Toasts::error( __( 'Your account has no email address to send the test to.' ) );

            return back( 303 );
        }

        $preview = TemplateEditor::preview( $template, $request->source( 'subject' ), $request->source( 'body' ), $request->source( 'preview_json' ), $this->actorId() );

        if ( [] !== $preview['errors'] ) {
            Toasts::error( __( 'The test was not sent.' ), __( 'Fix the errors shown under the fields first.' ) );

            return back( 303 );
        }

        $key = TemplateEditor::TEST_LIMITER . $this->actorId();

        if ( RateLimiter::tooManyAttempts( $key, TemplateEditor::TEST_SENDS_PER_MINUTE ) ) {
            Toasts::warning(
                __( 'Too many test emails.' ),
                __( 'Try again in :seconds seconds.', [ 'seconds' => RateLimiter::availableIn( $key ) ] ),
            );

            return back( 303 );
        }

        RateLimiter::hit( $key, 60 );

        try {
            Mail::to( $email )->send( new NotificationTemplateMail(
                (string) $template->key,
                __( '[Test] :subject', [ 'subject' => (string) $preview['subject'] ] ),
                $preview['body'],
            ) );
        } catch ( Throwable $exception ) {
            report( $exception );
            Toasts::error( __( 'The test email could not be sent.' ), __( 'Check the mail settings and try again.' ) );

            return back( 303 );
        }

        Toasts::success( __( 'Test sent to :email.', [ 'email' => $email ] ) );

        return back( 303 );
    }

    /**
     * Sends the editor back with a failed save's errors: the first of each
     * field in the error bag, and every one in the `saveErrors` prop.
     *
     * @since 1.0.0
     *
     * @param  Request                                                            $request  The request.
     * @param  array<int, array{field: string, message: string, line: int|null}>  $errors   The errors.
     *
     * @return RedirectResponse
     */
    private function saveFailed( Request $request, array $errors ): RedirectResponse
    {
        $request->session()->flash( self::SAVE_ERRORS_KEY, $errors );

        return back( 303 )->withErrors( TemplateEditor::messagesByField( $errors ) );
    }

    /**
     * A list filter's value from the query string, or an empty string.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return string
     */
    private static function filterValue( mixed $value ): string
    {
        return is_string( $value ) ? mb_substr( trim( $value ), 0, 64 ) : '';
    }
}
