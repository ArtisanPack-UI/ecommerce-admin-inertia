<?php

/**
 * Webhook subscriptions controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\Ecommerce\Services\WebhookSubscriptionService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Webhooks\SaveWebhookSubscriptionRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\WebhooksPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Support\Webhooks;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use ArtisanPackUI\EcommerceAdminInertia\Tables\WebhookDeliveriesTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\WebhookSubscriptionsTable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The webhook subscriptions list (`EcommerceAdmin/Webhooks/Index`) and a
 * subscription's page (`EcommerceAdmin/Webhooks/Show`), spec §7.8.
 *
 * - Create and edit happen in a drawer on the list; `?edit={id}` opens it on
 *   a subscription the user may edit (the detail page's Edit links there).
 * - The engine generates the signing secret on create, and "Rotate secret"
 *   replaces it once per confirmation token. Either way the new secret is
 *   shown once, as the next page's `revealedSecret` prop, in a page whose
 *   history entry Inertia encrypts.
 * - A disabled subscription can be re-enabled (the engine resets its failure
 *   count), and an active one's parked deliveries sent again ("Send missed
 *   deliveries"), which re-enabling doesn't do on its own.
 * - Deleting takes its confirmation's token; the deliveries go with it.
 *
 * The deliveries log, its drawer and replay are
 * {@see WebhookDeliveriesController}'s.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class WebhooksController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The subscriptions list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', WebhookSubscription::class );

        $user    = $request->user();
        $table   = $this->resourceTable( $request )->props( TableState::fromRequest( $request ) );
        $editing = $this->editing( $request );
        $shown   = (array) ( $editing['form']['events'] ?? [] );

        // Events a listed subscription has that the config no longer names
        // stay selectable, so editing it doesn't drop them.
        foreach ( $table['rows'] as $row ) {
            $shown = [ ...$shown, ...(array) ( $row['form']['events'] ?? [] ) ];
        }

        return $this->render( Pages::WEBHOOKS_INDEX, [
            'table'        => $table,
            'canCreate'    => $this->canEcommerce( 'create', WebhookSubscription::class ),
            'canUpdate'    => Authorization::allows( $user, 'webhookSubscription.update' ),
            'canDelete'    => Authorization::allows( $user, 'webhookSubscription.delete' ),
            'editing'      => $editing,
            'eventOptions' => ControlOptions::from( Webhooks::eventOptions( $shown ) ),
            'defaults'     => WebhooksPresenter::blankForm(),
            'urls'         => [ 'store' => AdminRoutes::url( 'webhooks.store' ) ],
        ] );
    }

    /**
     * Creates a subscription and shows its secret once.
     *
     * @since 1.0.0
     *
     * @param  SaveWebhookSubscriptionRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveWebhookSubscriptionRequest $request ): RedirectResponse
    {
        $created = app( WebhookSubscriptionService::class )->create( $request->subscriptionData() );

        if ( null === $created ) {
            Toasts::error( __( 'The subscription was not created.' ), __( 'A store extension refused it.' ) );

            return back( 303 );
        }

        WebhooksPresenter::revealSecret( (string) $created->secret );
        Toasts::success( __( 'Subscription ":name" created.', [ 'name' => $created->name ] ) );

        return back( 303 );
    }

    /**
     * Saves a subscription. Its secret is left alone. One deleted while it
     * was being edited is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveWebhookSubscriptionRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveWebhookSubscriptionRequest $request ): RedirectResponse
    {
        $subscription = $request->subscription();

        if ( null === $subscription ) {
            Toasts::warning( __( 'This subscription was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        app( WebhookSubscriptionService::class )->update( $subscription, $request->subscriptionData() );

        Toasts::success( __( 'Subscription ":name" saved.', [ 'name' => $subscription->name ] ) );

        return back( 303 );
    }

    /**
     * Deletes a subscription and its deliveries, once per token.
     *
     * @since 1.0.0
     *
     * @param  Request  $request       The request, with `token`.
     * @param  string   $subscription  The subscription id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $subscription ): RedirectResponse
    {
        $model = WebhookSubscription::query()->find( (int) $subscription );

        $this->authorizeEcommerceAbility( 'webhookSubscription.delete', $model );

        if ( null === $model ) {
            return back( 303 );
        }

        $name    = (string) $model->name;
        $deleted = ActionGuard::run(
            (string) $request->input( 'token' ),
            WebhooksPresenter::TOKEN_CONTEXT,
            'delete',
            static function () use ( $model ): bool {
                $model->delete();

                return true;
            },
            $model,
        );

        if ( true === $deleted ) {
            Toasts::success( __( 'Subscription ":name" deleted.', [ 'name' => $name ] ) );
        }

        return back( 303 );
    }

    /**
     * Replaces a subscription's signing secret, once per token, and shows the
     * new one once.
     *
     * @since 1.0.0
     *
     * @param  Request  $request       The request, with `token`.
     * @param  string   $subscription  The subscription id.
     *
     * @return RedirectResponse
     */
    public function rotate( Request $request, string $subscription ): RedirectResponse
    {
        $model = WebhookSubscription::query()->find( (int) $subscription );

        $this->authorizeEcommerceAbility( 'webhookSubscription.update', $model );

        if ( null === $model ) {
            return back( 303 );
        }

        $secret  = Webhooks::newSecret();
        $rotated = ActionGuard::run(
            (string) $request->input( 'token' ),
            WebhooksPresenter::TOKEN_CONTEXT,
            'rotate',
            static function () use ( $model, $secret ): bool {
                app( WebhookSubscriptionService::class )->update( $model, [ 'secret' => $secret ] );

                return true;
            },
            $model,
        );

        if ( true === $rotated ) {
            WebhooksPresenter::revealSecret( $secret );
            Toasts::success( __( 'Secret rotated for ":name".', [ 'name' => $model->name ] ), __( 'Update the receiving endpoint with the new secret.' ) );
        }

        return back( 303 );
    }

    /**
     * Switches a disabled subscription back on; the engine resets its
     * failure count. Says how many deliveries it missed while it was off.
     *
     * @since 1.0.0
     *
     * @param  string  $subscription  The subscription id.
     *
     * @return RedirectResponse
     */
    public function enable( string $subscription ): RedirectResponse
    {
        $model = WebhookSubscription::query()->find( (int) $subscription );

        $this->authorizeEcommerceAbility( 'webhookSubscription.update', $model );

        if ( null === $model || $model->is_active ) {
            return back( 303 );
        }

        app( WebhookSubscriptionService::class )->update( $model, [ 'is_active' => true ] );

        $parked = Webhooks::parkedCount( $model );

        Toasts::success(
            __( 'Subscription ":name" re-enabled.', [ 'name' => $model->name ] ),
            0 === $parked ? null : trans_choice( ':count delivery was missed while it was off. Use "Send missed deliveries" to send it.|:count deliveries were missed while it was off. Use "Send missed deliveries" to send them.', $parked, [ 'count' => $parked ] ),
        );

        return back( 303 );
    }

    /**
     * Puts an active subscription's parked deliveries back on the retry
     * schedule, so the retry sweep sends what it missed while it was off.
     *
     * @since 1.0.0
     *
     * @param  string  $subscription  The subscription id.
     *
     * @return RedirectResponse
     */
    public function sendMissed( string $subscription ): RedirectResponse
    {
        $model = WebhookSubscription::query()->find( (int) $subscription );

        $this->authorizeEcommerceAbility( 'webhookSubscription.update', $model );

        if ( null === $model ) {
            return back( 303 );
        }

        if ( ! $model->is_active ) {
            Toasts::warning( __( 'This subscription is disabled.' ), __( 'Re-enable it before sending its missed deliveries.' ) );

            return back( 303 );
        }

        $requeued = app( WebhookSubscriptionService::class )->replayParked( $model );

        if ( 0 === $requeued ) {
            Toasts::warning( __( 'There are no missed deliveries to send.' ) );

            return back( 303 );
        }

        Toasts::success(
            trans_choice( ':count missed delivery queued.|:count missed deliveries queued.', $requeued, [ 'count' => $requeued ] ),
            __( 'They are sent on the next retry run.' ),
        );

        return back( 303 );
    }

    /**
     * A subscription's page: its details and deliveries log.
     *
     * @since 1.0.0
     *
     * @param  Request  $request       The request.
     * @param  string   $subscription  The subscription id.
     *
     * @return Response
     */
    public function show( Request $request, string $subscription ): Response
    {
        $this->authorizeEcommerce( 'viewAny', WebhookSubscription::class );

        $model = WebhookSubscription::query()->find( (int) $subscription ) ?? abort( 404 );

        return $this->render( Pages::WEBHOOKS_SHOW, [
            ...WebhooksPresenter::subscription( $model, $request->user() ),
            'table' => ( new WebhookDeliveriesTable( (int) $model->id ) )->props( TableState::fromRequest( $request ) ),
        ] );
    }

    /**
     * The subscriptions table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new WebhookSubscriptionsTable();
    }

    /**
     * Renders a webhook page with the secret flashed for it, if any.
     *
     * A page that carries a secret has its history entry encrypted. The flag
     * is set on this response alone: `Inertia::encryptHistory()` would set
     * it on the shared response factory, which outlives the request in a
     * long-running server and in tests.
     *
     * @since 1.0.0
     *
     * @param  string                $page   The page name.
     * @param  array<string, mixed>  $props  The props.
     *
     * @return Response
     */
    private function render( string $page, array $props ): Response
    {
        $secret   = WebhooksPresenter::pullSecret();
        $response = Inertia::render( $page, [ ...$props, 'revealedSecret' => $secret ] );

        if ( null !== $secret ) {
            ( function (): void {
                $this->encryptHistory = true;
            } )->call( $response );
        }

        return $response;
    }

    /**
     * The subscription `?edit=` opens the drawer on: a number naming one the
     * user may edit, or null.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return array{id: int, form: array<string, mixed>, url: string}|null
     */
    private function editing( Request $request ): ?array
    {
        $id = $request->query( 'edit' );

        if ( ! is_string( $id ) || ! ctype_digit( trim( $id ) ) ) {
            return null;
        }

        $subscription = WebhookSubscription::query()->find( (int) trim( $id ) );

        if ( null === $subscription || ! Authorization::allows( $request->user(), 'webhookSubscription.update', $subscription ) ) {
            return null;
        }

        return [
            'id'   => (int) $subscription->id,
            'form' => WebhooksPresenter::form( $subscription ),
            'url'  => AdminRoutes::url( 'webhooks.update', [ 'subscription' => $subscription->id ] ),
        ];
    }
}
