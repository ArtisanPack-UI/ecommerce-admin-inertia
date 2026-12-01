<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionUsage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

beforeEach( function (): void {
    grantAbilities( [ 'promotion.viewAny', 'promotion.view', 'order.view', 'customer.view' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The usage prop of a promotion's form.
 *
 * @param  Promotion             $promotion  The promotion.
 * @param  array<string, mixed>  $query      Query parameters.
 *
 * @return array<string, mixed>
 */
function promotionUsageProp( Promotion $promotion, array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id, 'tab' => 'usage' ] + $query ) )->assertOk() )['usage'];
}

it( 'lists each order the promotion discounted with totals per currency', function (): void {
    fakeAdminRoutes( [ 'customers.show' ] );

    $promotion = Promotion::factory()->create();
    $customer  = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace' ] );
    $order     = Order::factory()->create( [ 'order_number' => 'BF000001' ] );

    PromotionUsage::factory()->create( [ 'promotion_id' => $promotion->id, 'order_id' => $order->id, 'customer_id' => $customer->id, 'amount_discounted' => 1500, 'currency' => 'USD', 'created_at' => now()->addMinute() ] );
    PromotionUsage::factory()->create( [ 'promotion_id' => $promotion->id, 'customer_id' => null, 'amount_discounted' => 500, 'currency' => 'USD' ] );
    PromotionUsage::factory()->create( [ 'promotion_id' => $promotion->id, 'amount_discounted' => 900, 'currency' => 'EUR' ] );
    PromotionUsage::factory()->create( [ 'amount_discounted' => 99999 ] );

    $usage  = promotionUsageProp( $promotion );
    $totals = collect( $usage['totals'] )->keyBy( 'currency' );
    $first  = $usage['rows'][0];

    expect( $usage['rows'] )->toHaveCount( 3 )
        ->and( $first['order'] )->toBe( [ 'number' => '#BF000001', 'url' => route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ) ] )
        ->and( $first['customer'] )->toBe( [ 'label' => 'Ada Lovelace', 'url' => route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $customer->id ] ), 'hidden' => false ] )
        ->and( $first['discounted'] )->toMatchArray( [ 'amount' => -1500, 'formatted' => "\u{2212}\$15.00", 'tone' => null ] )
        ->and( $first['date']['label'] )->toBeString()
        ->and( collect( $usage['rows'] )->firstWhere( 'customer', null ) )->not->toBeNull()
        ->and( $totals['USD'] )->toMatchArray( [ 'uses' => 2, 'description' => 'Discounted on 2 orders in USD' ] )
        ->and( $totals['USD']['discounted']['formatted'] )->toBe( '$20.00' )
        ->and( $totals['EUR']['description'] )->toBe( 'Discounted on 1 order in EUR' )
        ->and( json_encode( $usage ) )->not->toContain( '999.99' );
} );

it( 'does not link orders or name customers the user cannot open', function (): void {
    fakeAdminRoutes( [ 'customers.show' ] );

    Gate::define( 'ecommerce.order.view', static fn (): bool => false );
    Gate::define( 'ecommerce.customer.view', static fn (): bool => false );

    $promotion = Promotion::factory()->create();
    PromotionUsage::factory()->create( [ 'promotion_id' => $promotion->id, 'customer_id' => Customer::factory()->create( [ 'first_name' => 'Secret', 'email' => 'secret@example.test' ] )->id ] );

    $usage = promotionUsageProp( $promotion );

    expect( $usage['rows'][0]['order']['url'] )->toBeNull()
        ->and( $usage['rows'][0]['customer'] )->toBe( [ 'label' => 'Customer', 'url' => null, 'hidden' => true ] )
        ->and( json_encode( $usage ) )->not->toContain( 'Secret' )->not->toContain( 'secret@example.test' );
} );

it( 'sends a deleted order as null and a guest as null', function (): void {
    $promotion = Promotion::factory()->create();
    $usage     = PromotionUsage::factory()->create( [ 'promotion_id' => $promotion->id, 'customer_id' => null ] );

    // The foreign key cascades, so a usage row only outlives its order when the order is removed behind
    // it; defer the check (the test's transaction never commits) and point the row at a missing order.
    DB::statement( 'PRAGMA defer_foreign_keys = ON' );
    DB::table( ( new PromotionUsage() )->getTable() )->where( 'id', $usage->id )->update( [ 'order_id' => 999999 ] );

    $row = promotionUsageProp( $promotion )['rows'][0];

    expect( $row['order'] )->toBeNull()
        ->and( $row['customer'] )->toBeNull();
} );

it( 'sends no rows or totals before the promotion is used', function (): void {
    $usage = promotionUsageProp( Promotion::factory()->create() );

    expect( $usage['rows'] )->toBe( [] )
        ->and( $usage['totals'] )->toBe( [] )
        ->and( $usage['pagination']['total'] )->toBe( 0 );
} );

it( 'is denied without promotion.view', function (): void {
    Gate::define( 'ecommerce.promotion.view', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => Promotion::factory()->create()->id, 'tab' => 'usage' ] ) )->assertForbidden();
} );
