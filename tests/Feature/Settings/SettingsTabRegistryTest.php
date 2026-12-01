<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;

it( 'starts empty', function (): void {
    expect( app( SettingsTabRegistry::class )->all() )->toBe( [] );
} );

it( 'sorts by position then key, translates labels per call, and replaces by key', function (): void {
    $registry = new SettingsTabRegistry();
    $registry->register( 'b', 'B', 'bTab', 20 );
    $registry->register( 'a', static fn (): string => __( 'Satellites' ), 'aTab', 20 );
    $registry->register( 'c_d', 'C', 'cTab', 5 );
    $registry->register( 'b', 'B2', 'bTab2', 30 );

    expect( array_column( $registry->all(), 'key' ) )->toBe( [ 'c_d', 'a', 'b' ] )
        ->and( $registry->get( 'a' )['label'] )->toBe( 'Satellites' )
        ->and( $registry->get( 'b' )['component'] )->toBe( 'bTab2' )
        ->and( $registry->get( 'missing' ) )->toBeNull();

    $registry->unregister( 'c_d' );

    expect( $registry->has( 'c_d' ) )->toBeFalse()
        ->and( $registry->has( 'a' ) )->toBeTrue();
} );

it( 'refuses a malformed key or an empty component', function ( string $key, string $component ): void {
    ( new SettingsTabRegistry() )->register( $key, 'Label', $component );
} )->throws( InvalidArgumentException::class )->with( [
    'spaces'          => [ 'my tab', 'tab' ],
    'upper case'      => [ 'MyTab', 'tab' ],
    'empty'           => [ '', 'tab' ],
    'trailing dash'   => [ 'tab-', 'tab' ],
    'empty component' => [ 'tab', '  ' ],
] );

it( 'hides a tab whose ability the user lacks and builds nothing for it', function (): void {
    grantAbilities( [ 'settings.view' ] );
    $this->actingAs( $user = makeUser() );

    $registry = new SettingsTabRegistry();
    $registry->register( 'open', 'Open', 'open' );
    $registry->register( 'locked', 'Locked', 'locked', 100, static fn (): array => [ 'secret' => true ], 'report.view' );

    expect( array_column( $registry->visible( $user ), 'key' ) )->toBe( [ 'open' ] )
        ->and( $registry->present( 'locked', $user ) )->toBeNull()
        ->and( $registry->present( 'missing', $user ) )->toBeNull()
        ->and( $registry->present( 'open', $user ) )->toBe( [ 'key' => 'open', 'component' => 'open', 'props' => [ 'tab' => 'open' ] ] );
} );

it( 'passes the current user to the props provider', function (): void {
    $this->actingAs( $user = makeUser() );

    $registry = new SettingsTabRegistry();
    $registry->register( 'mine', 'Mine', 'mine', 100, static fn ( $current ): array => [ 'userId' => $current?->getAuthIdentifier() ] );
    $registry->register( 'nothing', 'Nothing', 'nothing', 100, static fn (): ?array => null );

    expect( $registry->present( 'mine', $user )['props'] )->toBe( [ 'userId' => $user->getAuthIdentifier() ] )
        ->and( $registry->present( 'nothing', $user )['props'] )->toBeNull();
} );
