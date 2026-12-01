<?php

/**
 * Dashboard widgets.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Log;

/**
 * The dashboard's widget registry (spec §8.2).
 *
 * The core widgets are the key figures, the 30-day sales sparkline, the
 * lowest stock and the recent orders. Satellites and hosts add, replace,
 * remove or reorder widgets with the `ap.ecommerceAdminInertia.dashboard.widgets`
 * filter, which receives the widgets and the user. Each widget is
 * `{ key, label, component, props?, permission?, position?, width? }`:
 *
 * - `component` is the key the React or Vue admin draws the widget with:
 *   register the component under it in the `dashboardWidgets` client
 *   registry (`ap.ecommerceAdmin.register`). The core widgets use their own
 *   keys.
 * - `props` is the widget's data: an array, or a closure that receives the
 *   user and returns one. It is only built for widgets the user may see.
 * - `permission` is an engine ability (`{resource}.{action}`, an
 *   `ecommerce.` prefix is accepted); null shows the widget to anyone who
 *   can reach the admin.
 * - `width` is `full` (both columns) or `half`.
 *
 * Widgets without a key or component, or with a malformed permission, are
 * skipped.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class DashboardWidgets
{
    /**
     * The filter that adds, replaces or removes widgets.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'ap.ecommerceAdminInertia.dashboard.widgets';

    /**
     * The key figures.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KPIS = 'kpis';

    /**
     * The 30-day sales sparkline.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SALES = 'sales';

    /**
     * The lowest stock.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LOW_STOCK = 'low-stock';

    /**
     * The recent orders.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const RECENT_ORDERS = 'recent-orders';

    /**
     * The widgets a user may see, in position order.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The user.
     *
     * @return array<int, array{key: string, label: string, component: string, props: array<string, mixed>|Closure|null, permission: string|null, position: int, width: string}>
     */
    public static function visible( ?Authenticatable $user ): array
    {
        return array_values( array_filter(
            self::all( $user ),
            static fn ( array $widget ): bool => null === $widget['permission'] || Authorization::allows( $user, $widget['permission'] ),
        ) );
    }

    /**
     * Every registered widget, normalized, in position order.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The user, passed to the filter.
     *
     * @return array<int, array{key: string, label: string, component: string, props: array<string, mixed>|Closure|null, permission: string|null, position: int, width: string}>
     */
    public static function all( ?Authenticatable $user ): array
    {
        $widgets = [];

        /**
         * Filters the dashboard widgets.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.dashboard.widgets
         *
         * @param  array<int, array<string, mixed>>  $widgets  The widgets.
         * @param  Authenticatable|null              $user     The user.
         *
         * @return array<int, array<string, mixed>>
         */
        foreach ( (array) applyFilters( self::FILTER, self::core(), $user ) as $widget ) {
            if ( ! is_array( $widget ) || ! isset( $widget['key'] ) || ! is_string( $widget['component'] ?? null ) || '' === $widget['component'] ) {
                continue;
            }

            $permission = self::permission( $widget['permission'] ?? null, (string) $widget['key'] );

            if ( false === $permission ) {
                continue;
            }

            $props = $widget['props'] ?? null;

            $widgets[ (string) $widget['key'] ] = [
                'key'        => (string) $widget['key'],
                'label'      => (string) ( $widget['label'] ?? $widget['key'] ),
                'component'  => $widget['component'],
                'props'      => is_array( $props ) || $props instanceof Closure ? $props : null,
                'permission' => $permission,
                'position'   => (int) ( $widget['position'] ?? 100 ),
                'width'      => 'half' === ( $widget['width'] ?? 'full' ) ? 'half' : 'full',
            ];
        }

        uasort( $widgets, static fn ( array $a, array $b ): int => $a['position'] <=> $b['position'] );

        return array_values( $widgets );
    }

    /**
     * The core widgets. Their props are built by the dashboard itself.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    public static function core(): array
    {
        return [
            [ 'key' => self::KPIS, 'label' => __( 'Key figures' ), 'component' => self::KPIS, 'permission' => null, 'position' => 10, 'width' => 'full' ],
            [ 'key' => self::SALES, 'label' => __( 'Sales, last 30 days' ), 'component' => self::SALES, 'permission' => 'report.view', 'position' => 20, 'width' => 'half' ],
            [ 'key' => self::LOW_STOCK, 'label' => __( 'Lowest stock' ), 'component' => self::LOW_STOCK, 'permission' => 'inventory.viewAny', 'position' => 30, 'width' => 'half' ],
            [ 'key' => self::RECENT_ORDERS, 'label' => __( 'Recent orders' ), 'component' => self::RECENT_ORDERS, 'permission' => 'order.viewAny', 'position' => 40, 'width' => 'full' ],
        ];
    }

    /**
     * Normalizes a widget permission.
     *
     * @since 1.0.0
     *
     * @param  mixed   $permission  The permission given.
     * @param  string  $key         The widget key, for the log.
     *
     * @return false|string|null The ability, null for none, or false when malformed.
     */
    private static function permission( mixed $permission, string $key ): string|false|null
    {
        if ( null === $permission || '' === $permission ) {
            return null;
        }

        $ability = is_string( $permission ) ? preg_replace( '/^ecommerce\./', '', $permission ) : null;

        if ( is_string( $ability ) && 1 === preg_match( '/^[A-Za-z][A-Za-z0-9]*\.[A-Za-z][A-Za-z0-9-]*$/', $ability ) ) {
            return $ability;
        }

        Log::warning( sprintf( 'Ecommerce admin dashboard widget "%s" was skipped: its permission must be "{resource}.{action}".', $key ) );

        return false;
    }
}
