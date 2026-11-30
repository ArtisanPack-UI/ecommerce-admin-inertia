<?php

declare( strict_types=1 );

use Illuminate\Support\Facades\Route;
use Tests\Concerns\DisablesAdminRoutes;

uses( DisablesAdminRoutes::class );

it( 'registers no admin routes when routes_enabled is false', function (): void {
    expect( Route::has( 'artisanpack.ecommerce.admin.dashboard' ) )->toBeFalse();
} );

it( 'still registers the middleware aliases, so a host can route the admin itself', function (): void {
    expect( app( 'router' )->getMiddleware() )->toHaveKeys( [ 'ecommerce-admin.access', 'ecommerce-admin.throttle', 'ecommerce-admin.inertia' ] );
} );
