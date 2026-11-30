<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;

it( 'uses the Livewire admin\'s route names by default', function (): void {
    expect( AdminRoutes::prefix() )->toBe( 'artisanpack.ecommerce.admin.' )
        ->and( AdminRoutes::name( 'orders.index' ) )->toBe( 'artisanpack.ecommerce.admin.orders.index' )
        ->and( AdminRoutes::pathPrefix() )->toBe( 'ecommerce-admin' )
        ->and( AdminRoutes::has( 'dashboard' ) )->toBeTrue()
        ->and( AdminRoutes::has( 'nope' ) )->toBeFalse()
        ->and( AdminRoutes::url( 'dashboard', [], false ) )->toBe( '/ecommerce-admin' );
} );

it( 'adds the trailing dot to a configured name prefix', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.admin.route_name_prefix', 'shop.admin' );

    expect( AdminRoutes::prefix() )->toBe( 'shop.admin.' )
        ->and( AdminRoutes::name( 'dashboard' ) )->toBe( 'shop.admin.dashboard' );
} );

it( 'falls back to the default name prefix when the configured one is blank or not a string', function ( mixed $prefix ): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.admin.route_name_prefix', $prefix );

    expect( AdminRoutes::prefix() )->toBe( AdminRoutes::DEFAULT_PREFIX );
} )->with( [ 'blank' => '  ', 'null' => null, 'array' => [ [ 'x' ] ] ] );
