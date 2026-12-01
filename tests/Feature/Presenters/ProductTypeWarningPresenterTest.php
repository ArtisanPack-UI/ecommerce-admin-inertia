<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ProductTypeWarningPresenter;

it( 'warns about a product whose type is no longer installed', function (): void {
    $product = Product::factory()->create();
    $product->forceFill( [ 'type' => 'subscription' ] )->saveQuietly();

    expect( ProductTypeWarningPresenter::present( $product->fresh() ) )->toMatchArray( [
        'type'  => 'subscription',
        'title' => 'This product is read-only',
    ] )
        ->and( ProductTypeWarningPresenter::present( $product->fresh() )['description'] )->toContain( '“subscription”' );
} );

it( 'says nothing for an installed type', function (): void {
    expect( ProductTypeWarningPresenter::present( Product::factory()->create() ) )->toBeNull();
} );
