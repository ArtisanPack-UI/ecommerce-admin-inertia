<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\PaymentGateway;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\ValueObjects\RefundResult;
use Money\Money;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.refund' ] );
    $this->actingAs( $this->user = makeUser( [ 'name' => 'Grace Hopper' ] ) );
    config()->set( 'auth.providers.users.model', Tests\Fixtures\User::class );

    fakeRefundGateway();

    // The engine folds shipping and tax into each line's total, so the
    // lines add up to the order total: shirts 3,000 + gift wrap 500.
    $this->order = Order::factory()->create( [
        'payment_status'      => 'paid',
        'payment_gateway_key' => 'fake',
        'subtotal_amount'     => 3_500,
        'shipping_amount'     => 0,
        'total_amount'        => 3_500,
    ] );
    $this->product = Product::factory()->create();
    $this->item    = OrderItem::factory()->create( [
        'order_id'          => $this->order->id,
        'product_id'        => $this->product->id,
        'product_snapshot'  => [ 'name' => 'Linen Shirt', 'sku' => 'SHIRT', 'type' => 'simple', 'options' => [] ],
        'quantity'          => 3,
        'unit_price_amount' => 1_000,
        'total_amount'      => 3_000,
    ] );
    $this->wrap = OrderItem::factory()->create( [
        'order_id'          => $this->order->id,
        'product_id'        => null,
        'product_snapshot'  => [ 'name' => 'Gift wrap', 'sku' => 'WRAP', 'type' => 'simple', 'options' => [] ],
        'quantity'          => 1,
        'unit_price_amount' => 500,
        'total_amount'      => 500,
    ] );
} );

/**
 * Registers a fake gateway under `$key`.
 *
 * @param  bool         $partial   Whether it refunds part of an order.
 * @param  string|null  $declined  The decline message, if it declines.
 * @param  string       $key       The gateway key.
 *
 * @return PaymentGateway
 */
function fakeRefundGateway( bool $partial = true, ?string $declined = null, string $key = 'fake' ): PaymentGateway
{
    $gateway = Mockery::mock( PaymentGateway::class );
    $gateway->shouldReceive( 'key' )->andReturn( $key );
    $gateway->shouldReceive( 'label' )->andReturn( 'Fake Pay' );
    $gateway->shouldReceive( 'supportsRefunds' )->andReturn( true );
    $gateway->shouldReceive( 'supportsPartialRefunds' )->andReturn( $partial );
    $gateway->shouldReceive( 'refund' )->andReturnUsing( static fn ( Order $order, Money $amount ): RefundResult => null === $declined
        ? RefundResult::success( $amount, 're_panel_1' )
        : RefundResult::failure( $amount, 'declined', $declined ) );

    app( PaymentGatewayRegistry::class )->register( $key, $gateway );

    return $gateway;
}

/**
 * The refunds panel's props on the order page.
 *
 * @param  Order                 $order  The order.
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function refundsPanel( Order $order, array $query = [] ): array
{
    return collect( orderPage( $order, $query )['panels']['main'] )->firstWhere( 'key', 'refunds' )['props'];
}

/**
 * Posts a refund with the panel's token.
 *
 * @param  Order                 $order  The order.
 * @param  array<string, mixed>  $data   The refund.
 * @param  string|null           $token  The token; the panel's when null.
 *
 * @return Illuminate\Testing\TestResponse
 */
function postRefund( Order $order, array $data, ?string $token = null ): Illuminate\Testing\TestResponse
{
    $token ??= refundsPanel( $order )['refundToken'];

    return test()->post( route( 'artisanpack.ecommerce.admin.orders.refunds.store', [ 'order' => $order->id ] ), $data + [ 'token' => $token ] );
}

it( 'renders the refund history with issuer and gateway reference', function (): void {
    Refund::factory()->create( [
        'order_id'          => $this->order->id,
        'amount'            => 1_000,
        'currency'          => 'USD',
        'reason'            => 'Damaged',
        'gateway_reference' => 're_history_9',
        'issued_by_user_id' => $this->user->id,
    ] );

    $panel = refundsPanel( $this->order );

    expect( $panel['refundable']['formatted'] )->toBe( '$35.00' )
        ->and( $panel['canRefund'] )->toBeTrue()
        ->and( $panel['refunds'][0] )->toMatchArray( [ 'reason' => 'Damaged', 'issuedBy' => 'Grace Hopper', 'gatewayReference' => 're_history_9', 'statusLabel' => 'Refunded' ] )
        ->and( $panel['refunds'][0]['amount']['formatted'] )->toBe( '$10.00' )
        ->and( $panel['items'][0] )->toMatchArray( [ 'name' => 'Linen Shirt', 'remainingUnits' => 3, 'totalAmount' => 3_000, 'remainingAmount' => 3_000 ] );
} );

it( 'hides and refuses refunds without order.refund', function (): void {
    Gate::define( 'ecommerce.order.refund', static fn (): bool => false );

    $panel = refundsPanel( $this->order );

    expect( $panel['canRefund'] )->toBeFalse()
        ->and( $panel['refundToken'] )->toBeNull();

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 500, 'expected_total' => 500 ], 'x' )->assertForbidden();
} );

it( 'refunds one of three items and restocks it', function (): void {
    $stock = InventoryItem::factory()->create( [ 'stockable_type' => $this->product->getMorphClass(), 'stockable_id' => $this->product->id, 'quantity_on_hand' => 4 ] );

    postRefund( $this->order, [
        'mode'           => 'items',
        'lines'          => [ $this->item->id => [ 'quantity' => 1, 'amount' => 1_000, 'restock' => true ] ],
        'reason'         => 'Wrong size',
        'expected_total' => 1_000,
    ] )->assertSessionHasNoErrors();

    $refund = Refund::query()->with( 'items' )->sole();

    expect( $refund->amount )->toBe( 1_000 )
        ->and( $refund->reason )->toBe( 'Wrong size' )
        ->and( $refund->issued_by_user_id )->toBe( $this->user->id )
        ->and( $refund->items->first()->restock )->toBeTrue()
        ->and( $stock->fresh()->quantity_on_hand )->toBe( 5 )
        ->and( $this->order->fresh()->payment_status )->toBe( 'partially_refunded' )
        ->and( queuedToasts() )->toContain( 'Refunded $10.00.' );
} );

it( 'refunds shipping only as a free amount, and the full order', function (): void {
    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 500, 'expected_total' => 500 ] )->assertSessionHasNoErrors();

    expect( Refund::query()->with( 'items' )->sole()->items->first()->quantity )->toBe( 0 );

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 3_000, 'expected_total' => 3_000 ] )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->payment_status )->toBe( 'refunded' )
        ->and( refundsPanel( $this->order )['canRefund'] )->toBeFalse();
} );

it( 'validates the refund', function ( string $mode, Closure $data, string $error ): void {
    postRefund( $this->order, [ 'mode' => $mode, 'expected_total' => 0 ] + $data( $this->item->id ) )
        ->assertSessionHasErrors( str_replace( '{item}', (string) $this->item->id, $error ) );

    expect( Refund::query()->count() )->toBe( 0 );
} )->with( [
    'nothing chosen'     => [ 'items', static fn (): array => [], 'lines' ],
    'too many units'     => [ 'items', static fn ( int $item ): array => [ 'lines' => [ $item => [ 'quantity' => 4, 'amount' => 100 ] ] ], 'lines.{item}.quantity' ],
    'units no amount'    => [ 'items', static fn ( int $item ): array => [ 'lines' => [ $item => [ 'quantity' => 1, 'amount' => 0 ] ] ], 'lines.{item}.amount' ],
    'amount over total'  => [ 'amount', static fn (): array => [ 'amount' => 3_501 ], 'amount' ],
    'amount missing'     => [ 'amount', static fn (): array => [], 'amount' ],
    'unknown mode'       => [ 'bogus', static fn (): array => [], 'mode' ],
    'more than the line' => [ 'items', static fn ( int $item ): array => [ 'lines' => [ $item => [ 'quantity' => 1, 'amount' => 3_001 ] ] ], 'lines.{item}.amount' ],
] );

it( 'only offers the full balance when the gateway cannot refund part of an order', function (): void {
    fakeRefundGateway( partial: false, key: 'full-only' );
    $this->order->update( [ 'payment_gateway_key' => 'full-only' ] );

    $panel = refundsPanel( $this->order );

    expect( $panel['supportsPartial'] )->toBeFalse()
        ->and( $panel['defaultMode'] )->toBe( 'amount' );

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 1_000, 'expected_total' => 1_000 ] )
        ->assertSessionHasErrors( [ 'refund' => 'Fake Pay can only refund the full remaining balance of $35.00.' ] );

    expect( Refund::query()->count() )->toBe( 0 );
} );

it( 'shows the gateway\'s refusal and keeps the failed refund on record', function (): void {
    fakeRefundGateway( declined: 'The card has expired.', key: 'declining' );
    $this->order->update( [ 'payment_gateway_key' => 'declining' ] );

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 500, 'expected_total' => 500 ] )
        ->assertSessionHasErrors( 'refund' );

    expect( Refund::query()->sole()->status )->toBe( Refund::STATUS_FAILED )
        ->and( OrderTimelineEntry::query()->where( 'order_id', $this->order->id )->where( 'event_type', 'refund.failed' )->count() )->toBe( 1 )
        ->and( refundsPanel( $this->order )['refunds'][0] )->toMatchArray( [ 'status' => 'failed', 'statusLabel' => 'Failed' ] );
} );

it( 'refunds only once per token', function (): void {
    $token = refundsPanel( $this->order )['refundToken'];

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 500, 'expected_total' => 500 ], $token );
    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 500, 'expected_total' => 500 ], $token );

    expect( Refund::query()->count() )->toBe( 1 )
        ->and( queuedToasts() )->toContain( 'That action was already submitted.' );
} );

it( 'refuses a refund whose total changed after it was shown, and keeps the token', function (): void {
    $token = refundsPanel( $this->order )['refundToken'];

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 3_000, 'expected_total' => 1_000 ], $token )
        ->assertSessionHasErrors( [ 'refund' => 'The amount changed. Check it and confirm again.' ] );

    expect( Refund::query()->count() )->toBe( 0 );

    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 3_000, 'expected_total' => 3_000 ], $token )->assertSessionHasNoErrors();

    expect( Refund::query()->sole()->amount )->toBe( 3_000 );
} );

it( 'explains an order whose gateway is missing', function (): void {
    $this->order->update( [ 'payment_gateway_key' => 'gone' ] );

    $panel = refundsPanel( $this->order );

    expect( $panel['refundProblem'] )->toContain( 'The payment gateway "gone" is not installed' )
        ->and( $panel['canRefund'] )->toBeFalse();
} );

it( 'ignores lines for another order\'s items', function (): void {
    $foreign = OrderItem::factory()->create( [ 'quantity' => 1, 'total_amount' => 900 ] );

    postRefund( $this->order, [
        'mode'           => 'items',
        'lines'          => [ $foreign->id => [ 'quantity' => 1, 'amount' => 900 ], $this->item->id => [ 'quantity' => 1, 'amount' => 1_000 ] ],
        'expected_total' => 1_000,
    ] )->assertSessionHasNoErrors();

    expect( Refund::query()->with( 'items' )->sole()->items->pluck( 'order_item_id' )->all() )->toBe( [ $this->item->id ] );
} );

it( 'drops lines keyed by a look-alike of an item id, so they cannot skip validation and restock', function ( string $suffix ): void {
    $stock = InventoryItem::factory()->create( [ 'stockable_type' => $this->product->getMorphClass(), 'stockable_id' => $this->product->id, 'quantity_on_hand' => 4 ] );

    postRefund( $this->order, [
        'mode'           => 'items',
        'lines'          => [ '0' . $this->item->id . $suffix => [ 'quantity' => 100_000, 'amount' => 1, 'restock' => true ] ],
        'expected_total' => 1,
    ] )->assertSessionHasErrors( 'lines' );

    expect( Refund::query()->count() )->toBe( 0 )
        ->and( $stock->fresh()->quantity_on_hand )->toBe( 4 );
} )->with( [ 'leading zero' => '', 'trailing space' => ' ', 'trailing letters' => 'abc' ] );

it( 'opens the refund dialog from ?action=refund only when a refund can be made', function (): void {
    expect( refundsPanel( $this->order, [ 'action' => 'refund' ] )['open'] )->toBeTrue()
        ->and( refundsPanel( $this->order )['open'] )->toBeFalse();

    Gate::define( 'ecommerce.order.refund', static fn (): bool => false );

    expect( refundsPanel( $this->order, [ 'action' => 'refund' ] )['open'] )->toBeFalse();
} );

it( 'tells the client what is left on each line after an earlier amount refund', function (): void {
    postRefund( $this->order, [ 'mode' => 'amount', 'amount' => 2_500, 'expected_total' => 2_500 ] )->assertSessionHasNoErrors();

    $shirt = collect( refundsPanel( $this->order )['items'] )->firstWhere( 'id', $this->item->id );

    expect( $shirt )->toMatchArray( [ 'remainingUnits' => 3, 'remainingAmount' => 500, 'leftLabel' => '3 of 3 left to refund' ] );
} );
