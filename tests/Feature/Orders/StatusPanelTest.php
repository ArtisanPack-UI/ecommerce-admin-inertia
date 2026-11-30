<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\InventoryReservation;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Services\InventoryService;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.update', 'order.cancel' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The order page's status panel props.
 *
 * @param  Order  $order  The order.
 *
 * @return array<string, mixed>
 */
function statusPanel( Order $order ): array
{
    return orderPage( $order )['statusPanel'];
}

it( 'offers only the transitions the machine allows, and cancel', function (): void {
    grantAbilities( [ 'order.refund' ] );
    $order = Order::factory()->withSystemStatus( 'processing' )->create( [ 'payment_status' => 'refunded' ] );

    $panel = statusPanel( $order );

    expect( array_column( $panel['statusOptions'], 'value' ) )->toContain( 'complete', 'refunded' )
        ->not->toContain( 'pending', 'cancelled', 'failed' )
        ->and( $panel['canCancel'] )->toBeTrue()
        ->and( $panel['cancelToken'] )->toBeString()
        ->and( $panel['badges']['system']['label'] )->toBe( 'Processing' );
} );

it( 'does not offer or accept refunded unless the payment was refunded and the user may refund', function ( string $payment, bool $mayRefund ): void {
    if ( $mayRefund ) {
        grantAbilities( [ 'order.refund' ] );
    }

    $order = Order::factory()->withSystemStatus( 'processing' )->create( [ 'payment_status' => $payment ] );

    expect( array_column( statusPanel( $order )['statusOptions'], 'value' ) )->not->toContain( 'refunded' );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.status.update', [ 'order' => $order->id ] ), [ 'target_status' => 'refunded' ] )
        ->assertSessionHasErrors( 'target_status' );

    expect( $order->fresh()->system_status )->toBe( 'processing' );
} )->with( [ 'paid, may refund' => [ 'paid', true ], 'refunded, may not refund' => [ 'refunded', false ] ] );

it( 'does not accept a transition the machine forbids', function ( string $target ): void {
    $order = Order::factory()->withSystemStatus( 'complete' )->create();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.status.update', [ 'order' => $order->id ] ), [ 'target_status' => $target ] )
        ->assertSessionHasErrors( 'target_status' );

    expect( $order->fresh()->system_status )->toBe( 'complete' );
} )->with( [ 'complete → pending' => 'pending', 'cancel bypass' => 'cancelled', 'failed' => 'failed', 'empty' => '' ] );

it( 'is denied without order.view', function (): void {
    Gate::define( 'ecommerce.order.view', static fn (): bool => false );
    $order = Order::factory()->withSystemStatus( 'processing' )->create();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.status.update', [ 'order' => $order->id ] ), [ 'target_status' => 'complete' ] )->assertForbidden();
} );

it( 'hides the controls without order.update and order.cancel, and refuses the writes', function (): void {
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );
    Gate::define( 'ecommerce.order.cancel', static fn (): bool => false );
    $order = Order::factory()->create();

    $panel = statusPanel( $order );

    expect( $panel['canUpdate'] )->toBeFalse()
        ->and( $panel['canCancel'] )->toBeFalse()
        ->and( $panel['statusOptions'] )->toBe( [] )
        ->and( $panel['cancelToken'] )->toBeNull();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.status.update', [ 'order' => $order->id ] ), [] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.orders.cancel', [ 'order' => $order->id ] ), [] )->assertForbidden();
} );

it( 'marks a processing order complete through the status machine', function (): void {
    $order = Order::factory()->withSystemStatus( 'processing' )->create();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.status.update', [ 'order' => $order->id ] ), [ 'target_status' => 'complete', 'reason' => 'Shipped and delivered' ] )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $entry = OrderTimelineEntry::query()->where( 'order_id', $order->id )->sole();

    expect( $order->fresh()->system_status )->toBe( 'complete' )
        ->and( $entry->payload['reason'] )->toBe( 'Shipped and delivered' )
        ->and( queuedToasts() )->toContain( 'Order moved to Complete.' );
} );

it( 'says when the order is in a status it cannot leave', function (): void {
    $order = Order::factory()->withSystemStatus( 'cancelled' )->create();

    expect( statusPanel( $order )['terminalMessage'] )->toBe( 'This order is Canceled and cannot move to another status.' );
} );

it( 'explains, per target status, the board columns it would not fit', function (): void {
    $order     = Order::factory()->withSystemStatus( 'processing' )->create( [ 'payment_status' => 'refunded' ] );
    $board     = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );
    $substatus = OrderSubstatus::factory()->forSystemStatus( 'processing' )->create( [ 'label' => 'Printing' ] );
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $board->id, 'substatus_id' => $substatus->id ] );
    grantAbilities( [ 'order.refund' ] );

    $warnings = statusPanel( $order )['targetWarnings'];

    expect( $warnings['refunded'][0] )->toContain( 'On "Production" the order sits in "Printing", which belongs to Processing.' )
        ->and( $warnings['complete'] )->toBe( [] );
} );

it( 'sets a sub-status of the order status and records it', function (): void {
    $order     = Order::factory()->withSystemStatus( 'processing' )->create();
    $substatus = OrderSubstatus::factory()->forSystemStatus( 'processing' )->create( [ 'label' => 'Packing' ] );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.substatus.update', [ 'order' => $order->id ] ), [ 'substatus_id' => $substatus->id ] )
        ->assertSessionHasNoErrors();

    expect( $order->fresh()->substatus_id )->toBe( $substatus->id )
        ->and( OrderTimelineEntry::query()->where( 'event_type', 'order.substatus_changed' )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Sub-status set to \"Packing\".' );
} );

it( 'lists other statuses\' sub-statuses as disabled and explains refusing them', function (): void {
    $order = Order::factory()->withSystemStatus( 'pending' )->create();
    $other = OrderSubstatus::factory()->forSystemStatus( 'processing' )->create( [ 'label' => 'Packing' ] );

    $panel  = statusPanel( $order );
    $option = collect( $panel['substatusOptions'] )->firstWhere( 'value', (string) $other->id );

    expect( $option )->toMatchArray( [ 'label' => 'Packing (Processing)', 'disabled' => true ] )
        ->and( $panel['hasOtherSubstatus'] )->toBeTrue();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.substatus.update', [ 'order' => $order->id ] ), [ 'substatus_id' => $other->id ] )
        ->assertSessionHasErrors( [ 'substatus_id' => '"Packing" belongs to Processing, but the order is Pending. Pick one of the Pending sub-statuses, or move the order to Processing first.' ] );

    expect( $order->fresh()->substatus_id )->toBeNull();
} );

it( 'validates the sub-status', function ( mixed $value ): void {
    $this->post( route( 'artisanpack.ecommerce.admin.orders.substatus.update', [ 'order' => Order::factory()->create()->id ] ), [ 'substatus_id' => $value ] )
        ->assertSessionHasErrors( 'substatus_id' );
} )->with( [ 'missing' => null, 'unknown' => 99999 ] );

it( 'explains a sub-status the order has outgrown', function (): void {
    $substatus = OrderSubstatus::factory()->forSystemStatus( 'processing' )->create( [ 'label' => 'Packing' ] );
    $order     = Order::factory()->withSystemStatus( 'complete' )->create( [ 'substatus_id' => $substatus->id ] );

    expect( statusPanel( $order )['substatusWarning'] )->toStartWith( '"Packing" belongs to Processing, but the order is Complete.' );
} );

it( 'summarises a cancel and cancels an unpaid order, releasing its stock', function (): void {
    $order   = Order::factory()->create( [ 'payment_status' => 'pending' ] );
    $product = Product::factory()->create( [ 'name' => 'Linen Shirt' ] );
    $stock   = InventoryItem::factory()->create( [ 'stockable_type' => $product->getMorphClass(), 'stockable_id' => $product->id ] );

    app( InventoryService::class )->reserve( $stock, $order, 2 );

    $panel = statusPanel( $order );

    expect( $panel['cancellation'] )->toMatchArray( [ 'units' => 2, 'refundOwed' => null ] )
        ->and( $panel['cancellation']['reservations'][0]['label'] )->toContain( 'Linen Shirt' );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.cancel', [ 'order' => $order->id ] ), [ 'reason' => 'Customer asked', 'token' => $panel['cancelToken'] ] )
        ->assertSessionHasNoErrors();

    expect( $order->fresh()->system_status )->toBe( 'cancelled' )
        ->and( InventoryReservation::query()->count() )->toBe( 0 )
        ->and( $stock->fresh()->quantity_reserved )->toBe( 0 );
} );

it( 'says a paid order still needs refunding when cancelled', function (): void {
    $order = Order::factory()->withSystemStatus( 'processing' )->create( [ 'payment_status' => 'paid', 'total_amount' => 4_200 ] );

    expect( statusPanel( $order )['cancellation']['refundOwed'] )->toBe( '$42.00' );
} );

it( 'requires a reason to cancel', function (): void {
    $order = Order::factory()->create();
    $token = statusPanel( $order )['cancelToken'];

    $this->post( route( 'artisanpack.ecommerce.admin.orders.cancel', [ 'order' => $order->id ] ), [ 'token' => $token ] )
        ->assertSessionHasErrors( 'reason' );

    expect( $order->fresh()->system_status )->toBe( 'pending' );
} );

it( 'cancels only once per token, and refuses a forged token', function (): void {
    $order = Order::factory()->create();
    $token = statusPanel( $order )['cancelToken'];
    $url   = route( 'artisanpack.ecommerce.admin.orders.cancel', [ 'order' => $order->id ] );

    $this->post( $url, [ 'reason' => 'Fraud', 'token' => 'forged' ] );

    expect( $order->fresh()->system_status )->toBe( 'pending' )
        ->and( queuedToasts() )->toContain( 'This action has expired.' );

    $this->post( $url, [ 'reason' => 'Fraud', 'token' => $token ] );
    $this->post( $url, [ 'reason' => 'Fraud', 'token' => $token ] );

    expect( $order->fresh()->system_status )->toBe( 'cancelled' )
        ->and( queuedToasts() )->toContain( 'That action was already submitted.' )
        ->and( OrderTimelineEntry::query()->where( 'order_id', $order->id )->where( 'event_type', 'order.cancelled' )->count() )->toBeLessThanOrEqual( 1 );
} );

it( 'does not offer cancel once the order can no longer be cancelled', function (): void {
    $order = Order::factory()->withSystemStatus( 'complete' )->create();

    expect( statusPanel( $order )['canCancel'] )->toBeFalse()
        ->and( statusPanel( $order )['cancelToken'] )->toBeNull();
} );
