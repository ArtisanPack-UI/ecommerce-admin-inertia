<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderEdit;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Models\Shipment;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.update', 'product.viewAny', 'product.view' ] );
    $this->actingAs( makeUser( [ 'name' => 'Ada Admin' ] ) );
    config()->set( 'auth.providers.users.model', Tests\Fixtures\User::class );

    $this->product = Product::factory()->create( [ 'name' => 'Linen Shirt' ] );
    $this->small   = ProductVariant::factory()->create( [ 'product_id' => $this->product->id, 'name' => 'Small', 'sku' => 'SHIRT-S' ] );
    $this->large   = ProductVariant::factory()->create( [ 'product_id' => $this->product->id, 'name' => 'Large', 'sku' => 'SHIRT-L' ] );
    ProductPrice::factory()->forPriceable( $this->large )->create( [ 'currency' => 'USD', 'price_amount' => 1_200 ] );

    $this->order = Order::factory()->create( [
        'subtotal_amount'  => 2_000,
        'total_amount'     => 2_000,
        'shipping_address' => [ 'first_name' => 'Ada', 'address1' => '1 Main St', 'city' => 'Springfield', 'postal_code' => '12345', 'country_code' => 'US' ],
    ] );
    $this->item = OrderItem::factory()->create( [
        'order_id'           => $this->order->id,
        'product_id'         => $this->product->id,
        'product_variant_id' => $this->small->id,
        'product_snapshot'   => [ 'name' => 'Linen Shirt', 'sku' => 'SHIRT-S', 'type' => 'simple', 'options' => [ 'Size' => 'S' ] ],
        'quantity'           => 2,
        'unit_price_amount'  => 1_000,
        'total_amount'       => 2_000,
    ] );
} );

/**
 * The edit panel's props on the order page.
 *
 * @param  Order  $order  The order.
 *
 * @return array<string, mixed>
 */
function editPanel( Order $order ): array
{
    return collect( orderPage( $order )['panels']['main'] )->firstWhere( 'key', 'edits' )['props'];
}

/**
 * The editor's starting draft, changed by `$change`.
 *
 * @param  Order     $order   The order.
 * @param  callable  $change  `( array $draft ): array`.
 *
 * @return array<string, mixed>
 */
function editDraft( Order $order, callable $change ): array
{
    return $change( editPanel( $order )['editor']['draft'] );
}

/**
 * Previews a draft; returns the JSON response.
 *
 * @param  Order                 $order  The order.
 * @param  array<string, mixed>  $draft  The draft.
 *
 * @return Illuminate\Testing\TestResponse
 */
function previewEdit( Order $order, array $draft ): Illuminate\Testing\TestResponse
{
    return test()->postJson( route( 'artisanpack.ecommerce.admin.orders.edits.preview', [ 'order' => $order->id ] ), $draft );
}

/**
 * Previews and applies a draft with the editor's token.
 *
 * @param  Order                 $order   The order.
 * @param  array<string, mixed>  $draft   The draft.
 * @param  string                $reason  The reason.
 *
 * @return Illuminate\Testing\TestResponse
 */
function applyEdit( Order $order, array $draft, string $reason = 'Because' ): Illuminate\Testing\TestResponse
{
    $token = editPanel( $order )['editor']['editToken'];
    $hash  = previewEdit( $order, $draft )->assertOk()->json( 'preview.hash' );

    return test()->post( route( 'artisanpack.ecommerce.admin.orders.edits.store', [ 'order' => $order->id ] ), $draft + [ 'reason' => $reason, 'preview_hash' => $hash, 'token' => $token ] );
}

it( 'sends the edit history and the editor\'s starting draft', function (): void {
    $panel = editPanel( $this->order );

    expect( $panel['canEdit'] )->toBeTrue()
        ->and( $panel['edits'] )->toBe( [] )
        ->and( $panel['editor']['draft']['items'] )->toBe( [ (string) $this->item->id => [ 'quantity' => 2, 'remove' => false, 'variant_id' => $this->small->id ] ] )
        ->and( $panel['editor']['draft']['shipping'] )->toMatchArray( [ 'address1' => '1 Main St', 'company' => null ] )
        ->and( $panel['editor']['variantOptions'][ (string) $this->item->id ] )->toBe( [
            [ 'value' => (string) $this->small->id, 'label' => 'Small' ],
            [ 'value' => (string) $this->large->id, 'label' => 'Large' ],
        ] )
        ->and( $panel['editor']['editToken'] )->toBeString();
} );

it( 'refuses editing without order.update', function (): void {
    Gate::define( 'ecommerce.order.update', static fn (): bool => false );

    expect( editPanel( $this->order )['editor'] )->toBeNull();

    $this->postJson( route( 'artisanpack.ecommerce.admin.orders.edits.preview', [ 'order' => $this->order->id ] ), [] )->assertForbidden();
} );

it( 'previews a quantity change without touching the order, then applies it', function (): void {
    $draft   = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 3 ] ] ] ) );
    $preview = previewEdit( $this->order, $draft )->assertOk()->json( 'preview' );

    expect( $preview['lines'] )->toContain( 'Linen Shirt: quantity 2 → 3' )
        ->and( $preview['totalLabel'] )->toBe( 'Total: $20.00 → $30.00' )
        ->and( $preview['paymentNote'] )->toContain( 'Payment action required: the total rises by $10.00' )
        ->and( $this->item->fresh()->quantity )->toBe( 2 )
        ->and( OrderEdit::query()->count() )->toBe( 0 );

    applyEdit( $this->order, $draft, 'Customer added one' )->assertSessionHasNoErrors();

    expect( $this->item->fresh()->quantity )->toBe( 3 )
        ->and( $this->order->fresh()->total_amount )->toBe( 3_000 )
        ->and( OrderEdit::query()->sole()->reason )->toBe( 'Customer added one' )
        ->and( queuedToasts() )->toContain( 'Order updated. Payment action required.' );

    $history = editPanel( $this->order->fresh() )['edits'][0];

    expect( $history )->toMatchArray( [ 'reason' => 'Customer added one', 'actor' => 'Ada Admin', 'canRollback' => true ] )
        ->and( $history['lines'] )->toContain( 'Linen Shirt: quantity 2 → 3' );
} );

it( 'changes a size by replacing the line with the new variant', function (): void {
    $draft = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'variant_id' => $this->large->id ] ] ] ) );

    applyEdit( $this->order, $draft, 'Wrong size' )->assertSessionHasNoErrors();

    $line = $this->order->fresh()->items()->sole();

    expect( $line->product_variant_id )->toBe( $this->large->id )
        ->and( $line->quantity )->toBe( 2 )
        ->and( $line->unit_price_amount )->toBe( 1_200 )
        ->and( $line->product_snapshot['sku'] )->toBe( 'SHIRT-L' );
} );

it( 'fixes a postal code and keeps the address\'s other fields', function (): void {
    $draft = editDraft( $this->order, static fn ( array $draft ): array => array_replace_recursive( $draft, [ 'shipping' => [ 'postal_code' => '54321' ] ] ) );

    expect( previewEdit( $this->order, $draft )->json( 'preview.lines' ) )->toContain( 'Shipping address changed.' );

    applyEdit( $this->order, $draft, 'Typo' )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->shipping_address )->toMatchArray( [ 'postal_code' => '54321', 'address1' => '1 Main St', 'city' => 'Springfield' ] );
} );

it( 'looks up a product to add, priced on the server, and adds it', function (): void {
    $url = route( 'artisanpack.ecommerce.admin.orders.edits.product', [ 'order' => $this->order->id ] );

    $this->getJson( $url . '?product_id=' . $this->product->id )
        ->assertOk()
        ->assertJsonPath( 'variants.1.label', 'Large' )
        ->assertJsonPath( 'line', null );

    $this->getJson( $url . '?add=1&quantity=1&product_id=' . $this->product->id )->assertJsonValidationErrors( 'variant_id' );
    $this->getJson( $url . '?add=1&quantity=1&product_id=' . $this->product->id . '&variant_id=' . $this->small->id )->assertJsonValidationErrors( 'product_id' );

    $this->getJson( $url . '?add=1&quantity=1&product_id=' . $this->product->id . '&variant_id=' . $this->large->id )
        ->assertOk()
        ->assertJsonPath( 'line.name', 'Linen Shirt' )
        ->assertJsonPath( 'line.unitPrice', '$12.00' );

    $draft = editDraft( $this->order, fn ( array $draft ): array => [ ...$draft, 'new_items' => [ [ 'product_id' => $this->product->id, 'variant_id' => $this->large->id, 'quantity' => 1, 'unit_price_amount' => 1 ] ] ] );

    expect( previewEdit( $this->order, $draft )->json( 'newLines.0.unitPrice' ) )->toBe( '$12.00' );

    applyEdit( $this->order, $draft, 'Add one' )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->items()->count() )->toBe( 2 )
        ->and( $this->order->fresh()->total_amount )->toBe( 3_200 )
        ->and( $this->order->fresh()->items()->where( 'product_variant_id', $this->large->id )->sole()->unit_price_amount )->toBe( 1_200 );
} );

it( 'refuses to add a product that is not active, or without product.view', function (): void {
    $url   = route( 'artisanpack.ecommerce.admin.orders.edits.product', [ 'order' => $this->order->id ] );
    $draft = Product::factory()->draft()->create();

    $this->getJson( $url . '?add=1&quantity=1&product_id=' . $draft->id )->assertJsonValidationErrors( 'product_id' );

    Gate::define( 'ecommerce.product.view', static fn (): bool => false );

    $this->getJson( $url . '?add=1&quantity=1&product_id=' . $this->product->id . '&variant_id=' . $this->large->id )->assertForbidden();
} );

it( 'validates the edit', function ( Closure $change, string $error ): void {
    $draft = editDraft( $this->order, fn ( array $draft ): array => $change( $draft, (string) $this->item->id ) );

    previewEdit( $this->order, $draft )->assertJsonValidationErrors( str_replace( '{item}', (string) $this->item->id, $error ) );

    expect( OrderEdit::query()->count() )->toBe( 0 );
} )->with( [
    'nothing changed' => [ static fn ( array $draft ): array => $draft, 'edit' ],
    'zero quantity'   => [ static fn ( array $draft, string $item ): array => array_replace_recursive( $draft, [ 'items' => [ $item => [ 'quantity' => 0 ] ] ] ), 'items.{item}.quantity' ],
    'last item gone'  => [ static fn ( array $draft, string $item ): array => array_replace_recursive( $draft, [ 'items' => [ $item => [ 'remove' => true ] ] ] ), 'items' ],
    'bad country'     => [ static fn ( array $draft ): array => array_replace_recursive( $draft, [ 'shipping' => [ 'country_code' => 'USA' ] ] ), 'shipping.country_code' ],
    'unknown method'  => [ static fn ( array $draft ): array => [ ...$draft, 'shipping_method' => 'teleport' ], 'shipping_method' ],
    'no addresses'    => [ static fn ( array $draft ): array => [ ...$draft, 'shipping' => [], 'billing' => [] ], 'edit' ],
] );

it( 'needs a reason to apply', function (): void {
    $draft = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 3 ] ] ] ) );

    applyEdit( $this->order, $draft, '' )->assertSessionHasErrors( 'reason' );

    expect( $this->item->fresh()->quantity )->toBe( 2 );
} );

it( 'refuses to apply an edit that was never previewed, or changed after the preview', function (): void {
    $draft = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 3 ] ] ] ) );
    $token = editPanel( $this->order )['editor']['editToken'];
    $url   = route( 'artisanpack.ecommerce.admin.orders.edits.store', [ 'order' => $this->order->id ] );

    $this->post( $url, $draft + [ 'reason' => 'Unseen', 'token' => $token ] )
        ->assertSessionHasErrors( [ 'edit' => 'The changes were edited after the preview. Preview them again.' ] );

    $hash    = previewEdit( $this->order, $draft )->json( 'preview.hash' );
    $changed = array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 5 ] ] ] );

    $this->post( $url, $changed + [ 'reason' => 'Changed', 'preview_hash' => $hash, 'token' => $token ] )->assertSessionHasErrors( 'edit' );
    $this->post( $url, $changed + [ 'reason' => 'Changed', 'preview_hash' => hash( 'sha256', (string) json_encode( [] ) ), 'token' => $token ] )->assertSessionHasErrors( 'edit' );

    expect( $this->item->fresh()->quantity )->toBe( 2 );

    $this->post( $url, $draft + [ 'reason' => 'Seen', 'preview_hash' => $hash, 'token' => $token ] )->assertSessionHasNoErrors();

    expect( $this->item->fresh()->quantity )->toBe( 3 );
} );

it( 'ignores lines from another order and malformed lines', function (): void {
    $foreign = OrderItem::factory()->create( [ 'quantity' => 4 ] );
    $draft   = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 3 ], (string) $foreign->id => [ 'quantity' => 1, 'remove' => true ] ] ] ) );

    applyEdit( $this->order, $draft, 'x' )->assertSessionHasNoErrors();

    expect( $foreign->fresh()->quantity )->toBe( 4 );
} );

it( 'rolls back only the latest edit, once per token', function (): void {
    $draft = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'items' => [ (string) $this->item->id => [ 'quantity' => 5 ] ] ] ) );

    applyEdit( $this->order, $draft, 'Mistake' )->assertSessionHasNoErrors();

    $edit    = OrderEdit::query()->sole();
    $history = editPanel( $this->order->fresh() )['edits'][0];

    expect( $history['rollbackTitle'] )->toBe( 'Roll back edit #' . $edit->id . '?' );

    $this->post( $history['rollbackUrl'], [ 'token' => $history['rollbackToken'] ] )->assertSessionHasNoErrors();

    expect( $this->item->fresh()->quantity )->toBe( 2 )
        ->and( OrderEdit::query()->count() )->toBe( 2 )
        ->and( queuedToasts() )->toContain( 'rolled back.' );

    $this->post( $history['rollbackUrl'], [ 'token' => $history['rollbackToken'] ] );

    expect( OrderEdit::query()->count() )->toBe( 2 )
        ->and( queuedToasts() )->toContain( 'Only the latest edit can be rolled back.' );
} );

it( 'needs order.edit-fulfilled once fulfillment has started, and then only edits addresses', function (): void {
    $this->order->forceFill( [ 'fulfillment_status' => 'partial' ] )->save();
    Gate::define( 'ecommerce.order.edit-fulfilled', static fn (): bool => false );

    expect( editPanel( $this->order )['editor'] )->toBeNull();

    $this->postJson( route( 'artisanpack.ecommerce.admin.orders.edits.preview', [ 'order' => $this->order->id ] ), [] )->assertForbidden();

    grantAbilities( [ 'order.edit-fulfilled' ] );

    expect( editPanel( $this->order )['fulfillmentStarted'] )->toBeTrue();

    $draft = editDraft( $this->order, fn ( array $draft ): array => array_replace_recursive( $draft, [ 'shipping' => [ 'city' => 'Shelbyville' ], 'items' => [ (string) $this->item->id => [ 'quantity' => 9 ] ] ] ) );

    applyEdit( $this->order, $draft, 'Moved' )->assertSessionHasNoErrors();

    expect( $this->order->fresh()->shipping_address['city'] )->toBe( 'Shelbyville' )
        ->and( $this->item->fresh()->quantity )->toBe( 2 );
} );

it( 'blocks editing once a label has been printed', function (): void {
    Shipment::factory()->create( [ 'order_id' => $this->order->id, 'label_id' => 99 ] );

    $panel = editPanel( $this->order );

    expect( $panel['blockedReason'] )->toContain( 'A shipping label has been printed for this order' )
        ->and( $panel['editor'] )->toBeNull();

    $this->postJson( route( 'artisanpack.ecommerce.admin.orders.edits.preview', [ 'order' => $this->order->id ] ), [] )
        ->assertJsonValidationErrors( 'edit' );
} );
