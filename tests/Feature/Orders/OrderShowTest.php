<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionUsage;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.order.taxBreakdown' );
    removeAllFilters( 'ap.ecommerceAdminInertia.kanban.boardUrl' );
    AdminBroadcasts::fakeGraphQl( null );
} );

it( 'renders the order page with the item rows from their snapshots', function (): void {
    $order = Order::factory()->create( [ 'order_number' => 'A1B2C3D4' ] );
    OrderItem::factory()->create( [
        'order_id'           => $order->id,
        'product_snapshot'   => [ 'name' => 'Linen Shirt', 'sku' => 'SHIRT-M-BLUE', 'type' => 'simple', 'options' => [ 'Size' => 'M', 'Colour' => 'Blue' ] ],
        'quantity'           => 2,
        'unit_price_amount'  => 2500,
        'discount_amount'    => 500,
        'tax_amount'         => 360,
        'total_amount'       => 4860,
        'fulfillment_status' => 'fulfilled',
    ] );

    $this->get( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Orders/Show' )
            ->where( 'orderId', $order->id )
            ->where( 'order.title', 'Order #A1B2C3D4' )
            ->where( 'order.items.0.name', 'Linen Shirt' )
            ->where( 'order.items.0.options', [ 'Size: M', 'Colour: Blue' ] )
            ->where( 'order.items.0.sku', 'SHIRT-M-BLUE' )
            ->where( 'order.items.0.unitPrice.formatted', '$25.00' )
            ->where( 'order.items.0.discount.formatted', '−$5.00' )
            ->where( 'order.items.0.discountZero', false )
            ->where( 'order.items.0.tax.formatted', '$3.60' )
            ->where( 'order.items.0.total.formatted', '$48.60' )
            ->where( 'order.items.0.fulfillment.label', 'Fulfilled' )
            ->where( 'order.taxLabel', 'Tax' ) );
} );

it( 'still renders an item whose product was deleted', function (): void {
    $product = Product::factory()->create();
    $order   = Order::factory()->create();
    OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_id' => $product->id, 'product_snapshot' => [ 'name' => 'Retired Mug', 'sku' => 'MUG-1', 'type' => 'simple', 'options' => [] ] ] );

    $product->delete();

    $props = orderPage( $order );

    expect( $props['order']['items'][0]['name'] )->toBe( 'Retired Mug' )
        ->and( $props['order']['items'][0]['gone'] )->toBeTrue();
} );

it( 'is denied without order.view', function (): void {
    Gate::define( 'ecommerce.order.view', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => Order::factory()->create()->id ] ) )->assertForbidden();
} );

it( 'is not found for a missing order', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => 999 ] ) )->assertNotFound();
} );

it( 'answers 403, not 404, for a missing order when the user cannot list orders', function (): void {
    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => 999 ] ) )->assertForbidden();
} );

it( 'lists totals with promotion names, refunds, and net', function (): void {
    $order     = Order::factory()->create( [ 'subtotal_amount' => 10_000, 'discount_amount' => 1_000, 'shipping_amount' => 500, 'tax_amount' => 760, 'total_amount' => 10_260, 'total_refunded_amount' => 2_000 ] );
    $promotion = Promotion::factory()->create( [ 'name' => 'Spring Sale' ] );
    PromotionUsage::factory()->create( [ 'order_id' => $order->id, 'promotion_id' => $promotion->id, 'amount_discounted' => 1_000 ] );

    $lines = collect( orderPage( $order )['order']['totals']['lines'] )->keyBy( 'key' );

    expect( $lines->keys()->all() )->toContain( 'subtotal', 'shipping', 'tax-0', 'total', 'refunded', 'net' )
        ->and( $lines->first( static fn ( array $line ): bool => str_starts_with( $line['key'], 'discount-' ) )['label'] )->toBe( 'Discount: Spring Sale' )
        ->and( $lines['refunded']['amount']['formatted'] )->toBe( '−$20.00' )
        ->and( $lines['net']['amount']['formatted'] )->toBe( '$82.60' )
        ->and( $lines['net']['emphasis'] )->toBeTrue()
        ->and( $lines['total']['emphasis'] )->toBeTrue();
} );

it( 'shows the tax breakdown the engine recorded, or its legacy key, or one line', function ( array $meta, array $labels ): void {
    $order = Order::factory()->create( [ 'tax_amount' => 900, 'meta' => $meta ] );

    $taxes = collect( orderPage( $order )['order']['totals']['lines'] )->filter( static fn ( array $line ): bool => str_starts_with( $line['key'], 'tax-' ) );

    expect( $taxes->pluck( 'label' )->values()->all() )->toBe( $labels );
} )->with( [
    'breakdown'    => [ [ 'tax_breakdown' => [ [ 'label' => 'State', 'amount' => 600 ], [ 'label' => 'County', 'amount' => 300 ] ] ], [ 'State', 'County' ] ],
    'legacy key'   => [ [ 'tax_lines' => [ [ 'label' => 'VAT', 'amount' => 900 ] ] ], [ 'VAT' ] ],
    'no breakdown' => [ [], [ 'Tax' ] ],
] );

it( 'lets a satellite describe the tax breakdown', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.order.taxBreakdown', static fn ( array $lines ): array => [ [ 'label' => 'GST', 'amount' => 50 ], [ 'label' => 'PST', 'amount' => 70 ], 'junk' ] );

    $taxes = collect( orderPage( Order::factory()->create() )['order']['totals']['lines'] )->filter( static fn ( array $line ): bool => str_starts_with( $line['key'], 'tax-' ) );

    expect( $taxes->pluck( 'label' )->values()->all() )->toBe( [ 'GST', 'PST' ] );
} );

it( 'adds store-currency amounts only for an order in another currency', function (): void {
    $foreign = Order::factory()->create( [ 'currency' => 'EUR', 'base_currency' => 'USD', 'fx_rate_to_base_e8' => 110_000_000, 'subtotal_amount' => 1_000, 'total_amount' => 1_000 ] );
    $local   = Order::factory()->create( [ 'currency' => 'USD', 'base_currency' => 'USD' ] );

    $totals = orderPage( $foreign )['order']['totals'];

    expect( $totals['baseCurrency'] )->toBe( 'USD' )
        ->and( $totals['rateNote'] )->toContain( 'exchange rate' )
        ->and( collect( $totals['lines'] )->firstWhere( 'key', 'subtotal' )['base']['amount'] )->toBe( 1_100 )
        ->and( orderPage( $local )['order']['totals']['baseCurrency'] )->toBeNull();
} );

it( 'shows the customer, guest and claimed flags, addresses, and payment', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Grace', 'last_name' => 'Hopper', 'user_id' => null ] );
    $order    = Order::factory()->create( [
        'customer_id'       => $customer->id,
        'email'             => 'grace@example.test',
        'phone'             => '+1 555 0100',
        'is_claimed'        => false,
        'payment_reference' => 'pi_123',
        'shipping_address'  => [ 'first_name' => 'Grace', 'address1' => '1 Navy Way', 'city' => 'Arlington', 'country_code' => 'US' ],
        'billing_address'   => [ 'country_code' => 'US', 'city' => 'Arlington', 'address1' => '1 Navy Way', 'first_name' => 'Grace', 'company' => '' ],
    ] );

    $props = orderPage( $order )['order'];

    expect( $props['customer'] )->toMatchArray( [ 'label' => 'Grace Hopper', 'email' => 'grace@example.test', 'phone' => '+1 555 0100', 'isGuest' => true, 'claimed' => false, 'url' => null ] )
        ->and( $props['billingSameAsShipping'] )->toBeTrue()
        ->and( $props['shipping']['lines'] )->not->toBeEmpty()
        ->and( $props['payment']['reference'] )->toBe( 'pi_123' );
} );

it( 'shows board assignments with each board\'s column label, color and time in column', function (): void {
    $packing = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing', 'label' => 'Packing', 'color' => '#112233' ] );
    $board   = KanbanBoard::factory()->create( [ 'name' => 'Shipping' ] );
    KanbanColumn::factory()->create( [ 'board_id' => $board->id, 'substatus_id' => $packing->id, 'label_override' => 'Being packed', 'color_override' => '#AABBCC' ] );
    $other = KanbanBoard::factory()->create( [ 'name' => 'Returns' ] );
    $order = Order::factory()->create( [ 'system_status' => 'processing' ] );
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $board->id, 'substatus_id' => $packing->id, 'assigned_at' => now()->subDays( 5 ), 'moved_at' => now()->subHours( 3 ) ] );
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $other->id, 'substatus_id' => $packing->id, 'moved_at' => null, 'assigned_at' => now()->subDays( 2 ) ] );

    $boards = orderPage( $order )['boards'];

    expect( $boards['canMove'] )->toBeFalse()
        ->and( $boards['assignments'][0] )->toMatchArray( [ 'boardName' => 'Shipping', 'columnLabel' => 'Being packed', 'columnColor' => '#AABBCC', 'url' => null ] )
        ->and( $boards['assignments'][0]['since']['label'] )->toBe( 'In this column for 3 hours' )
        ->and( $boards['assignments'][1] )->toMatchArray( [ 'boardName' => 'Returns', 'columnLabel' => 'Packing', 'columnColor' => '#112233' ] );
} );

it( 'links each board through the boardUrl filter, with the order\'s card', function (): void {
    grantAbilities( [ 'kanbanBoard.view' ] );
    $board = KanbanBoard::factory()->create();
    $order = Order::factory()->create();
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $board->id ] );

    expect( orderPage( $order )['boards']['assignments'][0]['url'] )->toBeNull();

    addFilter( 'ap.ecommerceAdminInertia.kanban.boardUrl', static fn ( ?string $url, KanbanBoard $board, array $query ): string => '/boards/' . $board->id . '?card=' . $query['card'] );

    expect( orderPage( $order )['boards']['assignments'][0]['url'] )->toBe( '/boards/' . $board->id . '?card=' . $order->id );
} );

it( 'adds the order to a board through the routing service', function (): void {
    grantAbilities( [ 'kanbanCard.move' ] );
    $packing = OrderSubstatus::factory()->create( [ 'system_status' => 'processing', 'key' => 'packing', 'label' => 'Packing' ] );
    $board   = KanbanBoard::factory()->create( [ 'name' => 'Warehouse' ] );
    KanbanColumn::factory()->create( [ 'board_id' => $board->id, 'substatus_id' => $packing->id ] );
    $order = Order::factory()->create( [ 'system_status' => 'processing' ] );

    expect( orderPage( $order )['boards']['options'] )->toBe( [ [ 'value' => (string) $board->id, 'label' => 'Warehouse' ] ] );

    $this->post( route( 'artisanpack.ecommerce.admin.orders.boards.store', [ 'order' => $order->id ] ), [ 'board_id' => $board->id ] )
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect( OrderBoardAssignment::query()->where( 'order_id', $order->id )->where( 'board_id', $board->id )->whereNull( 'removed_at' )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Added to' );
} );

it( 'validates the board to add', function (): void {
    grantAbilities( [ 'kanbanCard.move' ] );
    $order    = Order::factory()->create();
    $inactive = KanbanBoard::factory()->create( [ 'is_active' => false ] );
    $onIt     = KanbanBoard::factory()->create();
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $onIt->id ] );
    $url = route( 'artisanpack.ecommerce.admin.orders.boards.store', [ 'order' => $order->id ] );

    $this->post( $url, [] )->assertSessionHasErrors( 'board_id' );
    $this->post( $url, [ 'board_id' => $inactive->id ] )->assertSessionHasErrors( 'board_id' );
    $this->post( $url, [ 'board_id' => $onIt->id ] )->assertSessionHasErrors( [ 'board_id' => 'The order is already on that board.' ] );
} );

it( 'removes the order from a board', function (): void {
    grantAbilities( [ 'kanbanCard.move' ] );
    $board = KanbanBoard::factory()->create( [ 'name' => 'Warehouse' ] );
    $order = Order::factory()->create();
    OrderBoardAssignment::factory()->create( [ 'order_id' => $order->id, 'board_id' => $board->id ] );

    $this->delete( route( 'artisanpack.ecommerce.admin.orders.boards.destroy', [ 'order' => $order->id, 'board' => $board->id ] ) )->assertRedirect();

    expect( OrderBoardAssignment::query()->where( 'order_id', $order->id )->whereNull( 'removed_at' )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'Removed from' );

    $this->delete( route( 'artisanpack.ecommerce.admin.orders.boards.destroy', [ 'order' => $order->id, 'board' => $board->id ] ) )->assertRedirect();

    expect( queuedToasts() )->toContain( 'The order is not on that board.' );
} );

it( 'refuses board changes without kanbanCard.move', function (): void {
    $board = KanbanBoard::factory()->create();
    $order = Order::factory()->create();

    $this->post( route( 'artisanpack.ecommerce.admin.orders.boards.store', [ 'order' => $order->id ] ), [ 'board_id' => $board->id ] )->assertForbidden();
    $this->delete( route( 'artisanpack.ecommerce.admin.orders.boards.destroy', [ 'order' => $order->id, 'board' => $board->id ] ) )->assertForbidden();
} );

it( 'masks license keys unless the user may view them, and lists download grants', function (): void {
    $order = Order::factory()->create();
    $item  = OrderItem::factory()->create( [ 'order_id' => $order->id ] );
    DigitalDownload::factory()->create( [ 'order_item_id' => $item->id, 'download_count' => 2, 'downloads_remaining' => null, 'expires_at' => null ] );
    LicenseKey::factory()->create( [ 'order_item_id' => $item->id, 'key' => 'ABCD-EFGH-1234' ] );

    $digital = orderPage( $order )['order']['digital'];

    expect( $digital['downloads'][0] )->toMatchArray( [ 'downloads' => '2 downloads', 'remaining' => 'No download limit', 'expires' => 'Never expires' ] )
        ->and( $digital['licenseKeys'][0]['key'] )->toBe( '••••••••1234' )
        ->and( json_encode( $digital ) )->not->toContain( 'token' );

    grantAbilities( [ 'licenseKey.view' ] );

    expect( orderPage( $order )['order']['digital']['licenseKeys'][0]['key'] )->toBe( 'ABCD-EFGH-1234' );
} );

it( 'sends the built-in panels in each column, in position order', function (): void {
    grantAbilities( [ 'order.update', 'order.refund' ] );

    $panels = orderPage( Order::factory()->create() )['panels'];

    expect( array_column( $panels['main'], 'key' ) )->toBe( [ 'fulfillment', 'refunds', 'edits' ] )
        ->and( array_column( $panels['main'], 'component' ) )->toBe( [ 'fulfillment', 'refunds', 'edits' ] )
        ->and( $panels['side'] )->toBe( [] );
} );

it( 'renders panels other packages register, leaving out a panel that returns null or throws', function (): void {
    $registry = app( OrderPanelRegistry::class );
    $registry->register( 'subscription', 'subscriptionPanel', 'side', 5, static fn ( Order $order ): array => [ 'orderNumber' => $order->order_number ] );
    $registry->register( 'hidden', 'hidden', 'side', 6, static fn (): ?array => null );
    $registry->register( 'broken', 'broken', 'side', 7, static fn (): array => throw new RuntimeException( 'boom' ) );
    $registry->register( 'plain', 'plainPanel', 'side', 8 );
    $registry->unregister( 'edits' );

    $order  = Order::factory()->create( [ 'order_number' => 'SUB1' ] );
    $panels = orderPage( $order )['panels'];

    expect( $panels['side'] )->toBe( [
        [ 'key' => 'subscription', 'component' => 'subscriptionPanel', 'props' => [ 'orderNumber' => 'SUB1' ] ],
        [ 'key' => 'plain', 'component' => 'plainPanel', 'props' => [ 'orderId' => $order->id ] ],
    ] )
        ->and( array_column( $panels['main'], 'key' ) )->not->toContain( 'edits' );
} );

it( 'sends a version that changes with the order, and reloads it on order broadcasts', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.realtime.enabled', true );
    config()->set( 'artisanpack.ecommerce.graphql.subscriptions', true );
    AdminBroadcasts::fakeGraphQl( true );
    grantAbilities( [ 'product.viewAny', 'webhookSubscription.viewAny' ] );

    $order = Order::factory()->create();
    $props = orderPage( $order );

    expect( $props['version'] )->not->toBe( '' )
        ->and( $props['reload'] )->toContain( 'order', 'panels', 'statusPanel', 'timeline', 'notes', 'ecommerceAdmin' )
        ->and( array_column( $props['broadcasts'], 'event' ) )->toBe( [ 'orderStatusChanged', 'paymentSucceeded' ] )
        ->and( $props['broadcasts'][0]['only'] )->toBe( [ 'version' ] );

    $this->travel( 2 )->seconds();
    $order->touch();

    expect( orderPage( $order )['version'] )->not->toBe( $props['version'] );
} );

it( 'includes the order\'s notes and timeline', function (): void {
    $props = orderPage( Order::factory()->create() );

    expect( $props['notes']['subject']['type'] )->toBe( 'order' )
        ->and( $props['timeline'] )->toHaveKey( 'entries' );
} );

it( 'keeps the timeline\'s filter and length from the query string across reloads', function (): void {
    $order = Order::factory()->create();

    $default = orderPage( $order )['timeline'];
    $chosen  = orderPage( $order, [ 'timeline_filter' => 'notes', 'timeline_limit' => 40 ] )['timeline'];
    $junk    = orderPage( $order, [ 'timeline_filter' => 'bogus', 'timeline_limit' => 'x' ] )['timeline'];

    expect( $default['filter'] )->toBe( 'all' )
        ->and( $default['limit'] )->toBe( 20 )
        ->and( $chosen['filter'] )->toBe( 'notes' )
        ->and( $chosen['limit'] )->toBe( 40 )
        ->and( $junk['filter'] )->toBe( 'all' )
        ->and( $junk['limit'] )->toBe( 20 );
} );
