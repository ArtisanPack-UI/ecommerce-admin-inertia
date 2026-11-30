<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Registries\ReportRegistry;
use ArtisanPackUI\Ecommerce\Reports\Report;
use ArtisanPackUI\Ecommerce\Reports\ReportRange;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ReportsPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    fakeAdminRoutes( [ 'inventory.index' ] );
    grantAbilities( [ 'report.view' ] );
    $this->actingAs( makeUser() );

    config()->set( 'app.timezone', 'UTC' );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.timezone', 'UTC' );
    config()->set( 'artisanpack.ecommerce.currency.provider', 'config' );
    config()->set( 'artisanpack.ecommerce.currency.rates', [ 'GBP' => [ 'USD' => 125_000_000 ] ] );

    $this->travelTo( Carbon::parse( '2026-03-15 12:00:00', 'UTC' ) );
} );

/**
 * A paid order placed on `$day` with every money column in `$currency`.
 *
 * @param  array<string, mixed>  $attributes  Attribute overrides.
 */
function reportsOrder( string $day, int $subtotal, array $attributes = [] ): Order
{
    $currency = (string) ( $attributes['currency'] ?? 'USD' );

    return Order::factory()->create( [
        'placed_at'               => $day . ' 10:00:00',
        'payment_status'          => 'paid',
        'subtotal_amount'         => $subtotal,
        'total_amount'            => $subtotal + (int) ( $attributes['tax_amount'] ?? 0 ),
        'subtotal_currency'       => $currency,
        'discount_currency'       => $currency,
        'tax_currency'            => $currency,
        'shipping_currency'       => $currency,
        'total_currency'          => $currency,
        'total_refunded_currency' => $currency,
        ...$attributes,
    ] );
}

/**
 * A report's page props.
 *
 * @param  array<string, mixed>  $query  The query string.
 *
 * @return array<string, mixed>
 */
function reportProps( string $report, array $query = [] ): array
{
    $response = test()->get( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => $report, ...$query ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Reports/Show' ) );

    return pageProps( $response );
}

it( 'shows sales for the last 30 days with KPIs, a chart, and a table', function (): void {
    reportsOrder( '2026-03-10', 10_000 );
    reportsOrder( '2026-03-12', 5_000 );
    reportsOrder( '2026-01-01', 99_000 );

    $props = reportProps( 'sales' );

    expect( $props['options'] )->toMatchArray( [ 'preset' => 'last-30-days', 'from' => '2026-02-14', 'to' => '2026-03-15', 'interval' => 'day', 'compare' => false ] )
        ->and( $props['query'] )->toBe( [] )
        ->and( $props['label'] )->toBe( 'Sales over time' )
        ->and( $props['ranged'] )->toBeTrue()
        ->and( collect( $props['kpis'] )->firstWhere( 'key', 'net' )['value'] )->toBe( '$150.00' )
        ->and( $props['chart']['kind'] )->toBe( 'plot' )
        ->and( $props['chart']['summary'] )->toBe( 'Net sales by day from 2026-02-14 to 2026-03-15. The table below lists every value.' )
        ->and( $props['chart']['legend'] )->toBe( [] )
        ->and( $props['chart']['plot']['marks'] )->toHaveCount( 30 )
        ->and( $props['table']['caption'] )->toBe( 'Sales over time' )
        ->and( $props['table']['totals'][0] )->toBe( 'Total' )
        ->and( collect( $props['tabs'] )->firstWhere( 'current', true )['key'] )->toBe( 'sales' )
        ->and( collect( $props['tabs'] )->pluck( 'key' ) )->not->toContain( 'summary' )
        ->and( $props['exportUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales', 'preset' => 'custom', 'from' => '2026-02-14', 'to' => '2026-03-15' ] ) )
        ->and( $props['invalid'] )->toBeNull()
        ->and( $props['announcement'] )->toBe( 'Sales over time updated: 2026-02-14 to 2026-03-15.' );
} );

it( 'is denied without report.view', function (): void {
    Gate::define( 'ecommerce.report.view', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales' ] ) )->assertForbidden();
    $this->get( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales' ] ) )->assertForbidden();
} );

it( 'returns 404 for an unknown report', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'nope' ] ) )->assertNotFound();
    $this->get( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'nope' ] ) )->assertNotFound();
} );

it( 'fills the dates from a preset and offers each preset\'s query', function (): void {
    expect( ReportsPresenter::presetRange( 'last-month', CarbonImmutable::parse( '2026-03-15' ) ) )->toBe( [ '2026-02-01', '2026-02-28' ] )
        ->and( ReportsPresenter::presetRange( 'last-quarter', CarbonImmutable::parse( '2026-03-15' ) ) )->toBe( [ '2025-10-01', '2025-12-31' ] )
        ->and( ReportsPresenter::presetRange( 'yesterday', CarbonImmutable::parse( '2026-03-15' ) ) )->toBe( [ '2026-03-14', '2026-03-14' ] );

    expect( reportProps( 'sales', [ 'preset' => 'this-month' ] )['options'] )->toMatchArray( [ 'from' => '2026-03-01', 'to' => '2026-03-15' ] );

    $year = reportProps( 'sales', [ 'preset' => 'last-year' ] );

    expect( $year['options'] )->toMatchArray( [ 'from' => '2025-01-01', 'interval' => 'month' ] )
        ->and( $year['query'] )->toBe( [ 'preset' => 'last-year', 'interval' => 'month' ] )
        ->and( $year['presetQueries']['custom'] )->toBe( [ 'preset' => 'custom', 'from' => '2025-01-01', 'to' => '2025-12-31', 'interval' => 'month' ] );
} );

it( 'ignores dates sent with a preset', function (): void {
    expect( reportProps( 'sales', [ 'preset' => 'this-month', 'from' => '2020-01-01', 'to' => '2020-01-02' ] )['options'] )
        ->toMatchArray( [ 'from' => '2026-03-01', 'to' => '2026-03-15' ] );
} );

it( 'reads the range from a shared URL', function (): void {
    reportsOrder( '2026-02-10', 4_000 );

    $props = reportProps( 'sales', [ 'preset' => 'custom', 'from' => '2026-02-01', 'to' => '2026-02-28', 'interval' => 'week' ] );

    expect( $props['options'] )->toMatchArray( [ 'from' => '2026-02-01', 'interval' => 'week' ] )
        ->and( $props['query'] )->toBe( [ 'preset' => 'custom', 'from' => '2026-02-01', 'to' => '2026-02-28', 'interval' => 'week' ] )
        ->and( $props['table']['rows'][0]['cells'][0] )->toStartWith( 'Week of' )
        ->and( collect( $props['kpis'] )->firstWhere( 'key', 'net' )['value'] )->toBe( '$40.00' );
} );

it( 'rejects an invalid range', function (): void {
    $props = reportProps( 'sales', [ 'preset' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-01' ] );

    expect( $props['invalid'] )->toBe( [ 'title' => 'The end date must be on or after the start date.', 'description' => null, 'fields' => [ 'to' ] ] )
        ->and( $props['table'] )->toBeNull()
        ->and( $props['kpis'] )->toBe( [] )
        ->and( $props['exportUrl'] )->toBeNull()
        ->and( $props['announcement'] )->toBeNull();

    $long = reportProps( 'sales', [ 'preset' => 'custom', 'from' => '2020-01-01', 'to' => '2026-03-01' ] );

    expect( $long['invalid']['fields'] )->toBe( [ 'from' ] )
        ->and( $long['invalid']['title'] )->toBe( 'Report ranges are limited to ' . ReportRange::MAX_DAYS . ' days.' );
} );

it( 'rejects an unknown interval and malformed dates', function (): void {
    expect( reportProps( 'sales', [ 'interval' => 'hour' ] )['invalid']['fields'] )->toBe( [ 'interval' ] )
        ->and( reportProps( 'sales', [ 'preset' => 'custom', 'from' => 'yesterday', 'to' => [ 'x' ] ] )['invalid']['fields'] )->toBe( [ 'from', 'to' ] );
} );

it( 'compares with the previous period in words', function (): void {
    reportsOrder( '2026-03-10', 12_000 );
    reportsOrder( '2026-02-10', 10_000 );

    $props = reportProps( 'sales', [ 'compare' => 1 ] );
    $net   = collect( $props['kpis'] )->firstWhere( 'key', 'net' );

    expect( $net['change'] )->toBe( 'Up 20% from $100.00' )
        ->and( $net['tone'] )->toBe( 'good' )
        ->and( $net['toneLabel'] )->toBe( '(improvement)' )
        ->and( $net['icon'] )->toBe( 'arrow-up-right' )
        ->and( $props['chart']['legend'] )->toBe( [ [ 'label' => 'This period', 'series' => 1 ], [ 'label' => 'Previous period', 'series' => 2 ] ] )
        ->and( collect( $props['chart']['plot']['lines'] )->pluck( 'series' )->all() )->toBe( [ 1, 2 ] )
        ->and( $props['chart']['summary'] )->toBe( 'Net sales by day from 2026-02-14 to 2026-03-15, with the previous period. The table below lists this period\'s values.' )
        ->and( $props['query'] )->toBe( [ 'compare' => 1 ] );
} );

it( 'names a bad change in words, not only colour', function (): void {
    reportsOrder( '2026-02-11', 10_000 );
    reportsOrder( '2026-03-11', 1_000 );

    $net = collect( reportProps( 'sales', [ 'compare' => 1 ] )['kpis'] )->firstWhere( 'key', 'net' );

    expect( $net['tone'] )->toBe( 'bad' )
        ->and( $net['toneLabel'] )->toBe( '(decline)' )
        ->and( $net['icon'] )->toBe( 'arrow-down-right' );
} );

it( 'flags orders converted at today\'s rate', function (): void {
    reportsOrder( '2026-03-10', 2_000, [ 'currency' => 'GBP', 'base_currency' => 'GBP' ] );

    $props = reportProps( 'sales' );

    expect( $props['notices'] )->toHaveCount( 1 )
        ->and( $props['notices'][0] )->toMatchArray( [ 'key' => 'converted-orders', 'color' => 'info', 'count' => 1 ] )
        ->and( $props['notices'][0]['title'] )->toStartWith( '1 order was placed under a different base currency.' )
        ->and( collect( $props['kpis'] )->firstWhere( 'key', 'net' )['value'] )->toBe( '$25.00' );
} );

it( 'lists top products with their variants, sorted and limited', function (): void {
    $mug   = Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG' ] );
    $tee   = Product::factory()->create( [ 'name' => 'Tee', 'sku' => 'TEE' ] );
    $green = ProductVariant::factory()->create( [ 'product_id' => $mug->id, 'name' => 'Green', 'sku' => 'MUG-G' ] );
    $order = reportsOrder( '2026-03-10', 20_000 );

    OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_id' => $mug->id, 'product_variant_id' => $green->id, 'quantity' => 1, 'unit_price_amount' => 15_000 ] );
    OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_id' => $tee->id, 'quantity' => 5, 'unit_price_amount' => 1_000 ] );

    $props = reportProps( 'top-products' );

    expect( collect( $props['table']['rows'] )->pluck( 'cells.1' )->all() )->toBe( [ 'Mug', 'Green', 'Tee' ] )
        ->and( $props['table']['rows'][1]['indent'] )->toBeTrue()
        ->and( $props['table']['rows'][1]['cells'][0] )->toBe( '' )
        ->and( $props['table']['rowHeader'] )->toBe( 1 )
        ->and( $props['controls']['sorts'][0] )->toBe( [ 'value' => '', 'label' => 'Default' ] )
        ->and( $props['chart']['kind'] )->toBe( 'bars' )
        ->and( $props['chart']['bars'][0] )->toBe( [ 'name' => 'Mug', 'value' => '$150.00', 'percent' => 100 ] );

    $sorted = reportProps( 'top-products', [ 'sort' => 'units', 'limit' => 10 ] );

    expect( collect( $sorted['table']['rows'] )->where( 'indent', false )->pluck( 'cells.1' )->all() )->toBe( [ 'Tee', 'Mug' ] )
        ->and( $sorted['options'] )->toMatchArray( [ 'sort' => 'units', 'limit' => 10 ] )
        ->and( $sorted['query'] )->toBe( [ 'sort' => 'units', 'limit' => 10 ] );
} );

it( 'drops an unknown sort or limit and keeps the valid one', function (): void {
    $sort = reportProps( 'top-products', [ 'sort' => 'nope', 'limit' => 7 ] );

    expect( $sort['options'] )->toMatchArray( [ 'sort' => '', 'limit' => 7 ] )
        ->and( $sort['query'] )->toBe( [ 'limit' => 7 ] );

    $limit = reportProps( 'top-products', [ 'sort' => 'units', 'limit' => 500 ] );

    expect( $limit['options'] )->toMatchArray( [ 'sort' => 'units', 'limit' => 0 ] )
        ->and( $limit['query'] )->toBe( [ 'sort' => 'units' ] );

    $both = reportProps( 'top-products', [ 'sort' => 'nope', 'limit' => 500 ] );

    expect( $both['options'] )->toMatchArray( [ 'sort' => '', 'limit' => 0 ] )
        ->and( $both['query'] )->toBe( [] );
} );

it( 'keeps a daily interval chosen on a year preset', function (): void {
    $props = reportProps( 'sales', [ 'preset' => 'last-year', 'interval' => 'day' ] );

    expect( $props['options']['interval'] )->toBe( 'day' )
        ->and( $props['query'] )->toBe( [ 'preset' => 'last-year', 'interval' => 'day' ] )
        ->and( $props['exportUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales', 'preset' => 'custom', 'from' => '2025-01-01', 'to' => '2025-12-31' ] ) )
        ->and( reportProps( 'sales', [ 'preset' => 'last-year' ] )['exportUrl'] )->toContain( 'interval=month' )
        ->and( reportProps( 'sales', [ 'preset' => 'last-year' ] )['options']['interval'] )->toBe( 'month' );
} );

it( 'sends empty queries as JSON objects', function (): void {
    $page = test()->get( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales' ] ) )->viewData( 'page' );

    expect( json_encode( $page['props']['query'] ) )->toBe( '{}' )
        ->and( json_encode( $page['props']['presetQueries']['last-30-days'] ) )->toBe( '{}' );
} );

it( 'exports the dates on screen, not the preset re-run later', function (): void {
    $url = reportProps( 'sales', [ 'preset' => 'today' ] )['exportUrl'];

    $this->travelTo( Carbon::parse( '2026-03-16 12:00:00', 'UTC' ) );

    $this->get( $url )->assertOk()->assertDownload( 'sales-2026-03-15-to-2026-03-15.csv' );
} );

it( 'charts the most valuable inventory items whatever the table sort', function (): void {
    foreach ( [ 'A cheap' => 1, 'B pricey' => 900 ] as $name => $cost ) {
        $product = Product::factory()->create( [ 'name' => $name ] );
        InventoryItem::factory()->create( [ 'stockable_type' => $product->getMorphClass(), 'stockable_id' => $product->id, 'quantity_on_hand' => 1, 'quantity_reserved' => 0 ] );
        ProductPrice::factory()->create( [ 'priceable_type' => $product->getMorphClass(), 'priceable_id' => $product->id, 'currency' => 'USD', 'cost_amount' => $cost ] );
    }

    $props = reportProps( 'inventory', [ 'sort' => 'name' ] );

    expect( $props['table']['rows'][0]['cells'][0] )->toBe( 'A cheap' )
        ->and( $props['chart']['bars'][0]['name'] )->toBe( 'B pricey' );
} );

it( 'shows revenue by category and tax collected', function (): void {
    $category = ProductCategory::factory()->create( [ 'name' => 'Drinkware' ] );
    $mug      = Product::factory()->create( [ 'name' => 'Mug' ] );
    $mug->categories()->attach( $category->id );
    $order = reportsOrder( '2026-03-10', 3_000, [
        'tax_amount'       => 300,
        'shipping_address' => [ 'country_code' => 'US', 'region_code' => 'CA', 'city' => 'LA', 'address1' => '1 Main' ],
        'meta'             => [ 'tax_breakdown' => [ [ 'label' => 'CA state tax', 'rate_ubps' => 72_500_000, 'amount' => 300 ] ] ],
    ] );
    OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_id' => $mug->id, 'quantity' => 1, 'unit_price_amount' => 3_000 ] );

    expect( reportProps( 'revenue-by-category' )['table']['rows'][0]['cells'] )->toBe( [ 'Drinkware', '1', '$30.00', '100%', '1' ] );

    $tax = reportProps( 'tax' )['table']['rows'][0]['cells'];

    expect( $tax )->toBe( [ 'US-CA', 'CA state tax', '7.25%', '1', '$3.00' ] );
} );

it( 'shows inventory levels without date controls, and low stock with a link to adjust', function (): void {
    $mug = Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG' ] );
    InventoryItem::factory()->create( [ 'stockable_type' => $mug->getMorphClass(), 'stockable_id' => $mug->id, 'quantity_on_hand' => 4, 'quantity_reserved' => 1, 'low_stock_threshold' => 5 ] );
    ProductPrice::factory()->create( [ 'priceable_type' => $mug->getMorphClass(), 'priceable_id' => $mug->id, 'currency' => 'USD', 'cost_amount' => 250 ] );

    $inventory = reportProps( 'inventory' );

    expect( $inventory['ranged'] )->toBeFalse()
        ->and( $inventory['chart']['title'] )->toBe( 'Stock value at cost' )
        ->and( $inventory['table']['rows'][0]['cells'] )->toBe( [ 'Mug', 'MUG', '4', '1', '3', '$2.50', '$10.00' ] )
        ->and( $inventory['announcement'] )->toBe( 'Inventory levels updated.' );

    $low = reportProps( 'low-stock' );

    expect( $low['kpis'][0]['label'] )->toBe( 'Items at or below threshold' )
        ->and( $low['table']['actions'] )->toBeTrue()
        ->and( $low['table']['rows'][0]['action'] )->toBe( [
            'label' => 'Adjust stock',
            'aria'  => 'Adjust stock for Mug',
            'url'   => route( 'artisanpack.ecommerce.admin.inventory.index', [ 'q' => 'MUG' ] ),
        ] );
} );

it( 'exports the table as CSV', function (): void {
    reportsOrder( '2026-03-10', 10_000 );
    Refund::factory()->create( [ 'order_id' => Order::query()->first()->id, 'amount' => 2_500, 'currency' => 'USD', 'created_at' => '2026-03-11 10:00:00' ] );

    $response = $this->get( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales', 'preset' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-11' ] ) )
        ->assertOk()
        ->assertDownload( 'sales-2026-03-10-to-2026-03-11.csv' );

    $csv = $response->streamedContent();

    expect( $csv )->toContain( 'Net sales (USD)' )
        ->and( $csv )->toContain( '100.00' )
        ->and( $csv )->toContain( '-25.00' )
        ->and( $csv )->toContain( 'Total,1,100.00,0.00,25.00,75.00' );
} );

it( 'sends an invalid export back to the report', function (): void {
    $query = [ 'preset' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-01' ];

    $this->get( route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales', ...$query ] ) )
        ->assertRedirect( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales', ...$query ] ) );
} );

it( 'keeps an invalid export on its own report when the query names another', function (): void {
    $url = route( 'artisanpack.ecommerce.admin.reports.export', [ 'report' => 'sales' ] ) . '?report=tax&preset=custom&from=2026-03-10&to=2026-03-01';

    $this->get( $url )->assertRedirectContains( '/reports/sales?' );
} );

it( 'renders a satellite report as a generic table', function (): void {
    app( ReportRegistry::class )->register( 'cohorts', new class extends Report {
        public function run( ?ReportRange $range, array $options = [] ): array
        {
            return $this->result( $range, $this->amounts(), [ 'rows' => [ [ 'cohort' => '2026-03', 'customers' => 4 ] ] ] );
        }
    }, [ 'label' => 'Cohorts' ] );

    $props = reportProps( 'cohorts' );

    expect( $props['label'] )->toBe( 'Cohorts' )
        ->and( collect( $props['table']['columns'] )->pluck( 'label' )->all() )->toBe( [ 'Cohort', 'Customers' ] )
        ->and( $props['table']['rows'][0]['cells'] )->toBe( [ '2026-03', '4' ] );
} );

it( 'mutes discounts and refunds with a minus sign', function (): void {
    reportsOrder( '2026-03-10', 10_000, [ 'discount_amount' => 500 ] );

    $table     = reportProps( 'sales', [ 'preset' => 'custom', 'from' => '2026-03-10', 'to' => '2026-03-10' ] )['table'];
    $discounts = collect( $table['columns'] )->search( fn ( array $column ): bool => 'discounts' === $column['key'] );

    expect( $table['columns'][ $discounts ]['deduction'] )->toBeTrue()
        ->and( $table['columns'][ $discounts ]['numeric'] )->toBeTrue()
        ->and( $table['rows'][0]['cells'][ $discounts ] )->toBe( '−$5.00' );
} );

it( 'offers a longer range when there is nothing to report', function (): void {
    $props = reportProps( 'sales' );

    expect( $props['empty'] )->toBe( [
        'title'       => 'Nothing to report for this period.',
        'description' => 'Try a longer date range.',
        'longer'      => [ 'label' => 'Last 90 days', 'url' => route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales', 'preset' => 'last-90-days' ] ) ],
    ] )
        ->and( $props['table'] )->toBeNull()
        ->and( $props['kpis'] )->toBe( [] );

    $longer = reportProps( 'sales', [ 'preset' => 'last-90-days' ] );

    expect( $longer['options'] )->toMatchArray( [ 'from' => '2025-12-16', 'to' => '2026-03-15' ] )
        ->and( $longer['empty']['longer'] )->toBeNull();
} );

it( 'shows a drop to zero when only the compared period had sales', function (): void {
    reportsOrder( '2026-02-01', 10_000 );

    $props = reportProps( 'sales', [ 'compare' => 1 ] );

    expect( $props['empty'] )->toBeNull()
        ->and( $props['kpis'] )->not->toBe( [] );
} );

it( 'keeps headline totals visible when a report has no detail rows', function (): void {
    expect( ReportsPresenter::isEmpty( 'inventory', [ 'totals' => [ 'on_hand' => 12 ] ], [ 'rows' => [] ] ) )->toBeFalse()
        ->and( ReportsPresenter::isEmpty( 'inventory', [ 'totals' => [ 'on_hand' => 0 ] ], [ 'rows' => [] ] ) )->toBeTrue()
        ->and( ReportsPresenter::isEmpty( 'inventory', [ 'totals' => [] ], null ) )->toBeTrue();
} );

it( 'resets a monthly interval to daily when a short preset follows a year preset', function (): void {
    $queries = reportProps( 'sales', [ 'preset' => 'this-year' ] )['presetQueries'];

    expect( $queries['last-7-days'] )->toBe( [ 'preset' => 'last-7-days' ] )
        ->and( $queries['last-month'] )->toBe( [ 'preset' => 'last-month' ] )
        ->and( $queries['last-quarter'] )->toBe( [ 'preset' => 'last-quarter', 'interval' => 'month' ] );

    expect( reportProps( 'sales', [ 'interval' => 'week' ] )['presetQueries']['last-7-days'] )->toBe( [ 'preset' => 'last-7-days', 'interval' => 'week' ] )
        ->and( reportProps( 'sales' )['presetQueries']['this-year'] )->toBe( [ 'preset' => 'this-year', 'interval' => 'month' ] );
} );

it( 'keeps a monthly interval a shared URL asks for', function (): void {
    expect( reportProps( 'sales', [ 'preset' => 'last-7-days', 'interval' => 'month' ] )['options']['interval'] )->toBe( 'month' );
} );

it( 'falls back to net sales for an unknown chart metric', function (): void {
    reportsOrder( '2026-03-10', 10_000 );

    $props = reportProps( 'sales', [ 'metric' => 'nope' ] );

    expect( $props['options']['metric'] )->toBe( 'net' )
        ->and( $props['chart']['title'] )->toBe( 'Net sales' )
        ->and( reportProps( 'sales', [ 'metric' => 'orders' ] )['chart']['title'] )->toBe( 'Orders' )
        ->and( reportProps( 'top-products' )['controls']['metrics'] )->toBe( [] );
} );

it( 'serves the report from the admin navigation', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.reports.show', [ 'report' => 'sales' ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Reports/Show' )->has( 'ecommerceAdmin' ) );
} );
