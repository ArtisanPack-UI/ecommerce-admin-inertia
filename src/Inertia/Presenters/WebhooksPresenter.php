<?php

/**
 * Webhooks presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\WebhookDelivery;
use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Webhooks;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;

/**
 * Props of the webhook subscriptions list and a subscription's page
 * (spec §7.8; typed in `@artisanpack-ui/ecommerce-admin-core`'s
 * `types/webhooks`).
 *
 * The rotate, delete and replay confirmations carry one-time action tokens
 * ({@see ActionGuard}) scoped to {@see self::TOKEN_CONTEXT}. A signing secret
 * (a new subscription's, or a rotated one) is flashed once under
 * {@see self::SECRET_SESSION_KEY} and handed to the next page as its
 * `revealedSecret` prop; it is never read back from the database for display.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class WebhooksPresenter
{
    /**
     * The context the screens' action tokens are scoped to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'webhooks';

    /**
     * The session key a secret to show once is flashed under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SECRET_SESSION_KEY = 'ecommerce-admin-inertia.webhooks.secret';

    /**
     * Flashes a secret for the next page to show once.
     *
     * @since 1.0.0
     *
     * @param  string  $secret  The secret.
     *
     * @return void
     */
    public static function revealSecret( string $secret ): void
    {
        session()->flash( self::SECRET_SESSION_KEY, $secret );
    }

    /**
     * The secret flashed for this page, removed from the session.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    public static function pullSecret(): ?string
    {
        $secret = session()->pull( self::SECRET_SESSION_KEY );

        return is_string( $secret ) && '' !== $secret ? $secret : null;
    }

    /**
     * A subscription's form values.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription  $subscription  The subscription.
     *
     * @return array{name: string, url: string, events: array<int, string>, is_active: bool}
     */
    public static function form( WebhookSubscription $subscription ): array
    {
        return [
            'name'      => (string) $subscription->name,
            'url'       => (string) $subscription->url,
            'events'    => array_values( array_map( 'strval', (array) $subscription->events ) ),
            'is_active' => (bool) $subscription->is_active,
        ];
    }

    /**
     * A new subscription's form values.
     *
     * @since 1.0.0
     *
     * @return array{name: string, url: string, events: array<int, string>, is_active: bool}
     */
    public static function blankForm(): array
    {
        return [ 'name' => '', 'url' => '', 'events' => [], 'is_active' => true ];
    }

    /**
     * A subscription's events as its badges show them: All events, or each
     * event.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription  $subscription  The subscription.
     *
     * @return array{all: bool, events: array<int, string>}
     */
    public static function events( WebhookSubscription $subscription ): array
    {
        $events = array_values( array_map( 'strval', (array) $subscription->events ) );

        return [
            'all'    => in_array( WebhookSubscription::ALL_EVENTS, $events, true ),
            'events' => array_values( array_filter( $events, static fn ( string $event ): bool => WebhookSubscription::ALL_EVENTS !== $event ) ),
        ];
    }

    /**
     * A subscription's state badge.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription  $subscription  The subscription.
     *
     * @return array{active: bool, label: string, color: string}
     */
    public static function state( WebhookSubscription $subscription ): array
    {
        $active = (bool) $subscription->is_active;

        return [
            'active' => $active,
            'label'  => $active ? __( 'Active' ) : __( 'Disabled' ),
            'color'  => $active ? 'success' : 'warning',
        ];
    }

    /**
     * A moment on the webhook screens (typed as `TimeProps`), with the full
     * date in the screens' format, or null.
     *
     * @since 1.0.0
     *
     * @param  DateTimeInterface|null  $date  The moment.
     *
     * @return array{iso: string, relative: string, full: string}|null
     */
    public static function time( ?DateTimeInterface $date ): ?array
    {
        if ( null === $date ) {
            return null;
        }

        $carbon = Carbon::instance( $date );

        return [
            'iso'      => $carbon->toIso8601String(),
            'relative' => $carbon->diffForHumans(),
            'full'     => Webhooks::dateTime( $carbon ),
        ];
    }

    /**
     * The confirmation of rotating a subscription's secret, or null when the
     * user may not.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription   $subscription  The subscription.
     * @param  Authenticatable|null  $user          The user.
     *
     * @return array{title: string, token: string, url: string}|null
     */
    public static function rotation( WebhookSubscription $subscription, ?Authenticatable $user ): ?array
    {
        if ( ! Authorization::allows( $user, 'webhookSubscription.update', $subscription ) ) {
            return null;
        }

        return [
            'title' => __( 'Rotate the secret of ":name"?', [ 'name' => $subscription->name ] ),
            'token' => ActionGuard::issue( self::TOKEN_CONTEXT, 'rotate', $subscription ),
            'url'   => AdminRoutes::url( 'webhooks.rotate', [ 'subscription' => $subscription->getKey() ] ),
        ];
    }

    /**
     * The confirmation of deleting a subscription, or null when the user may
     * not.
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription   $subscription  The subscription.
     * @param  Authenticatable|null  $user          The user.
     *
     * @return array{title: string, token: string, url: string}|null
     */
    public static function deletion( WebhookSubscription $subscription, ?Authenticatable $user ): ?array
    {
        if ( ! Authorization::allows( $user, 'webhookSubscription.delete', $subscription ) ) {
            return null;
        }

        return [
            'title' => __( 'Delete ":name"?', [ 'name' => $subscription->name ] ),
            'token' => ActionGuard::issue( self::TOKEN_CONTEXT, 'delete', $subscription ),
            'url'   => AdminRoutes::url( 'webhooks.destroy', [ 'subscription' => $subscription->getKey() ] ),
        ];
    }

    /**
     * A subscription's page (the props besides the deliveries table).
     *
     * @since 1.0.0
     *
     * @param  WebhookSubscription   $subscription  The subscription.
     * @param  Authenticatable|null  $user          The user.
     *
     * @return array<string, mixed>
     */
    public static function subscription( WebhookSubscription $subscription, ?Authenticatable $user ): array
    {
        $canUpdate = Authorization::allows( $user, 'webhookSubscription.update', $subscription );
        $failures  = (int) $subscription->consecutive_failures;
        $id        = $subscription->getKey();
        $hasIndex  = AdminRoutes::has( 'webhooks.index' );

        return [
            'subscription' => [
                'id'                  => (int) $id,
                'name'                => (string) $subscription->name,
                'url'                 => (string) $subscription->url,
                'events'              => self::events( $subscription ),
                'state'               => self::state( $subscription ),
                'lastSuccess'         => self::time( $subscription->last_success_at ),
                'lastFailure'         => self::time( $subscription->last_failure_at ),
                'consecutiveFailures' => $failures,
            ],
            'disabled'     => $subscription->is_active ? null : [
                'byEngine'    => Webhooks::disabledByEngine( $subscription ),
                'title'       => Webhooks::disabledByEngine( $subscription )
                    ? trans_choice( 'Disabled after :count failed delivery in a row|Disabled after :count failed deliveries in a row', $failures, [ 'count' => $failures ] )
                    : __( 'This subscription is disabled' ),
                'description' => __( 'No events are sent while it is disabled. Re-enable it to resume deliveries and replays.' ),
            ],
            'canUpdate'    => $canUpdate,
            'parkedCount'  => $subscription->is_active ? Webhooks::parkedCount( $subscription ) : 0,
            'rotate'       => self::rotation( $subscription, $user ),
            'urls'         => [
                'index'      => $hasIndex ? AdminRoutes::url( 'webhooks.index' ) : null,
                'edit'       => $hasIndex && $canUpdate ? AdminRoutes::url( 'webhooks.index', [ 'edit' => $id ] ) : null,
                'enable'     => $canUpdate ? AdminRoutes::url( 'webhooks.enable', [ 'subscription' => $id ] ) : null,
                'sendMissed' => $canUpdate ? AdminRoutes::url( 'webhooks.send-missed', [ 'subscription' => $id ] ) : null,
            ],
        ];
    }

    /**
     * A delivery's status badge: the status, its color and icon, and the
     * endpoint's HTTP code when there is one.
     *
     * @since 1.0.0
     *
     * @param  WebhookDelivery  $delivery  The delivery.
     *
     * @return array{status: string, label: string, color: string, icon: string, httpStatus: string|null}
     */
    public static function deliveryStatus( WebhookDelivery $delivery ): array
    {
        $status = Webhooks::status( $delivery );

        return [
            'status'     => $status,
            'label'      => Webhooks::statusLabel( $status ),
            'color'      => Webhooks::statusColor( $status ),
            'icon'       => match ( $status ) {
                'delivered' => 'check',
                'pending'   => 'clock',
                'retrying'  => 'refresh-cw',
                default     => 'circle-x',
            },
            'httpStatus' => null === $delivery->response_status ? null : __( 'HTTP :status', [ 'status' => (int) $delivery->response_status ] ),
        ];
    }

    /**
     * When a pending or retrying delivery is tried next ("now" once that is
     * past), or null once it is delivered or has failed.
     *
     * @since 1.0.0
     *
     * @param  WebhookDelivery  $delivery  The delivery.
     *
     * @return array{iso: string, relative: string, full: string}|null
     */
    public static function nextRetry( WebhookDelivery $delivery ): ?array
    {
        $time = in_array( Webhooks::status( $delivery ), [ 'pending', 'retrying' ], true ) ? self::time( $delivery->next_retry_at ) : null;

        if ( null !== $time && $delivery->next_retry_at->isPast() ) {
            $time['relative'] = __( 'now' );
        }

        return $time;
    }

    /**
     * A delivery's drawer (typed as `WebhookDeliveryDrawer` in `-core`): its
     * facts, payload and response, and Replay when the user may replay.
     *
     * @since 1.0.0
     *
     * @param  WebhookDelivery       $delivery      The delivery.
     * @param  WebhookSubscription   $subscription  Its subscription.
     * @param  Authenticatable|null  $user          The user.
     *
     * @return array<string, mixed>
     */
    public static function delivery( WebhookDelivery $delivery, WebhookSubscription $subscription, ?Authenticatable $user ): array
    {
        $canReplay = Authorization::allows( $user, 'webhookSubscription.update', $subscription );
        $body      = $delivery->response_body;

        return [
            'id'          => (int) $delivery->id,
            'title'       => __( 'Delivery :id (:event)', [ 'id' => $delivery->id, 'event' => $delivery->event ] ),
            'event'       => (string) $delivery->event,
            'status'      => self::deliveryStatus( $delivery ),
            'attempts'    => (int) $delivery->attempts,
            'nextRetry'   => self::nextRetry( $delivery ),
            'deliveredAt' => self::time( $delivery->delivered_at ),
            'payload'     => (string) json_encode( (array) $delivery->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            'response'    => null === $delivery->response_status && ( null === $body || '' === $body ) ? null : [
                'status' => null === $delivery->response_status ? __( 'No status code' ) : __( 'HTTP :status', [ 'status' => (int) $delivery->response_status ] ),
                'body'   => null === $body || '' === $body ? null : (string) $body,
            ],
            'replay'      => $canReplay ? [
                'blocked' => ! $subscription->is_active,
                'token'   => ActionGuard::issue( self::TOKEN_CONTEXT, 'replay', $delivery ),
                'url'     => AdminRoutes::url( 'webhooks.deliveries.replay', [ 'subscription' => $subscription->getKey(), 'delivery' => $delivery->getKey() ] ),
            ] : null,
        ];
    }
}
