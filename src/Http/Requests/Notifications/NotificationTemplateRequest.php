<?php

/**
 * Base request of the notification template editor.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Notifications;

use ArtisanPackUI\Ecommerce\Models\NotificationTemplate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A write on one notification template (`{template}`): needs `update` on
 * it, and answers 404 when it is gone. On its own (with no fields) it
 * resets the template to its default copy.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class NotificationTemplateRequest extends FormRequest
{
    /**
     * The template, loaded once per request.
     *
     * @since 1.0.0
     *
     * @var NotificationTemplate|null
     */
    private ?NotificationTemplate $loadedTemplate = null;

    /**
     * The template; 404 when it is gone.
     *
     * @since 1.0.0
     *
     * @return NotificationTemplate
     */
    public function template(): NotificationTemplate
    {
        if ( null === $this->loadedTemplate ) {
            $this->loadedTemplate = NotificationTemplate::query()->find( (int) $this->route( 'template' ) ) ?? abort( 404 );
        }

        return $this->loadedTemplate;
    }

    /**
     * Whether the user may update the template.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        if ( null === NotificationTemplate::query()->find( (int) $this->route( 'template' ) ) && $gate->denies( 'viewAny', NotificationTemplate::class ) ) {
            return false;
        }

        return $gate->allows( 'update', $this->template() );
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * The field names in messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'subject'      => __( 'subject' ),
            'body'         => __( 'body' ),
            'preview_json' => __( 'preview data' ),
            'locale'       => __( 'language' ),
            'is_active'    => __( 'active' ),
        ];
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
