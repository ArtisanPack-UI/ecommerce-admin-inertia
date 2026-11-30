<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.statusBadge' );
} );

it( 'presents an amount as the Livewire admin formats it', function (): void {
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );

    expect( MoneyPresenter::present( 123456, 'USD' ) )->toBe( [ 'amount' => 123456, 'currency' => 'USD', 'formatted' => '$1,234.56', 'tone' => null ] )
        ->and( MoneyPresenter::present( -500 ) )->toBe( [ 'amount' => -500, 'currency' => 'USD', 'formatted' => "\u{2212}$5.00", 'tone' => 'negative' ] )
        ->and( MoneyPresenter::present( -500, 'USD', null, true )['tone'] )->toBeNull()
        ->and( MoneyPresenter::present( null ) )->toBeNull();
} );

it( 'presents a status as badge props', function (): void {
    expect( StatusBadgePresenter::present( 'payment', 'partially_refunded' ) )->toBe( [
        'type'      => 'payment',
        'value'     => 'partially_refunded',
        'label'     => 'Partially refunded',
        'color'     => 'info',
        'hex'       => null,
        'typeLabel' => 'Payment status:',
    ] )
        ->and( StatusBadgePresenter::present( 'system', 'on_hold' ) )->toMatchArray( [ 'label' => 'On Hold', 'color' => 'neutral' ] )
        ->and( StatusBadgePresenter::present( 'system', '' ) )->toBeNull()
        ->and( StatusBadgePresenter::present( 'system', null ) )->toBeNull();
} );

it( 'lets the statusBadge filter recolor a status, with a hex dot or a known color only', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.statusBadge', static fn ( array $badge, string $type, string $value ): array => match ( $value ) {
        'on_hold'  => [ 'label' => 'On hold', 'color' => '#ff8800' ],
        'weird'    => [ 'label' => 'Weird', 'color' => 'chartreuse' ],
        default    => $badge,
    } );

    expect( StatusBadgePresenter::present( 'system', 'on_hold' ) )->toMatchArray( [ 'label' => 'On hold', 'color' => 'neutral', 'hex' => '#ff8800' ] )
        ->and( StatusBadgePresenter::present( 'system', 'weird' ) )->toMatchArray( [ 'color' => 'neutral', 'hex' => null ] );
} );
