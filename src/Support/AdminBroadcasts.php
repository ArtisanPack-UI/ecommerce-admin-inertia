<?php

/**
 * Real-time admin broadcasts.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

/**
 * The engine's admin broadcasts on `private-ecommerce.admin` (spec §5.5).
 *
 * The engine re-broadcasts order, payment, stock, and review events on that
 * channel when `artisanpack.ecommerce.graphql.subscriptions` is on. The React
 * and Vue admins subscribe with Laravel Echo, from the `ecommerceAdmin.realtime`
 * shared prop ({@see self::props()}), only when:
 *
 * - `artisanpack.ecommerce-admin-inertia.realtime.enabled` is on (it is
 *   off by default);
 * - the engine broadcasts, so its channel is registered; and
 * - the user passes the channel's own check (`order`, `product`, and
 *   `webhookSubscription` `viewAny`), so the subscription is not refused.
 *
 * Otherwise the prop says `enabled: false`, no listener is registered and
 * the page behaves exactly as it does without Echo. On a broadcast a screen
 * reloads the props its `broadcasts` prop lists, sending the event's name in
 * the {@see self::HEADER} header.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class AdminBroadcasts
{
    /**
     * The private channel name, without the `private-` prefix.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CHANNEL = 'ecommerce.admin';

    /**
     * An order changed system status.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ORDER_STATUS_CHANGED = 'orderStatusChanged';

    /**
     * An order's payment succeeded — a new paid order.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PAYMENT_SUCCEEDED = 'paymentSucceeded';

    /**
     * Stock was adjusted.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STOCK_CHANGED = 'stockChanged';

    /**
     * A review was submitted.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REVIEW_SUBMITTED = 'reviewSubmitted';

    /**
     * Every broadcast the admin listens for.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const EVENTS = [
        self::ORDER_STATUS_CHANGED,
        self::PAYMENT_SUCCEEDED,
        self::STOCK_CHANGED,
        self::REVIEW_SUBMITTED,
    ];

    /**
     * The header a broadcast reload names its broadcast in.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const HEADER = 'X-Ecommerce-Admin-Broadcast';

    /**
     * Overrides whether rebing/graphql-laravel counts as installed, in tests.
     *
     * @since 1.0.0
     *
     * @var bool|null
     */
    private static ?bool $fakeGraphQl = null;

    /**
     * Whether the user's screens subscribe to the admin channel.
     *
     * The engine registers the `ecommerce.admin` channel only when
     * rebing/graphql-laravel is installed, so without it nothing subscribes
     * (the channel would answer every subscription with a 403).
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return bool
     */
    public static function enabled( ?Authenticatable $user ): bool
    {
        return null !== $user
            && (bool) config( 'artisanpack.ecommerce-admin-inertia.realtime.enabled', false )
            && (bool) config( 'artisanpack.ecommerce.graphql.subscriptions', false )
            && self::graphQlInstalled()
            && Authorization::allows( $user, 'order.viewAny' )
            && Authorization::allows( $user, 'product.viewAny' )
            && Authorization::allows( $user, 'webhookSubscription.viewAny' );
    }

    /**
     * Whether rebing/graphql-laravel is installed.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public static function graphQlInstalled(): bool
    {
        return self::$fakeGraphQl ?? class_exists( 'Rebing\\GraphQL\\GraphQL' );
    }

    /**
     * Pretends rebing/graphql-laravel is (or isn't) installed. Pass null to
     * go back to checking for the class.
     *
     * @since 1.0.0
     *
     * @param  bool|null  $installed  Whether it counts as installed.
     *
     * @return void
     */
    public static function fakeGraphQl( ?bool $installed ): void
    {
        self::$fakeGraphQl = $installed;
    }

    /**
     * The Echo event name for a broadcast.
     *
     * The engine names its broadcasts with `broadcastAs()`, so Echo needs
     * the leading dot.
     *
     * @since 1.0.0
     *
     * @param  string  $event  The broadcast name, e.g. `orderStatusChanged`.
     *
     * @return string
     */
    public static function echoEvent( string $event ): string
    {
        return '.' . $event;
    }

    /**
     * The broadcast a request was reloaded for, from the {@see self::HEADER} header.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return string|null One of {@see self::EVENTS}, or null.
     */
    public static function fromRequest( Request $request ): ?string
    {
        $event = $request->header( self::HEADER );

        return is_string( $event ) && in_array( $event, self::EVENTS, true ) ? $event : null;
    }

    /**
     * The `ecommerceAdmin.realtime` shared prop.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The user.
     *
     * @return array{enabled: bool, channel: string, events: array<string, string>, header: string}
     */
    public static function props( ?Authenticatable $user ): array
    {
        return [
            'enabled' => self::enabled( $user ),
            'channel' => self::CHANNEL,
            'events'  => array_combine( self::EVENTS, array_map( self::echoEvent( ... ), self::EVENTS ) ),
            'header'  => self::HEADER,
        ];
    }

    /**
     * A screen's broadcast reload: the event, the props to reload and what to announce.
     *
     * @since 1.0.0
     *
     * @param  string              $event         The broadcast name.
     * @param  array<int, string>  $reload        The page props to reload.
     * @param  string              $announcement  The polite announcement after the reload.
     *
     * @return array{event: string, only: array<int, string>, announcement: string}
     */
    public static function reload( string $event, array $reload, string $announcement ): array
    {
        return [
            'event'        => $event,
            'only'         => array_values( $reload ),
            'announcement' => $announcement,
        ];
    }

    /**
     * The order id a broadcast is about, or null.
     *
     * Only used to decide whether to look; the screen re-reads the order
     * from the database rather than trusting the payload.
     *
     * @since 1.0.0
     *
     * @param  mixed  $payload  The broadcast payload (`{ data: { <event>: { order: { id } } } }`).
     *
     * @return int|null
     */
    public static function orderId( mixed $payload ): ?int
    {
        $data  = is_array( $payload ) && is_array( $payload['data'] ?? null ) ? $payload['data'] : [];
        $event = [] === $data ? null : reset( $data );
        $id    = is_array( $event ) ? ( $event['order']['id'] ?? null ) : null;

        return is_numeric( $id ) ? (int) $id : null;
    }
}
