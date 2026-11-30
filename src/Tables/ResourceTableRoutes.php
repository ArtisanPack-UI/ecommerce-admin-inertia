<?php

/**
 * Resource table routes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use Illuminate\Support\Facades\Route;

/**
 * Registers a list screen's bulk-action and export routes.
 *
 * Call inside the admin route group, next to the screen's index route:
 *
 * ```php
 * ResourceTableRoutes::register( 'orders', OrdersController::class );
 * // POST orders/bulk   -> orders.bulk
 * // GET  orders/export -> orders.export
 * ```
 *
 * The controller uses
 * {@see \ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable},
 * and its table's `routeBase()` returns the same name, so the table prop
 * carries both URLs.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ResourceTableRoutes
{
    /**
     * Registers the routes.
     *
     * @since 1.0.0
     *
     * @param  string        $base        The URI and route-name base, such as `orders` or `digital-files`.
     * @param  class-string  $controller  The controller.
     *
     * @return void
     */
    public static function register( string $base, string $controller ): void
    {
        Route::post( $base . '/bulk', [ $controller, 'bulk' ] )->name( $base . '.bulk' );
        Route::get( $base . '/export', [ $controller, 'export' ] )->name( $base . '.export' );
    }
}
