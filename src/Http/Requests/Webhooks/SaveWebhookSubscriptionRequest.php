<?php

/**
 * Request to create or edit a webhook subscription.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Webhooks;

use ArtisanPackUI\Ecommerce\Http\Requests\Api\V1\WebhookSubscriptionRequest;
use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * Creates a subscription, or edits one (`{subscription}`): `name`, `url`,
 * `events` and `is_active`. The signing secret is never sent; the engine
 * generates it on create.
 *
 * The engine's URL rules (HTTPS unless insecure URLs are allowed; no private
 * or loopback hosts) come from `WebhookSubscriptionRequest::baseRules()`, so
 * they surface as field errors. Creating needs `create` on subscriptions;
 * editing needs `webhookSubscription.update` on the subscription, or `create`
 * when it was deleted meanwhile (the controller then refuses to recreate it).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveWebhookSubscriptionRequest extends FormRequest
{
    /**
     * The subscription being edited, or null (creating, or deleted).
     *
     * @since 1.0.0
     *
     * @return WebhookSubscription|null
     */
    public function subscription(): ?WebhookSubscription
    {
        $id = $this->route( 'subscription' );

        return null === $id ? null : WebhookSubscription::query()->find( (int) $id );
    }

    /**
     * Whether the request edits a subscription (rather than creating one).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function isUpdate(): bool
    {
        return null !== $this->route( 'subscription' );
    }

    /**
     * Whether the user may save the subscription.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $subscription = $this->subscription();

        if ( null === $subscription ) {
            return Gate::forUser( $this->user() )->allows( 'create', WebhookSubscription::class );
        }

        return Authorization::allows( $this->user(), 'webhookSubscription.update', $subscription );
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
        $base = WebhookSubscriptionRequest::baseRules();

        return [
            'name'      => [ 'required', ...$base['name'] ],
            'url'       => [ 'required', ...$base['url'] ],
            'events'    => [ 'required', ...$base['events'] ],
            'events.*'  => [ 'distinct', ...$base['events.*'] ],
            'is_active' => [ 'boolean' ],
        ];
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
            'name'      => __( 'name' ),
            'url'       => __( 'URL' ),
            'events'    => __( 'events' ),
            'events.*'  => __( 'event' ),
            'is_active' => __( 'active' ),
        ];
    }

    /**
     * The values to save. A form that leaves out `is_active` keeps the
     * subscription's stored state (on for a new one).
     *
     * @since 1.0.0
     *
     * @return array{name: string, url: string, events: array<int, string>, is_active: bool}
     */
    public function subscriptionData(): array
    {
        return [
            'name'      => trim( (string) $this->validated( 'name' ) ),
            'url'       => trim( (string) $this->validated( 'url' ) ),
            'events'    => array_values( array_map( 'strval', (array) $this->validated( 'events' ) ) ),
            'is_active' => $this->boolean( 'is_active', $this->subscription()?->is_active ?? true ),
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
