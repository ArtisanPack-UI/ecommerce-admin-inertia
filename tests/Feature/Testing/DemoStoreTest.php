<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore;

it( 'seeds the same small store every time', function (): void {
    DemoStore::seed();

    $products = Product::query()->orderBy( 'id' )->pluck( 'name' )->all();
    $orders   = Order::query()->count();

    DemoStore::seed( fresh: true );

    expect( Product::query()->count() )->toBe( 12 )
        ->and( Order::query()->count() )->toBe( $orders )
        ->and( Product::query()->orderBy( 'id' )->pluck( 'name' )->all() )->toBe( $products );
} );

it( 'throws when the seeder refuses to run', function (): void {
    DemoStore::seed();

    DemoStore::seed();
} )->throws( RuntimeException::class, 'ecommerce:seed-demo failed' );
