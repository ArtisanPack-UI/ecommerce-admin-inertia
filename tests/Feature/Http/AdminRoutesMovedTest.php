<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\MovesAdminRoutes;

uses( MovesAdminRoutes::class );

it( 'moves the routes to the configured path and name prefixes', function (): void {
    expect( AdminRoutes::prefix() )->toBe( 'store.inertia.' )
        ->and( AdminRoutes::has( 'dashboard' ) )->toBeTrue()
        ->and( Route::has( 'artisanpack.ecommerce.admin.dashboard' ) )->toBeFalse()
        ->and( AdminRoutes::url( 'dashboard', [], false ) )->toBe( '/store-inertia' );
} );

it( 'serves the dashboard at the moved path', function (): void {
    grantAbilities( [ 'order.viewAny' ] );

    $this->actingAs( makeUser() )
        ->get( '/store-inertia' )
        ->assertOk()
        ->assertInertia( fn ( $page ) => $page->component( 'EcommerceAdmin/Dashboard' )->where( 'ecommerceAdmin.routes.namePrefix', 'store.inertia.' ) );
} );
