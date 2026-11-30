<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.update' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The orders list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function ordersPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.orders.index', $query ) )->assertOk() );
}

/**
 * Posts a bulk action on the orders table.
 *
 * @param  array<string, mixed>  $data  The request.
 *
 * @return Illuminate\Testing\TestResponse
 */
function ordersBulk( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.orders.bulk' ), $data );
}

it( 'renders the orders table with Livewire\'s columns, filters and bulk actions', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace' ] );
    $order    = Order::factory()->create( [ 'order_number' => 'A1', 'customer_id' => $customer->id, 'email' => 'ada@example.test', 'total_amount' => 4_250, 'total_currency' => 'USD' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.orders.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Orders/Index' )
            ->where( 'table.screen', 'orders' )
            ->where( 'table.caption', 'Orders' )
            ->where( 'table.columns.0.key', 'number' )
            ->where( 'table.rows.0.key', (string) $order->id )
            ->where( 'table.rows.0.label', 'Order #A1' )
            ->where( 'table.rows.0.url', route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ) )
            ->where( 'table.rows.0.cells.number.number', 'A1' )
            ->where( 'table.rows.0.cells.customer.label', 'Ada Lovelace' )
            ->where( 'table.rows.0.cells.customer.email', 'ada@example.test' )
            ->where( 'table.rows.0.cells.total.formatted', '$42.50' )
            ->where( 'table.rows.0.cells.system_status.label', 'Pending' )
            ->where( 'table.urls.bulk', route( 'artisanpack.ecommerce.admin.orders.bulk' ) )
            ->etc() );

    $props = ordersPage();

    expect( array_column( $props['table']['columns'], 'key' ) )->toBe( [ 'number', 'customer', 'placed', 'system_status', 'substatus', 'payment_status', 'fulfillment_status', 'items', 'total' ] )
        ->and( array_column( $props['table']['filters'], 'key' ) )->toBe( [ 'system_status', 'substatus', 'payment_status', 'fulfillment_status', 'awaiting', 'placed', 'total', 'currency', 'board' ] )
        ->and( array_column( $props['table']['bulkActions'], 'key' ) )->toBe( [ 'change-substatus', 'export' ] );
} );

it( 'is denied without order.viewAny', function (): void {
    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.orders.index' ) )->assertForbidden();
} );

it( 'reads search, filters, sort, and per-page from the URL', function (): void {
    Order::factory()->create( [ 'order_number' => 'FINDME', 'system_status' => 'processing' ] );
    Order::factory()->create( [ 'order_number' => 'OTHER', 'system_status' => 'processing' ] );
    Order::factory()->create( [ 'order_number' => 'FINDME2', 'system_status' => 'pending' ] );

    $props = ordersPage( [ 'q' => 'FINDME', 'filters' => [ 'system_status' => 'processing' ], 'sort' => 'total', 'dir' => 'desc', 'per_page' => 10 ] );

    expect( array_column( array_column( $props['table']['rows'], 'cells' ), 'number' ) )->toHaveCount( 1 )
        ->and( $props['table']['rows'][0]['cells']['number']['number'] )->toBe( 'FINDME' )
        ->and( $props['table']['state'] )->toMatchArray( [ 'search' => 'FINDME', 'sort' => 'total', 'direction' => 'desc', 'perPage' => 10 ] );
} );

it( 'filters by several fulfillment statuses and a total range in the store currency', function (): void {
    Order::factory()->create( [ 'fulfillment_status' => 'unfulfilled', 'total_amount' => 1_000, 'total_currency' => 'USD' ] );
    Order::factory()->create( [ 'fulfillment_status' => 'partial', 'total_amount' => 5_000, 'total_currency' => 'USD' ] );
    Order::factory()->create( [ 'fulfillment_status' => 'fulfilled', 'total_amount' => 5_000, 'total_currency' => 'USD' ] );

    expect( ordersPage( [ 'filters' => [ 'fulfillment_status' => [ 'unfulfilled', 'partial' ] ] ] )['table']['pagination']['total'] )->toBe( 2 )
        ->and( ordersPage( [ 'filters' => [ 'total' => [ 'min' => '20', 'max' => '60' ] ] ] )['table']['pagination']['total'] )->toBe( 2 );
} );

it( 'moves the selected orders to a sub-status that fits them all, even out of the filter', function (): void {
    $awaiting = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'awaiting', 'label' => 'Awaiting' ] );
    $packing  = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing', 'label' => 'Packing' ] );
    Order::factory()->count( 12 )->create( [ 'system_status' => 'processing', 'substatus_id' => $awaiting->id ] );

    $bulk = ordersPage( [ 'filters' => [ 'substatus' => (string) $awaiting->id ] ] )['bulkSubstatus'];

    expect( $bulk['matchingStatuses'] )->toBe( [ 'processing' ] )
        ->and( array_column( $bulk['options']['processing'], 'label' ) )->toContain( 'Awaiting', 'Packing' );

    ordersBulk( [ 'action' => 'change-substatus', 'all_matching' => true, 'filters' => [ 'substatus' => (string) $awaiting->id ], 'substatus_id' => $packing->id ] )
        ->assertSessionHasNoErrors();

    expect( Order::query()->where( 'substatus_id', $packing->id )->count() )->toBe( 12 )
        ->and( OrderTimelineEntry::query()->where( 'event_type', 'order.substatus_changed' )->count() )->toBe( 12 )
        ->and( queuedToasts() )->toContain( '12 orders moved to \"Packing\".' );
} );

it( 'changes nothing when the engine refuses one order', function (): void {
    $packing = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing', 'label' => 'Packing' ] );
    $orders  = Order::factory()->count( 3 )->create( [ 'system_status' => 'processing' ] );
    $refused = $orders->last()->id;

    addFilter( 'ap.ecommerce.order.canTransitionSubstatus', static fn ( bool $allowed, Order $order ): bool => $order->id !== $refused );

    ordersBulk( [ 'action' => 'change-substatus', 'all_matching' => true, 'substatus_id' => $packing->id ] );

    removeAllFilters( 'ap.ecommerce.order.canTransitionSubstatus' );

    expect( Order::query()->whereNotNull( 'substatus_id' )->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'No orders were changed.' );
} );

it( 'requires a sub-status that fits every selected order', function (): void {
    $packing    = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing', 'label' => 'Packing' ] );
    $processing = Order::factory()->create( [ 'system_status' => 'processing' ] );
    $pending    = Order::factory()->create( [ 'system_status' => 'pending' ] );

    ordersBulk( [ 'action' => 'change-substatus', 'selected' => [ $processing->id ] ] )->assertSessionHasErrors( 'substatus_id' );

    ordersBulk( [ 'action' => 'change-substatus', 'selected' => [ $processing->id, $pending->id ], 'substatus_id' => $packing->id ] )
        ->assertSessionHasErrors( [ 'substatus_id' => '"Packing" does not fit every selected order. Pick a sub-status of the orders\' current status.' ] );

    expect( Order::query()->whereNotNull( 'substatus_id' )->count() )->toBe( 0 );
} );

it( 'refuses the bulk change without order.update', function (): void {
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );
    $packing = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing' ] );
    $order   = Order::factory()->create( [ 'system_status' => 'processing' ] );

    expect( array_column( ordersPage()['table']['bulkActions'], 'key' ) )->toBe( [ 'export' ] );

    ordersBulk( [ 'action' => 'change-substatus', 'selected' => [ $order->id ], 'substatus_id' => $packing->id ] )->assertForbidden();
} );

it( 'exports every order matching the filters as CSV, and only the selection from the bulk bar', function (): void {
    $kept  = Order::factory()->create( [ 'order_number' => 'KEEP1', 'system_status' => 'processing' ] );
    $other = Order::factory()->create( [ 'order_number' => 'SKIP1', 'system_status' => 'pending' ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.orders.export', [ 'filters' => [ 'system_status' => 'processing' ] ] ) )
        ->assertOk()
        ->assertHeader( 'Content-Type', 'text/csv; charset=UTF-8' )
        ->getContent();

    expect( $csv )->toContain( 'KEEP1' )->not->toContain( 'SKIP1' );

    $selection = ordersBulk( [ 'action' => 'export', 'selected' => [ $other->id ] ] )->assertOk()->getContent();

    expect( $selection )->toContain( 'SKIP1' )->not->toContain( 'KEEP1' );
} );

it( 'counts new orders matching the search and filters since the page opened', function (): void {
    $old    = Order::factory()->create( [ 'system_status' => 'processing' ] );
    $latest = ordersPage()['newOrders']['latestOrderId'];

    expect( $latest )->toBe( $old->id )
        ->and( ordersPage()['newOrders']['count'] )->toBe( 0 );

    Order::factory()->create( [ 'system_status' => 'processing' ] );
    Order::factory()->create( [ 'system_status' => 'pending' ] );

    expect( ordersPage( [ 'since' => $latest ] )['newOrders']['count'] )->toBe( 2 )
        ->and( ordersPage( [ 'since' => $latest, 'filters' => [ 'system_status' => 'processing' ] ] )['newOrders']['count'] )->toBe( 1 );
} );

it( 'marks the orders the "Show new orders" link asks for as new', function (): void {
    $old = Order::factory()->create();
    $new = Order::factory()->count( 2 )->create();

    $rows = collect( ordersPage( [ 'highlight_after' => $old->id, 'highlight_up_to' => $new->last()->id ] )['table']['rows'] );

    expect( $rows->where( 'isNew', true )->pluck( 'key' )->sort()->values()->all() )->toBe( $new->pluck( 'id' )->map( 'strval' )->sort()->values()->all() )
        ->and( $rows->firstWhere( 'key', (string) $old->id )['cells']['number']['isNew'] )->toBeFalse();
} );
