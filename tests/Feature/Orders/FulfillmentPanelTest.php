<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\ShippingLabelProvider;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Registries\ShippingLabelProviderRegistry;
use ArtisanPackUI\Ecommerce\ValueObjects\ShippingLabel;
use ArtisanPackUI\Ecommerce\ValueObjects\TrackingStatus;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.update' ] );
    $this->actingAs( makeUser() );

    $this->order = Order::factory()->withSystemStatus( 'processing' )->create( [ 'payment_status' => 'paid', 'shipping_method_key' => 'flat-rate' ] );
    $this->shirt = OrderItem::factory()->create( [ 'order_id' => $this->order->id, 'product_snapshot' => [ 'name' => 'Linen Shirt', 'sku' => 'S', 'type' => 'simple', 'options' => [] ], 'quantity' => 2 ] );
    $this->mug   = OrderItem::factory()->create( [ 'order_id' => $this->order->id, 'product_snapshot' => [ 'name' => 'Mug', 'sku' => 'M', 'type' => 'simple', 'options' => [] ], 'quantity' => 1 ] );
} );

/**
 * The fulfillment panel's props on the order page.
 *
 * @param  Order  $order  The order.
 *
 * @return array<string, mixed>
 */
function fulfillmentPanel( Order $order ): array
{
    return collect( orderPage( $order )['panels']['main'] )->firstWhere( 'key', 'fulfillment' )['props'];
}

/**
 * Registers a fake label provider.
 *
 * @param  string  $key     The provider key.
 * @param  int     $labelId  The label id it returns.
 *
 * @return void
 */
function fakeLabelProvider( string $key = 'fake-labels', int $labelId = 4242 ): void
{
    app( ShippingLabelProviderRegistry::class )->register( $key, new class( $key, $labelId ) implements ShippingLabelProvider {
        public function __construct( private string $key, private int $labelId )
        {
        }

        public function key(): string
        {
            return $this->key;
        }

        public function buyLabel( Shipment $shipment ): ShippingLabel
        {
            return new ShippingLabel( $this->labelId, $this->key, strtoupper( $this->key ) . '-' . $shipment->id, 'https://track.example.test/' . $shipment->id, 'usps', 'priority' );
        }

        public function voidLabel( ShippingLabel $label ): void
        {
        }

        public function trackLabel( ShippingLabel $label ): TrackingStatus
        {
            return new TrackingStatus( 'in_transit' );
        }
    } );
}

it( 'lists shipments with carrier, tracking link, status, and items', function (): void {
    $shipment = Shipment::factory()->create( [
        'order_id'        => $this->order->id,
        'carrier'         => 'UPS',
        'service'         => 'Ground',
        'tracking_number' => '1Z999',
        'tracking_url'    => 'https://ups.example.test/1Z999',
        'status'          => 'in_transit',
        'shipped_at'      => now(),
    ] );
    $shipment->items()->create( [ 'order_item_id' => $this->shirt->id, 'quantity' => 1 ] );

    $panel = fulfillmentPanel( $this->order );

    expect( $panel['canShip'] )->toBeTrue()
        ->and( $panel['shipments'][0] )->toMatchArray( [
            'carrier'        => 'UPS · Ground',
            'trackingNumber' => '1Z999',
            'trackingUrl'    => 'https://ups.example.test/1Z999',
            'items'          => [ 'Linen Shirt × 1' ],
            'labelToken'     => null,
        ] )
        ->and( $panel['shipments'][0]['badge']['label'] )->toBe( 'In transit' )
        ->and( $panel['remaining'] )->toBe( [
            [ 'itemId' => $this->shirt->id, 'name' => 'Linen Shirt', 'left' => 1 ],
            [ 'itemId' => $this->mug->id, 'name' => 'Mug', 'left' => 1 ],
        ] )
        ->and( $panel['defaultMethod'] )->toBe( 'flat-rate' );
} );

it( 'does not link a tracking URL that is not http(s)', function (): void {
    Shipment::factory()->create( [ 'order_id' => $this->order->id, 'tracking_url' => 'javascript:alert(1)' ] );

    expect( fulfillmentPanel( $this->order )['shipments'][0]['trackingUrl'] )->toBeNull();
} );

it( 'refuses shipping without order.update', function (): void {
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );

    $panel = fulfillmentPanel( $this->order );

    expect( $panel['canShip'] )->toBeFalse()
        ->and( $panel['shipmentToken'] )->toBeNull();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.shipments.store', [ 'order' => $this->order->id ] ), [] )->assertForbidden();
} );

it( 'ships two of three items today and the third next week', function (): void {
    $url = route( 'artisanpack.ecommerce.admin.orders.shipments.store', [ 'order' => $this->order->id ] );

    $this->post( $url, [
        'quantities'      => [ $this->shirt->id => 2, $this->mug->id => 0 ],
        'method'          => 'flat-rate',
        'carrier'         => 'USPS',
        'tracking_number' => '9400',
        'token'           => fulfillmentPanel( $this->order )['shipmentToken'],
    ] )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->fulfillment_status )->toBe( 'partial' )
        ->and( queuedToasts() )->toContain( 'Shipment created with 2 units.' );

    $panel = fulfillmentPanel( $this->order->fresh() );

    expect( collect( $panel['remaining'] )->pluck( 'left', 'itemId' )->all() )->toBe( [ $this->shirt->id => 0, $this->mug->id => 1 ] );

    $this->post( $url, [ 'quantities' => [ $this->mug->id => 1 ], 'method' => 'flat-rate', 'token' => $panel['shipmentToken'] ] )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->fulfillment_status )->toBe( 'fulfilled' )
        ->and( Shipment::query()->count() )->toBe( 2 )
        ->and( fulfillmentPanel( $this->order->fresh() )['notice'] )->toBe( 'Every item has shipped.' );
} );

it( 'validates the shipment', function ( Closure $data, string $error ): void {
    $payload = $data( $this->shirt->id ) + [ 'method' => 'flat-rate', 'token' => fulfillmentPanel( $this->order )['shipmentToken'] ];

    $this->post( route( 'artisanpack.ecommerce.admin.orders.shipments.store', [ 'order' => $this->order->id ] ), $payload )
        ->assertSessionHasErrors( str_replace( '{shirt}', (string) $this->shirt->id, $error ) );

    expect( Shipment::query()->count() )->toBe( 0 );
} )->with( [
    'over the remaining' => [ static fn ( int $shirt ): array => [ 'quantities' => [ $shirt => 3 ] ], 'quantities.{shirt}' ],
    'nothing chosen'     => [ static fn (): array => [ 'quantities' => [] ], 'quantities' ],
    'no method'          => [ static fn ( int $shirt ): array => [ 'quantities' => [ $shirt => 1 ], 'method' => '' ], 'method' ],
    'unknown method'     => [ static fn ( int $shirt ): array => [ 'quantities' => [ $shirt => 1 ], 'method' => 'forged' ], 'method' ],
    'bad tracking link'  => [ static fn ( int $shirt ): array => [ 'quantities' => [ $shirt => 1 ], 'tracking_url' => 'javascript:alert(1)' ], 'tracking_url' ],
] );

it( 'explains why an unshippable order cannot ship', function ( string $status, string $why ): void {
    $this->order->forceFill( [ 'system_status' => $status ] )->save();

    $panel = fulfillmentPanel( $this->order );

    expect( $panel['unshippableReason'] )->toContain( $why )
        ->and( $panel['canShip'] )->toBeFalse();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.shipments.store', [ 'order' => $this->order->id ] ), [ 'quantities' => [ $this->shirt->id => 1 ], 'method' => 'flat-rate', 'token' => 'x' ] )
        ->assertSessionHasErrors( 'shipment' );
} )->with( [
    'cancelled' => [ 'cancelled', 'This order was canceled' ],
    'refunded'  => [ 'refunded', 'This order was refunded' ],
    'failed'    => [ 'failed', 'payment failed' ],
] );

it( 'does not offer a shipment on an unpaid order unless the store allows it', function (): void {
    $this->order->forceFill( [ 'system_status' => 'pending', 'payment_status' => 'pending' ] )->save();

    expect( fulfillmentPanel( $this->order )['unshippableReason'] )->toBe( 'This order hasn’t been paid yet, so it can’t ship.' );

    config()->set( 'artisanpack.ecommerce.fulfillment.allow_unpaid_shipments', true );

    expect( fulfillmentPanel( $this->order )['canShip'] )->toBeTrue();
} );

it( 'updates the tracking, clears a link, and ignores another order\'s shipment', function (): void {
    $shipment = Shipment::factory()->create( [ 'order_id' => $this->order->id, 'status' => 'pending', 'tracking_url' => 'https://wrong.example.test' ] );
    $foreign  = Shipment::factory()->create();

    $this->patch( route( 'artisanpack.ecommerce.admin.orders.shipments.tracking', [ 'order' => $this->order->id, 'shipment' => $shipment->id ] ), [
        'status'          => 'in_transit',
        'tracking_number' => '1Z123',
        'tracking_url'    => '',
    ] )->assertSessionHasNoErrors();

    $shipment->refresh();

    expect( $shipment->status )->toBe( 'in_transit' )
        ->and( $shipment->tracking_number )->toBe( '1Z123' )
        ->and( $shipment->tracking_url )->toBeNull()
        ->and( $shipment->shipped_at )->not->toBeNull();

    $this->patch( route( 'artisanpack.ecommerce.admin.orders.shipments.tracking', [ 'order' => $this->order->id, 'shipment' => $shipment->id ] ), [ 'status' => 'lost' ] )
        ->assertSessionHasErrors( 'status' );

    $this->patch( route( 'artisanpack.ecommerce.admin.orders.shipments.tracking', [ 'order' => $this->order->id, 'shipment' => $foreign->id ] ), [ 'status' => 'delivered' ] );

    expect( queuedToasts() )->toContain( 'That shipment is not on this order.' )
        ->and( $foreign->fresh()->status )->not->toBe( 'delivered' );
} );

it( 'buys a label only when a label provider is registered, and only once', function (): void {
    $shipment = Shipment::factory()->create( [ 'order_id' => $this->order->id ] );
    $url      = route( 'artisanpack.ecommerce.admin.orders.shipments.label', [ 'order' => $this->order->id, 'shipment' => $shipment->id ] );

    expect( fulfillmentPanel( $this->order )['shipments'][0]['labelToken'] )->toBeNull();

    $this->post( $url, [ 'token' => 'x' ] );

    expect( queuedToasts() )->toContain( 'No shipping label provider is installed.' );

    fakeLabelProvider();

    $token = fulfillmentPanel( $this->order )['shipments'][0]['labelToken'];

    $this->post( $url, [ 'token' => $token ] )->assertSessionHasNoErrors();

    $shipment->refresh();

    expect( $shipment->label_id )->toBe( 4242 )
        ->and( $shipment->tracking_number )->toBe( 'FAKE-LABELS-' . $shipment->id )
        ->and( fulfillmentPanel( $this->order )['shipments'][0] )->toMatchArray( [ 'labelPrinted' => true, 'labelToken' => null ] );

    $this->post( $url, [ 'token' => $token ] );

    expect( queuedToasts() )->toContain( 'This shipment already has a label.' );
} );

it( 'buys each shipment\'s label from the provider chosen for it', function (): void {
    fakeLabelProvider();
    fakeLabelProvider( 'other-labels', 5151 );
    $shipment = Shipment::factory()->create( [ 'order_id' => $this->order->id ] );
    $token    = fulfillmentPanel( $this->order )['shipments'][0]['labelToken'];

    expect( array_column( fulfillmentPanel( $this->order )['labelProviders'], 'value' ) )->toBe( [ 'fake-labels', 'other-labels' ] );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.shipments.label', [ 'order' => $this->order->id, 'shipment' => $shipment->id ] ), [ 'provider' => 'nope', 'token' => $token ] )
        ->assertSessionHasErrors( 'provider' );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.shipments.label', [ 'order' => $this->order->id, 'shipment' => $shipment->id ] ), [ 'provider' => 'other-labels', 'token' => $token ] )
        ->assertSessionHasNoErrors();

    expect( $shipment->fresh()->label_id )->toBe( 5151 );
} );
