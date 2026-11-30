<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;

it( 'registers the built-in tabs at positions 10 to 50', function (): void {
    $tabs = app( CustomerTabRegistry::class )->all();

    expect( array_column( $tabs, 'position', 'key' ) )->toBe( [ 'orders' => 10, 'addresses' => 20, 'notifications' => 30, 'notes' => 40, 'activity' => 50 ] )
        ->and( array_column( $tabs, 'ability', 'key' )['orders'] )->toBe( 'order.viewAny' );
} );

it( 'sorts by position then key, translates labels per call, and replaces by key', function (): void {
    $registry = new CustomerTabRegistry();
    $registry->register( 'b', 'B', 'bTab', 20 );
    $registry->register( 'a', static fn (): string => __( 'Orders' ), 'aTab', 20 );
    $registry->register( 'c', 'C', 'cTab', 5 );
    $registry->register( 'b', 'B2', 'bTab2', 30 );

    expect( array_column( $registry->all(), 'key' ) )->toBe( [ 'c', 'a', 'b' ] )
        ->and( $registry->all()[1]['label'] )->toBe( 'Orders' )
        ->and( $registry->all()[2]['component'] )->toBe( 'bTab2' );

    $registry->unregister( 'c' );

    expect( $registry->has( 'c' ) )->toBeFalse()
        ->and( $registry->has( 'a' ) )->toBeTrue();
} );

it( 'refuses a key that is not kebab-case or an empty component', function ( string $key, string $component ): void {
    ( new CustomerTabRegistry() )->register( $key, 'Label', $component );
} )->throws( InvalidArgumentException::class )->with( [
    'spaces'          => [ 'my tab', 'tab' ],
    'upper case'      => [ 'MyTab', 'tab' ],
    'empty'           => [ '', 'tab' ],
    'empty component' => [ 'tab', '  ' ],
] );

it( 'hides a tab whose ability the user lacks and builds nothing for it', function (): void {
    grantAbilities( [ 'customer.view' ] );
    $this->actingAs( $user = makeUser() );

    $registry = new CustomerTabRegistry();
    $registry->register( 'open', 'Open', 'open' );
    $registry->register( 'locked', 'Locked', 'locked', 100, static fn (): array => [ 'secret' => true ], 'report.view' );

    $customer = Customer::factory()->create();

    expect( array_column( $registry->visible( $customer, $user ), 'key' ) )->toBe( [ 'open' ] )
        ->and( $registry->present( 'locked', $customer, $user ) )->toBeNull()
        ->and( $registry->present( 'missing', $customer, $user ) )->toBeNull()
        ->and( $registry->present( 'open', $customer, $user ) )->toBe( [ 'key' => 'open', 'component' => 'open', 'props' => [ 'customerId' => $customer->id ] ] );
} );
