<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;

it( 'registers the built-in panels in the main column', function (): void {
    $registry = app( OrderPanelRegistry::class );

    expect( array_column( $registry->forColumn( 'main' ), 'key' ) )->toBe( [ 'fulfillment', 'refunds', 'edits' ] )
        ->and( array_column( $registry->forColumn( 'main' ), 'position' ) )->toBe( [ 10, 20, 30 ] )
        ->and( $registry->forColumn( 'side' ) )->toBe( [] );
} );

it( 'sorts by position then key, and replaces a panel registered again', function (): void {
    $registry = new OrderPanelRegistry();
    $registry->register( 'b', 'b', 'side', 10 );
    $registry->register( 'a', 'a', 'side', 10 );
    $registry->register( 'c', 'c', 'side', 5 );
    $registry->register( 'c', 'cc', 'side', 50 );

    expect( array_column( $registry->forColumn( 'side' ), 'key' ) )->toBe( [ 'a', 'b', 'c' ] )
        ->and( $registry->all()['c']['component'] )->toBe( 'cc' )
        ->and( $registry->has( 'a' ) )->toBeTrue();

    $registry->unregister( 'a' );

    expect( $registry->has( 'a' ) )->toBeFalse();
} );

it( 'refuses a panel without a key or component, or with an unknown column', function ( string $key, string $component, string $column ): void {
    ( new OrderPanelRegistry() )->register( $key, $component, $column );
} )->with( [
    'no key'         => [ ' ', 'x', 'main' ],
    'no component'   => [ 'x', '', 'main' ],
    'unknown column' => [ 'x', 'x', 'footer' ],
] )->throws( InvalidArgumentException::class );
