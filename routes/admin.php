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

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\AdminScreenController;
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
        Route::get( '/', [ AdminScreenController::class, 'dashboard' ] )->name( 'dashboard' );
    } );
