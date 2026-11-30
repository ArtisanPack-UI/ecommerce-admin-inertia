<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;

it( 'names pages EcommerceAdmin/ followed by the screen path', function (): void {
    expect( Pages::DASHBOARD )->toBe( 'EcommerceAdmin/Dashboard' );
} );

it( 'tells admin pages from the host\'s', function ( string $name, bool $isAdmin ): void {
    expect( Pages::isAdminPage( $name ) )->toBe( $isAdmin );
} )->with( [
    'dashboard'        => [ 'EcommerceAdmin/Dashboard', true ],
    'nested'           => [ 'EcommerceAdmin/Orders/Show', true ],
    'host page'        => [ 'Dashboard', false ],
    'bare prefix'      => [ 'EcommerceAdmin/', false ],
    'prefix lookalike' => [ 'EcommerceAdminX/Dashboard', false ],
] );
