<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

beforeEach( function (): void {
    $this->app['session']->setDefaultDriver( 'array' );
    $this->app['session']->driver()->start();
} );

it( 'queues toasts in order and hands them out once', function (): void {
    Toasts::success( 'Saved' );
    Toasts::warning( 'Low stock', '3 items are low.' );
    Toasts::error( 'Failed' );
    Toasts::push( 'info', 'FYI' );

    expect( Toasts::pull() )->toBe( [
        [ 'title' => 'Saved', 'description' => null, 'color' => 'success' ],
        [ 'title' => 'Low stock', 'description' => '3 items are low.', 'color' => 'warning' ],
        [ 'title' => 'Failed', 'description' => null, 'color' => 'error' ],
        [ 'title' => 'FYI', 'description' => null, 'color' => 'info' ],
    ] )->and( Toasts::pull() )->toBe( [] );
} );

it( 'drops malformed session entries', function (): void {
    session()->put( Toasts::SESSION_KEY, [ 'not a toast', [ 'title' => 'Kept', 'description' => null, 'color' => 'success' ], [ 'color' => 'error' ] ] );

    expect( Toasts::pull() )->toBe( [ [ 'title' => 'Kept', 'description' => null, 'color' => 'success' ] ] );
} );
