<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Reports\SalesReport;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\DashboardPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    fakeAdminRoutes( [ 'orders.index', 'orders.show', 'reviews.index', 'inventory.index', 'reports.show', 'products.create', 'products.import', 'shipping.index', 'customers.index' ] );

    $this->user = makeUser();
    $this->actingAs( $this->user );

    config()->set( 'app.timezone', 'UTC' );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.timezone', 'UTC' );

    $this->travelTo( Carbon::parse( '2026-03-15 12:00:00', 'UTC' ) );
} );

afterEach( function (): void {
    removeAllFilters( DashboardWidgets::FILTER );
} );

/**
 * A paid USD order placed at `$placedAt`.
 *
 * @param  array<string, mixed>  $attributes  Attribute overrides.
 */
function dashboardOrder( string $placedAt, int $total, array $attributes = [] ): Order
{
    return Order::factory()->create( [
        'placed_at'               => $placedAt,
        'payment_status'          => 'paid',
        'subtotal_amount'         => $total,
        'total_amount'            => $total,
        'subtotal_currency'       => 'USD',
        'discount_currency'       => 'USD',
        'tax_currency'            => 'USD',
        'shipping_currency'       => 'USD',
        'total_currency'          => 'USD',
        'total_refunded_currency' => 'USD',
        ...$attributes,
    ] );
}

/**
 * A tracked stock row for a new product.
 */
function dashboardStock( string $name, int $onHand, ?int $threshold, ?string $sku = null, bool $withoutSku = false ): InventoryItem
{
    $product = Product::factory()->create( [ 'name' => $name, ...( null === $sku ? [] : [ 'sku' => $sku ] ), ...( $withoutSku ? [ 'sku' => null ] : [] ) ] );

    return InventoryItem::query()->updateOrCreate(
        [ 'stockable_type' => $product->getMorphClass(), 'stockable_id' => $product->getKey() ],
        [ 'track_inventory' => true, 'quantity_on_hand' => $onHand, 'quantity_reserved' => 0, 'low_stock_threshold' => $threshold ],
    );
}

/**
 * The dashboard's props.
 *
 * @return array<string, mixed>
 */
function dashboardProps( $test ): array
{
    $props = [];

    $test->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertInertia( function ( Assert $page ) use ( &$props ): void {
            $page->component( 'EcommerceAdmin/Dashboard' );
            $props = $page->toArray()['props'];
        } );

    return $props;
}

/**
 * The dashboard's widgets keyed by key.
 *
 * @return array<string, array<string, mixed>>
 */
function dashboardWidgets( $test ): array
{
    return collect( dashboardProps( $test )['widgets'] )->keyBy( 'key' )->all();
}

it( 'shows every KPI, the sparkline, low stock, and recent orders to a full admin', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny', 'inventory.viewAny', 'review.viewAny' ] );

    dashboardOrder( '2026-03-15 09:00:00', 2_500, [ 'order_number' => '1001', 'system_status' => 'processing', 'fulfillment_status' => 'unfulfilled' ] );
    dashboardOrder( '2026-03-10 09:00:00', 10_000, [ 'order_number' => '1000', 'system_status' => 'complete', 'fulfillment_status' => 'fulfilled' ] );
    dashboardStock( 'Blue Mug', 1, 5 );
    dashboardStock( 'Red Mug', 50, 5 );
    ProductReview::factory()->count( 2 )->create();

    $props   = dashboardProps( $this );
    $widgets = collect( $props['widgets'] )->keyBy( 'key' );
    $kpis    = collect( $widgets['kpis']['props']['items'] )->keyBy( 'key' );

    expect( $props['firstRun'] )->toBeFalse()
        ->and( $widgets->keys()->all() )->toBe( [ 'kpis', 'sales', 'low-stock', 'recent-orders' ] )
        ->and( $widgets->pluck( 'width', 'key' )->all() )->toBe( [ 'kpis' => 'full', 'sales' => 'half', 'low-stock' => 'half', 'recent-orders' => 'full' ] )
        ->and( $kpis->keys()->all() )->toBe( [ 'sales-today', 'sales-30-days', 'awaiting-fulfillment', 'low-stock', 'pending-reviews' ] )
        ->and( $kpis['sales-today']['value'] )->toBe( '$25.00' )
        ->and( $kpis['sales-30-days']['value'] )->toBe( '$125.00' )
        ->and( $kpis['awaiting-fulfillment']['description'] )->toBe( '1 order to ship' )
        ->and( $kpis['awaiting-fulfillment']['accessibleName'] )->toBe( 'Awaiting fulfillment: 1. 1 order to ship' )
        ->and( $kpis['low-stock']['description'] )->toBe( '1 item at or below its threshold' )
        ->and( $kpis['pending-reviews']['description'] )->toBe( '2 reviews awaiting moderation' )
        ->and( $widgets['sales']['props']['summary'] )->toBe( 'Sales over the last 30 days: $125.00 in total. Best day: March 10, 2026, with $100.00.' )
        ->and( array_column( $widgets['low-stock']['props']['rows'], 'label' ) )->toBe( [ 'Blue Mug' ] )
        ->and( array_column( $widgets['recent-orders']['props']['rows'], 'number' ) )->toBe( [ '1001', '1000' ] );
} );

it( 'links each KPI to the matching filtered screen', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny', 'inventory.viewAny', 'review.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    $urls = collect( dashboardWidgets( $this )['kpis']['props']['items'] )->pluck( 'url', 'key' );

    expect( $urls->all() )->toBe( [
        'sales-today'          => route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales', 'preset' => 'today' ] ),
        'sales-30-days'        => route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales' ] ),
        'awaiting-fulfillment' => route( 'artisanpack.ecommerce.admin.orders.index', [ 'filters' => [ 'awaiting' => '1' ] ] ),
        'low-stock'            => route( 'artisanpack.ecommerce.admin.inventory.index', [ 'filters' => [ 'stock' => 'reorder' ] ] ),
        'pending-reviews'      => route( 'artisanpack.ecommerce.admin.reviews.index', [ 'filters' => [ 'status' => 'pending' ] ] ),
    ] );
} );

it( 'emphasizes only the awaiting-fulfillment figure, and only while orders wait', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny', 'inventory.viewAny', 'review.viewAny' ] );
    Product::factory()->create();

    expect( collect( dashboardWidgets( $this )['kpis']['props']['items'] )->where( 'emphasis', true )->all() )->toBe( [] );

    dashboardOrder( '2026-03-15 09:00:00', 2_500, [ 'system_status' => 'processing', 'fulfillment_status' => 'unfulfilled' ] );

    expect( collect( dashboardWidgets( $this )['kpis']['props']['items'] )->where( 'emphasis', true )->pluck( 'key' )->all() )->toBe( [ 'awaiting-fulfillment' ] );
} );

it( 'shows a reviewer only the reviews KPI', function (): void {
    grantAbilities( [ 'review.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 2_500 );
    ProductReview::factory()->create();

    $widgets = dashboardWidgets( $this );

    expect( array_keys( $widgets ) )->toBe( [ 'kpis' ] )
        ->and( array_column( $widgets['kpis']['props']['items'], 'key' ) )->toBe( [ 'pending-reviews' ] )
        ->and( $widgets['kpis']['props']['items'][0]['description'] )->toBe( '1 review awaiting moderation' );
} );

it( 'guides an empty store to add its first product', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny', 'product.create' ] );

    $props = dashboardProps( $this );

    expect( $props['firstRun'] )->toBeTrue()
        ->and( $props['createUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.products.create' ) )
        ->and( $props['importUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.products.import' ) )
        ->and( $props['widgets'] )->toBe( [] )
        ->and( $props['sections'] )->toBe( [] );
} );

it( 'hides the first-run actions from a user who cannot create products', function (): void {
    grantAbilities( [ 'order.viewAny' ] );

    $props = dashboardProps( $this );

    expect( $props['firstRun'] )->toBeTrue()
        ->and( $props['createUrl'] )->toBeNull()
        ->and( $props['importUrl'] )->toBeNull();
} );

it( 'lists each section the role can open when no widget is visible', function (): void {
    grantAbilities( [ 'shippingZone.viewAny', 'customer.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    $props = dashboardProps( $this );

    expect( $props['widgets'] )->toBe( [] )
        ->and( $props['firstRun'] )->toBeFalse()
        ->and( array_column( $props['sections'], 'label', 'key' ) )->toBe( [ 'customers' => 'Customers', 'configuration' => 'Configuration' ] )
        ->and( $props['sections'][1]['items'][0] )->toBe( [
            'key'   => 'shipping',
            'label' => 'Shipping',
            'icon'  => 'truck',
            'url'   => route( 'artisanpack.ecommerce.admin.shipping.index' ),
        ] );
} );

it( 'is denied to a user who can open no admin screen', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertForbidden();
} );

it( 'is denied on a reload once access is revoked mid-session', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertOk();

    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

    $this->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Partial-Component' => 'EcommerceAdmin/Dashboard', 'X-Inertia-Partial-Data' => 'widgets' ] )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertForbidden();
} );

it( 'shows widgets added through the extension filter, gated by their permission', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    addFilter( DashboardWidgets::FILTER, static function ( array $widgets, $user ): array {
        $widgets[] = [ 'key' => 'loyalty', 'label' => 'Loyalty', 'component' => 'loyalty-points', 'props' => static fn ( $viewer ): array => [ 'issued' => 42, 'for' => $viewer?->getKey() ], 'position' => 5, 'width' => 'half' ];
        $widgets[] = [ 'key' => 'hidden', 'label' => 'Hidden', 'component' => 'hidden', 'permission' => 'subscription.viewAny' ];
        $widgets[] = [ 'key' => 'broken' ];
        $widgets[] = [ 'key' => 'legacy', 'view' => 'livewire.view.only' ];

        return array_values( array_filter( $widgets, static fn ( array $widget ): bool => DashboardWidgets::LOW_STOCK !== ( $widget['key'] ?? null ) ) );
    } );

    $widgets = dashboardWidgets( $this );

    expect( array_keys( $widgets ) )->toBe( [ 'loyalty', 'kpis', 'recent-orders' ] )
        ->and( $widgets['loyalty'] )->toBe( [
            'key'       => 'loyalty',
            'label'     => 'Loyalty',
            'component' => 'loyalty-points',
            'width'     => 'half',
            'props'     => [ 'issued' => 42, 'for' => $this->user->getKey() ],
        ] );
} );

it( 'normalizes, replaces, and sorts filtered widgets', function (): void {
    addFilter( DashboardWidgets::FILTER, static function ( array $widgets ): array {
        $widgets[] = [ 'key' => DashboardWidgets::SALES, 'label' => 'Revenue', 'component' => 'custom-sales', 'props' => [ 'x' => 1 ], 'position' => 99, 'width' => 'nonsense' ];

        return $widgets;
    } );

    $widgets = DashboardWidgets::all( null );
    $sales   = collect( $widgets )->firstWhere( 'key', DashboardWidgets::SALES );

    expect( array_column( $widgets, 'key' ) )->toBe( [ 'kpis', 'low-stock', 'recent-orders', 'sales' ] )
        ->and( $sales )->toMatchArray( [ 'label' => 'Revenue', 'component' => 'custom-sales', 'props' => [ 'x' => 1 ], 'permission' => null, 'width' => 'full' ] );
} );

it( 'hands a replaced core widget its own props, not the core data', function (): void {
    grantAbilities( [ 'report.view' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    addFilter( DashboardWidgets::FILTER, static function ( array $widgets ): array {
        foreach ( $widgets as &$widget ) {
            if ( DashboardWidgets::SALES === $widget['key'] ) {
                $widget['component'] = 'custom-sales';
                $widget['props']     = [ 'mine' => true ];
            }
        }

        return $widgets;
    } );

    expect( dashboardWidgets( $this )['sales'] )->toMatchArray( [ 'component' => 'custom-sales', 'props' => [ 'mine' => true ] ] );
} );

it( 'skips filtered widgets with a malformed permission and accepts the ecommerce. prefix', function (): void {
    Illuminate\Support\Facades\Log::spy();

    addFilter( DashboardWidgets::FILTER, static function ( array $widgets ): array {
        $widgets[] = [ 'key' => 'prefixed', 'component' => 'x', 'permission' => 'ecommerce.order.viewAny' ];
        $widgets[] = [ 'key' => 'malformed', 'component' => 'x', 'permission' => 'not an ability' ];
        $widgets[] = [ 'key' => 'array', 'component' => 'x', 'permission' => [ 'order.viewAny' ] ];

        return $widgets;
    } );

    $widgets = collect( DashboardWidgets::all( null ) )->keyBy( 'key' );

    expect( $widgets->keys()->all() )->not->toContain( 'malformed' )->not->toContain( 'array' )
        ->and( $widgets['prefixed']['permission'] )->toBe( 'order.viewAny' );

    Illuminate\Support\Facades\Log::shouldHaveReceived( 'warning' )->twice();
} );

it( 'reports no sales when there were none in the last 30 days', function (): void {
    grantAbilities( [ 'report.view' ] );
    dashboardOrder( '2026-01-01 09:00:00', 10_000 );

    $sales = dashboardWidgets( $this )['sales']['props'];

    expect( $sales['summary'] )->toBe( 'No sales in the last 30 days.' )
        ->and( $sales['chart']['best'] )->toBeNull()
        ->and( $sales['chart']['line'] )->toStartWith( 'M0 112 L' );
} );

it( 'draws the sales chart with the best day marked and the axis dates', function (): void {
    grantAbilities( [ 'report.view' ] );
    dashboardOrder( '2026-03-10 09:00:00', 10_000 );
    dashboardOrder( '2026-03-12 09:00:00', 2_500 );

    $sales = dashboardWidgets( $this )['sales']['props'];

    expect( $sales['chart']['best']['label'] )->toBe( 'Best day · $100.00' )
        ->and( $sales['axis'] )->toBe( [ 'start' => 'Feb 14', 'end' => 'Mar 15' ] )
        ->and( $sales['total'] )->toBe( '$125.00' )
        ->and( $sales['values'] )->toHaveCount( 30 )
        ->and( $sales['url'] )->toBe( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales' ] ) );
} );

it( 'plots the sparkline left to right and labels the best day on the side with room', function (): void {
    $early = DashboardPresenter::sparkline( [ 0, 300, 100, 0 ], 1, 'Best' );
    $late  = DashboardPresenter::sparkline( [ 0, 100, 300, 0 ], 2, 'Best' );
    $flat  = DashboardPresenter::sparkline( [ 0, 0 ], null, null );
    $none  = DashboardPresenter::sparkline( [], null, null );

    expect( $early['line'] )->toBe( 'M0 112 L200 8 L400 77.3 L600 112' )
        ->and( $early['area'] )->toBe( 'M0 112 L200 8 L400 77.3 L600 112 L600 112 L0 112 Z' )
        ->and( $early['best'] )->toMatchArray( [ 'x' => 200.0, 'y' => 8.0, 'anchor' => 'start', 'labelX' => 212.0, 'labelY' => 12.0 ] )
        ->and( $late['best'] )->toMatchArray( [ 'x' => 400.0, 'anchor' => 'end', 'labelX' => 388.0 ] )
        ->and( $flat['line'] )->toBe( 'M0 112 L600 112' )
        ->and( $flat['best'] )->toBeNull()
        ->and( $none['line'] )->toBe( 'M0 112 L600 112' )
        ->and( $none )->toMatchArray( [ 'width' => 600, 'height' => 120, 'baseline' => 112 ] );
} );

it( 'lists the lowest stock with its level, color and out-of-stock flag', function (): void {
    grantAbilities( [ 'inventory.viewAny' ] );
    dashboardStock( 'Merino beanie', 0, 10, 'MER-BNE' );
    dashboardStock( 'Canvas tote', 4, 10, 'TOT-CNV' );
    dashboardStock( 'Wool socks', 9, 10, 'SOK-WL3' );
    dashboardStock( 'Loose thread', 1, 10, null, true );

    $lowStock = dashboardWidgets( $this )['low-stock']['props'];
    $rows     = collect( $lowStock['rows'] )->keyBy( 'label' );

    expect( $rows->keys()->all() )->toBe( [ 'Merino beanie', 'Loose thread', 'Canvas tote', 'Wool socks' ] )
        ->and( $rows['Merino beanie'] )->toMatchArray( [ 'available' => 0, 'threshold' => 10, 'outOfStock' => true, 'level' => 0, 'levelColor' => 'error', 'sku' => 'MER-BNE' ] )
        ->and( $rows['Canvas tote'] )->toMatchArray( [ 'outOfStock' => false, 'level' => 40, 'levelColor' => 'warning' ] )
        ->and( $rows['Wool socks'] )->toMatchArray( [ 'level' => 90, 'levelColor' => 'warning' ] )
        ->and( $rows['Merino beanie']['url'] )->toBe( route( 'artisanpack.ecommerce.admin.inventory.index', [ 'q' => 'MER-BNE' ] ) )
        ->and( $rows['Loose thread'] )->toMatchArray( [ 'sku' => null, 'url' => null ] )
        ->and( $lowStock['viewAllUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.inventory.index', [ 'filters' => [ 'stock' => 'reorder' ] ] ) );
} );

it( 'sends no low-stock rows when stock looks healthy', function (): void {
    grantAbilities( [ 'inventory.viewAny' ] );
    dashboardStock( 'Wool socks', 50, 10, 'SOK-WL3' );

    expect( dashboardWidgets( $this )['low-stock']['props']['rows'] )->toBe( [] );
} );

it( 'builds the recent orders with status badges, money and the customer or email', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    $order = dashboardOrder( '2026-03-15 09:00:00', 4_850, [ 'order_number' => '1048', 'system_status' => 'processing', 'fulfillment_status' => 'unfulfilled', 'email' => 'guest@example.test', 'customer_id' => null ] );
    dashboardOrder( '2026-03-14 09:00:00', 1_000, [ 'order_number' => '1047', 'email' => '', 'customer_id' => null ] );

    $recent = dashboardWidgets( $this )['recent-orders']['props'];
    $row    = $recent['rows'][0];

    expect( $recent['caption'] )->toBe( 'The 2 most recent orders, newest first' )
        ->and( $recent['viewAllUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.orders.index' ) )
        ->and( $row )->toMatchArray( [
            'id'                => $order->id,
            'number'            => '1048',
            'url'               => route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ),
            'placedAt'          => '2026-03-15T09:00:00+00:00',
            'placedAtFormatted' => 'March 15, 2026',
            'customer'          => 'guest@example.test',
        ] )
        ->and( $row['status'] )->toBe( [ 'type' => 'system', 'value' => 'processing', 'label' => 'Processing', 'color' => 'info', 'hex' => null, 'typeLabel' => 'Order status:' ] )
        ->and( $row['fulfillment'] )->toMatchArray( [ 'label' => 'Unfulfilled', 'color' => 'warning' ] )
        ->and( $row['total'] )->toBe( [ 'amount' => 4850, 'currency' => 'USD', 'formatted' => '$48.50', 'tone' => null ] )
        ->and( $recent['rows'][1]['customer'] )->toBeNull();
} );

it( 'runs the 30-day sales report once per page, and caches it between pages', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny', 'inventory.viewAny', 'review.viewAny' ] );
    Order::factory()->count( 3 )->create( [ 'placed_at' => now() ] );

    $runs = 0;
    $real = app( SalesReport::class );
    $spy  = Mockery::mock( $real );
    $spy->shouldReceive( 'run' )->andReturnUsing( static function ( ...$args ) use ( $real, &$runs ): array {
        ++$runs;

        return $real->run( ...$args );
    } );
    app()->instance( SalesReport::class, $spy );

    dashboardProps( $this );
    dashboardProps( $this );

    expect( $runs )->toBe( 1 );
} );

it( 'drops the cached sales report on a reload for an order broadcast', function (): void {
    grantAbilities( [ 'report.view', 'order.viewAny' ] );
    Order::factory()->create( [ 'placed_at' => now() ] );

    $runs = 0;
    $real = app( SalesReport::class );
    $spy  = Mockery::mock( $real );
    $spy->shouldReceive( 'run' )->andReturnUsing( static function ( ...$args ) use ( $real, &$runs ): array {
        ++$runs;

        return $real->run( ...$args );
    } );
    app()->instance( SalesReport::class, $spy );

    dashboardProps( $this );

    $this->withHeaders( [ 'X-Ecommerce-Admin-Broadcast' => 'stockChanged' ] );
    dashboardProps( $this );

    expect( $runs )->toBe( 1 );

    $this->withHeaders( [ 'X-Ecommerce-Admin-Broadcast' => 'orderStatusChanged' ] );
    dashboardProps( $this );

    expect( $runs )->toBe( 2 );
} );

it( 'dates the page header in the store time zone', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    config()->set( 'artisanpack.ecommerce.timezone', 'Pacific/Auckland' );
    $this->travelTo( Carbon::parse( '2026-03-15 13:00:00', 'UTC' ) );

    expect( dashboardProps( $this )['today'] )->toBe( 'Monday, March 16, 2026' );
} );

it( 'reloads only the widgets on a partial reload', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    dashboardOrder( '2026-03-15 09:00:00', 100 );

    $response = $this->withHeaders( [
        'X-Inertia'                   => 'true',
        'X-Inertia-Partial-Component' => 'EcommerceAdmin/Dashboard',
        'X-Inertia-Partial-Data'      => 'widgets',
    ] )->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertOk();

    expect( array_keys( $response->json( 'props' ) ) )->toContain( 'widgets' )->not->toContain( 'today' );
} );
