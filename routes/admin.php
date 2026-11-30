<?php

/**
 * Admin routes.
 *
 * Every route is a controller action, so the routes survive `route:cache`.
 * Paths sit under `admin.route_prefix` and names under
 * `admin.route_name_prefix` (`artisanpack.ecommerce.admin.` by default, the
 * names ecommerce-admin-livewire uses). Every route runs
 * `admin.middleware`, then the access check, the mutation limiter (which
 * counts only writes) and the admin's Inertia middleware. They are named by
 * class, not by their `ecommerce-admin.*` aliases, which
 * ecommerce-admin-livewire registers too.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\DashboardController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\NavigationController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\SpotlightController;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\HandleAdminInertiaRequests;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix( AdminRoutes::pathPrefix() )
    ->middleware( [
        ...(array) config( 'artisanpack.ecommerce-admin-inertia.admin.middleware', [ 'web', 'auth' ] ),
        EnsureAdminAccess::class,
        ThrottleAdminMutations::class,
        HandleAdminInertiaRequests::class,
    ] )
    ->name( AdminRoutes::prefix() )
    ->group( static function (): void {
        Route::get( '/', [ DashboardController::class, 'show' ] )->name( 'dashboard' );

        // The command palette's search, behind the full admin middleware
        // (2FA, verified, password confirmation, ...).
        Route::get( 'spotlight', [ SpotlightController::class, 'search' ] )->name( 'spotlight' );

        // The sidebar navigation with fresh badge counts (JSON).
        Route::get( 'nav', [ NavigationController::class, 'index' ] )->name( 'nav' );
    } );
