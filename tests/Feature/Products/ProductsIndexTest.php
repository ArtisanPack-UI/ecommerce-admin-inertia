<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\ProductPriceResolver;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ProductsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.features.scout', false );
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create', 'product.update', 'product.delete' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerce.product.listQuery' );
} );

/**
 * A price row for a product or variant.
 */
function productPriceFor( Model $priceable, int $amount, string $currency = 'USD' ): ProductPrice
{
    return ProductPrice::factory()->forPriceable( $priceable )->create( [ 'currency' => $currency, 'price_amount' => $amount ] );
}

/**
 * A tracked stock row for a product or variant.
 */
function productStockFor( Model $stockable, int $onHand, ?int $threshold = null, int $reserved = 0 ): InventoryItem
{
    return InventoryItem::query()->create( [
        'stockable_type'      => $stockable->getMorphClass(),
        'stockable_id'        => $stockable->getKey(),
        'track_inventory'     => true,
        'quantity_on_hand'    => $onHand,
        'quantity_reserved'   => $reserved,
        'low_stock_threshold' => $threshold,
    ] );
}

/**
 * The products list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function productsPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.products.index', $query ) )->assertOk() );
}

/**
 * The product names on the list.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<int, string>
 */
function productNames( array $query = [] ): array
{
    return array_map( static fn ( array $row ): string => $row['cells']['name']['name'], productsPage( $query )['table']['rows'] );
}

/**
 * Posts a bulk action on the products table.
 *
 * @param  array<string, mixed>  $data  The request.
 *
 * @return Illuminate\Testing\TestResponse
 */
function productsBulk( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.products.bulk' ), $data );
}

/**
 * A CSV download's rows.
 *
 * @return array<int, array<int, string>>
 */
function productsCsvRows( Illuminate\Testing\TestResponse $response ): array
{
    $content = (string) preg_replace( '/^\xEF\xBB\xBF/', '', (string) $response->getContent() );

    return array_map( 'str_getcsv', array_values( array_filter( explode( "\n", trim( $content ) ) ) ) );
}

it( 'renders products with Livewire\'s columns, filters and bulk actions', function (): void {
    $mug      = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1', 'status' => 'active' ] );
    $category = ProductCategory::factory()->create( [ 'name' => 'Kitchen' ] );
    $mug->categories()->attach( $category->id );
    productPriceFor( $mug, 1250 );
    productPriceFor( $mug, 1100, 'EUR' );
    productStockFor( $mug, 7 );

    $this->get( route( 'artisanpack.ecommerce.admin.products.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Products/Index' )
            ->where( 'table.screen', 'products' )
            ->where( 'table.caption', 'Products' )
            ->where( 'table.rows.0.key', (string) $mug->id )
            ->where( 'table.rows.0.label', 'Blue Mug' )
            ->where( 'table.rows.0.url', route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $mug->id ] ) )
            ->where( 'table.rows.0.cells.name.name', 'Blue Mug' )
            ->where( 'table.rows.0.cells.name.sku', 'MUG-1' )
            ->where( 'table.rows.0.cells.type.label', 'Simple product' )
            ->where( 'table.rows.0.cells.status.label', 'Active' )
            ->where( 'table.rows.0.cells.status.color', 'success' )
            ->where( 'table.rows.0.cells.price.min.formatted', '$12.50' )
            ->where( 'table.rows.0.cells.price.range', false )
            ->where( 'table.rows.0.cells.stock.available', 7 )
            ->where( 'table.urls.bulk', route( 'artisanpack.ecommerce.admin.products.bulk' ) )
            ->where( 'urls.create', route( 'artisanpack.ecommerce.admin.products.create' ) )
            ->where( 'urls.import', route( 'artisanpack.ecommerce.admin.products.import' ) )
            ->where( 'urls.exportCatalog', route( 'artisanpack.ecommerce.admin.products.export-catalog' ) )
            ->etc() );

    $props = productsPage();

    expect( array_column( $props['table']['columns'], 'key' ) )->toBe( [ 'image', 'name', 'type', 'status', 'price', 'stock', 'featured' ] )
        ->and( array_column( $props['table']['columns'], 'label' ) )->toContain( 'Price (USD)' )
        ->and( array_column( $props['table']['filters'], 'key' ) )->toBe( [ 'type', 'status', 'category', 'stock', 'tag', 'featured' ] )
        ->and( array_column( $props['table']['bulkActions'], 'key' ) )->toBe( [ 'publish', 'archive', 'feature', 'unfeature', 'add-category', 'remove-category', 'add-tag', 'remove-tag', 'delete', 'export-catalog', 'export' ] )
        ->and( $props['bulkOptions']['categories'] )->toBe( [ [ 'value' => (string) $category->id, 'label' => 'Kitchen' ] ] )
        ->and( $props['bulkOptions']['inlineActions'] )->toBe( [ 'add-category', 'remove-category', 'add-tag', 'remove-tag' ] )
        ->and( json_encode( $props['table']['rows'] ) )->not->toContain( 'Kitchen' );
} );

it( 'shows a price range and summed stock for products with variants', function (): void {
    $tee = Product::factory()->variable()->create( [ 'name' => 'Tee' ] );

    foreach ( [ [ 1500, 3 ], [ 1800, 4 ], [ 2200, 0 ] ] as [ $price, $stock ] ) {
        $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id ] );
        productPriceFor( $variant, $price );
        productStockFor( $variant, $stock );
    }

    $cells = productsPage()['table']['rows'][0]['cells'];

    expect( $cells['name']['variants'] )->toBe( '3 variants' )
        ->and( $cells['name']['sku'] )->toBeNull()
        ->and( $cells['price']['range'] )->toBeTrue()
        ->and( $cells['price']['min']['formatted'] )->toBe( '$15.00' )
        ->and( $cells['price']['max']['formatted'] )->toBe( '$22.00' )
        ->and( $cells['stock']['available'] )->toBe( 7 );
} );

it( 'flags products whose type is missing', function (): void {
    Product::factory()->create( [ 'name' => 'Box', 'type' => 'subscription' ] );

    $props = productsPage();
    $type  = $props['table']['rows'][0]['cells']['type'];

    expect( $type['missing'] )->toBeTrue()
        ->and( $type['type'] )->toBe( 'subscription' )
        ->and( $type['label'] )->toBe( 'Missing type' )
        ->and( $type['warning'] )->not->toBeEmpty()
        ->and( array_column( $props['table']['filters'][0]['options'], 'label' ) )->toContain( 'subscription (missing)' );
} );

it( 'is denied without product.viewAny', function (): void {
    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.products.index' ) )->assertForbidden();
    $this->get( route( 'artisanpack.ecommerce.admin.products.export-catalog' ) )->assertForbidden();
} );

it( 'searches by name, SKU, and variant SKU', function (): void {
    Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1' ] );
    $tee = Product::factory()->create( [ 'name' => 'Tee', 'sku' => null ] );
    ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'sku' => 'TEE-XL' ] );

    expect( productNames( [ 'q' => 'blue' ] ) )->toBe( [ 'Blue Mug' ] )
        ->and( productNames( [ 'q' => 'mug-1' ] ) )->toBe( [ 'Blue Mug' ] )
        ->and( productNames( [ 'q' => 'tee-xl' ] ) )->toBe( [ 'Tee' ] );
} );

it( 'filters by status, type, category, and tag', function (): void {
    $draft    = Product::factory()->draft()->create( [ 'name' => 'Draft Print' ] );
    $archived = Product::factory()->create( [ 'name' => 'Old Print', 'status' => 'archived' ] );
    Product::factory()->digital()->create( [ 'name' => 'Ebook' ] );
    $category = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $tag      = ProductTag::factory()->create( [ 'name' => 'Sale' ] );
    $archived->categories()->attach( $category->id );
    $draft->tags()->attach( $tag->id );

    expect( productNames( [ 'filters' => [ 'status' => 'archived' ] ] ) )->toBe( [ 'Old Print' ] )
        ->and( productNames( [ 'filters' => [ 'type' => 'digital' ] ] ) )->toBe( [ 'Ebook' ] )
        ->and( productNames( [ 'filters' => [ 'category' => (string) $category->id ] ] ) )->toBe( [ 'Old Print' ] )
        ->and( productNames( [ 'filters' => [ 'tag' => (string) $tag->id ] ] ) )->toBe( [ 'Draft Print' ] )
        ->and( productNames( [ 'filters' => [ 'status' => 'archived', 'category' => (string) $category->id ] ] ) )->toBe( [ 'Old Print' ] );
} );

it( 'filters by stock state', function ( string $state, array $expected ): void {
    $plenty   = Product::factory()->create( [ 'name' => 'Plenty' ] );
    $low      = Product::factory()->create( [ 'name' => 'Running Low' ] );
    $out      = Product::factory()->create( [ 'name' => 'Sold Out' ] );
    $reserved = Product::factory()->create( [ 'name' => 'All Reserved' ] );
    Product::factory()->create( [ 'name' => 'Untracked' ] );
    productStockFor( $plenty, 50, 5 );
    productStockFor( $low, 3, 5 );
    productStockFor( $out, 0, 5 );
    productStockFor( $reserved, 2, null, 2 );

    $names = productNames( [ 'filters' => [ 'stock' => $state ] ] );

    sort( $names );
    sort( $expected );

    expect( $names )->toBe( $expected );
} )->with( [
    'in'        => [ 'in', [ 'Plenty', 'Running Low' ] ],
    'low'       => [ 'low', [ 'Running Low' ] ],
    'out'       => [ 'out', [ 'Sold Out', 'All Reserved' ] ],
    'untracked' => [ 'untracked', [ 'Untracked' ] ],
] );

it( 'runs the engine product list-query filter', function (): void {
    Product::factory()->create( [ 'name' => 'Visible' ] );
    Product::factory()->create( [ 'name' => 'Hidden by a satellite' ] );

    addFilter( 'ap.ecommerce.product.listQuery', static fn ( Builder $query, array $filters ): Builder => $query->where( $query->qualifyColumn( 'name' ), '!=', 'Hidden by a satellite' ) );

    expect( productNames() )->toBe( [ 'Visible' ] );
} );

it( 'publishes and archives the selection, skipping read-only products', function (): void {
    $draft   = Product::factory()->draft()->create();
    $missing = Product::factory()->draft()->create( [ 'type' => 'subscription' ] );

    productsBulk( [ 'action' => 'publish', 'selected' => [ $draft->id, $missing->id ] ] )->assertRedirect();

    expect( $draft->refresh()->status )->toBe( 'active' )
        ->and( $missing->refresh()->status )->toBe( 'draft' )
        ->and( queuedToasts() )->toContain( '1 product published. 1 read-only product was skipped.' );

    productsBulk( [ 'action' => 'archive', 'selected' => [ $draft->id ] ] );

    expect( $draft->refresh()->status )->toBe( 'archived' );
} );

it( 'marks the selection featured and takes it out again', function (): void {
    $product = Product::factory()->create( [ 'is_featured' => false ] );

    productsBulk( [ 'action' => 'feature', 'selected' => [ $product->id ] ] );

    expect( $product->refresh()->is_featured )->toBeTrue()
        ->and( queuedToasts() )->toContain( '1 product marked featured.' );

    productsBulk( [ 'action' => 'unfeature', 'selected' => [ $product->id ] ] );

    expect( $product->refresh()->is_featured )->toBeFalse();
} );

it( 'adds and removes a category and a tag on the selection', function (): void {
    $products = Product::factory()->count( 2 )->create();
    $category = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $tag      = ProductTag::factory()->create( [ 'name' => 'Sale' ] );
    $ids      = $products->pluck( 'id' )->all();

    productsBulk( [ 'action' => 'add-category', 'selected' => $ids, 'category_id' => $category->id ] )->assertSessionHasNoErrors();

    expect( queuedToasts() )->toContain( 'Prints' )->toContain( 'to 2 products.' )
        ->and( $category->products()->count() )->toBe( 2 );

    productsBulk( [ 'action' => 'add-tag', 'selected' => $ids, 'tag_id' => $tag->id ] );

    expect( $tag->products()->count() )->toBe( 2 );

    productsBulk( [ 'action' => 'remove-category', 'selected' => [ $ids[0] ], 'category_id' => $category->id ] );
    productsBulk( [ 'action' => 'remove-tag', 'selected' => [ $ids[0] ], 'tag_id' => $tag->id ] );

    expect( $category->products()->count() )->toBe( 1 )->and( $tag->products()->count() )->toBe( 1 );
} );

it( 'requires a category or tag for those bulk actions', function ( string $action, string $field ): void {
    $product = Product::factory()->create();

    productsBulk( [ 'action' => $action, 'selected' => [ $product->id ], $field => '999' ] )->assertSessionHasErrors( $field );
} )->with( [
    'add category' => [ 'add-category', 'category_id' ],
    'add tag'      => [ 'add-tag', 'tag_id' ],
] );

it( 'deletes the selection only with the confirmation token', function (): void {
    $product = Product::factory()->create( [ 'name' => 'Doomed' ] );
    productPriceFor( $product, 100 );

    $delete = collect( productsPage()['table']['bulkActions'] )->firstWhere( 'key', 'delete' );

    expect( $delete['confirm'] )->toContain( 'Delete the selected products?' );

    productsBulk( [ 'action' => 'delete', 'selected' => [ $product->id ] ] );

    expect( Product::query()->count() )->toBe( 1 );

    productsBulk( [ 'action' => 'delete', 'selected' => [ $product->id ], 'token' => $delete['token'] ] );

    expect( Product::query()->count() )->toBe( 0 )->and( ProductPrice::query()->count() )->toBe( 0 );
} );

it( 'hides and refuses the edit actions without product.update and product.delete', function (): void {
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );
    Gate::define( 'ecommerce.product.delete', static fn (): bool => false );
    $product = Product::factory()->draft()->create();

    expect( array_column( productsPage()['table']['bulkActions'], 'key' ) )->toBe( [ 'export-catalog', 'export' ] );

    productsBulk( [ 'action' => 'publish', 'selected' => [ $product->id ] ] )->assertForbidden();
    productsBulk( [ 'action' => 'delete', 'selected' => [ $product->id ], 'token' => ActionGuard::issue( 'table.products', 'bulk.delete' ) ] )->assertForbidden();

    expect( $product->refresh()->status )->toBe( 'draft' );
} );

it( 'exports the selection as CSV with the hidden columns', function (): void {
    $mug      = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1', 'status' => 'active' ] );
    $category = ProductCategory::factory()->create( [ 'name' => 'Kitchen' ] );
    $mug->categories()->attach( $category->id );
    productPriceFor( $mug, 1250 );
    productStockFor( $mug, 4 );

    $rows = productsCsvRows( productsBulk( [ 'action' => 'export', 'selected' => [ $mug->id ] ] )->assertOk() );

    expect( $rows[0] )->toContain( 'Product', 'SKU', 'Type', 'Status', 'Price (USD)', 'Stock', 'Featured', 'Position', 'Categories', 'Updated' )
        ->and( $rows[0] )->not->toContain( 'Image' )
        ->and( $rows[1] )->toContain( 'Blue Mug', 'MUG-1', 'Simple product', 'Active', '12.50', '4', 'Kitchen' );
} );

it( 'exports the catalog with one row per product or variant and a price pair per currency', function (): void {
    config()->set( 'artisanpack.ecommerce.currency.rates.USD', [ 'EUR' => 92_000_000 ] );
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'EUR' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1', 'status' => 'active' ] );
    ProductPrice::factory()->forPriceable( $mug )->create( [ 'currency' => 'USD', 'price_amount' => 1250, 'compare_at_amount' => 1500 ] );
    ProductPrice::factory()->forPriceable( $mug )->create( [ 'currency' => 'EUR', 'price_amount' => 1100 ] );
    productStockFor( $mug, 7 );
    $tee     = Product::factory()->variable()->create( [ 'name' => 'Tee', 'sku' => 'TEE' ] );
    $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'sku' => 'TEE-S', 'name' => 'Small' ] );
    productPriceFor( $variant, 2000 );
    Product::factory()->create( [ 'name' => '=HYPERLINK("x")', 'status' => 'draft' ] );

    $response = $this->get( route( 'artisanpack.ecommerce.admin.products.export-catalog', [ 'filters' => [ 'status' => 'active' ] ] ) )
        ->assertOk()
        ->assertHeader( 'Content-Type', 'text/csv; charset=UTF-8' )
        ->assertHeaderMissing( ResourceTable::TRUNCATED_HEADER );

    $rows    = productsCsvRows( $response );
    $headers = $rows[0];
    $byName  = static fn ( string $column, array $row ): string => $row[ array_search( $column, $headers, true ) ];

    expect( $headers )->toContain( 'price_USD', 'compare_at_price_USD', 'price_EUR', 'compare_at_price_EUR', 'variant_sku' )
        ->and( count( $rows ) )->toBe( 4 );

    $mugRow = collect( $rows )->first( static fn ( array $row ): bool => 'MUG-1' === $byName( 'sku', $row ) );

    expect( $byName( 'price_USD', $mugRow ) )->toBe( '12.50' )
        ->and( $byName( 'compare_at_price_USD', $mugRow ) )->toBe( '15.00' )
        ->and( $byName( 'price_EUR', $mugRow ) )->toBe( '11.00' )
        ->and( $byName( 'quantity_on_hand', $mugRow ) )->toBe( '7' );

    $variantRow = collect( $rows )->first( static fn ( array $row ): bool => 'TEE-S' === $byName( 'variant_sku', $row ) );

    expect( $byName( 'sku', $variantRow ) )->toBe( 'TEE' )
        ->and( $byName( 'variant_name', $variantRow ) )->toBe( 'Small' )
        ->and( $byName( 'price_USD', $variantRow ) )->toBe( '20.00' )
        ->and( collect( $rows )->contains( static fn ( array $row ): bool => str_contains( implode( ',', $row ), 'HYPERLINK' ) ) )->toBeFalse();
} );

it( 'marks a catalog export that was cut short', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 1 );
    Product::factory()->count( 3 )->create();

    $this->get( route( 'artisanpack.ecommerce.admin.products.export-catalog' ) )
        ->assertOk()
        ->assertHeader( ResourceTable::TRUNCATED_HEADER, '1' );
} );

it( 'exports the selected products as catalog CSV, escaping formulas', function (): void {
    $risky = Product::factory()->create( [ 'name' => '=HYPERLINK("x")' ] );
    Product::factory()->create( [ 'name' => 'Not selected' ] );

    $rows = productsCsvRows( productsBulk( [ 'action' => 'export-catalog', 'selected' => [ $risky->id ] ] )->assertOk() );

    expect( $rows )->toHaveCount( 2 )
        ->and( $rows[1][ array_search( 'name', $rows[0], true ) ] )->toBe( "'=HYPERLINK(\"x\")" );
} );

it( 'links to the import screen for users who may create or update products', function (): void {
    expect( productsPage()['urls']['import'] )->not->toBeNull();

    Gate::define( 'ecommerce.product.create', static fn (): bool => false );

    expect( productsPage() )
        ->urls->import->not->toBeNull()
        ->urls->create->toBeNull()
        ->canCreate->toBeFalse();

    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    expect( productsPage() )
        ->urls->import->toBeNull()
        ->canImport->toBeFalse();
} );

it( 'caps a crafted selection instead of loading it whole', function (): void {
    $table = new ArtisanPackUI\EcommerceAdminInertia\Tables\ProductsTable();

    expect( $table->normalizedSelection( range( 1, 70_000 ) ) )->toHaveCount( 100 * 50 );

    config()->set( 'artisanpack.ecommerce-admin-inertia.tables.max_selection', 10 );

    expect( $table->normalizedSelection( range( 1, 500 ) ) )->toHaveCount( 10 );
} );

it( 'shows the price the storefront charges when scheduled prices overlap', function (): void {
    $product = Product::factory()->create();

    productPriceFor( $product, 2_000 );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'USD', 'price_amount' => 1_500, 'starts_at' => now()->subDays( 10 ), 'ends_at' => now()->addDays( 10 ) ] );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'USD', 'price_amount' => 1_200, 'starts_at' => now()->subDays( 2 ), 'ends_at' => now()->addDays( 30 ) ] );
    ProductPrice::factory()->forPriceable( $product )->create( [ 'currency' => 'USD', 'price_amount' => 1_100, 'starts_at' => now()->subDays( 2 ), 'ends_at' => now()->addDays( 5 ) ] );

    $loaded   = ( new ProductsQuery() )->build()->whereKey( $product->id )->sole();
    $resolved = app( ProductPriceResolver::class )->resolve( $product, 'USD' );

    expect( ProductsQuery::priceRange( $loaded )['min'] )->toBe( 1_100 )
        ->and( (int) $resolved->getAmount() )->toBe( 1_100 );
} );

it( 'shows out of stock, keeping an oversold count', function (): void {
    $empty = Product::factory()->create( [ 'name' => 'Empty' ] );
    productStockFor( $empty, 0 );
    $oversold = Product::factory()->create( [ 'name' => 'Oversold' ] );
    productStockFor( $oversold, 2, null, 5 );
    Product::factory()->create( [ 'name' => 'Loose' ] );

    $stock = collect( productsPage()['table']['rows'] )->mapWithKeys( static fn ( array $row ): array => [ $row['label'] => $row['cells']['stock'] ] );

    expect( $stock['Empty'] )->toMatchArray( [ 'tracked' => true, 'available' => 0, 'outOfStock' => true ] )
        ->and( $stock['Oversold'] )->toMatchArray( [ 'tracked' => true, 'available' => -3, 'outOfStock' => true ] )
        ->and( $stock['Loose'] )->toMatchArray( [ 'tracked' => false, 'label' => 'Not tracked' ] );
} );

it( 'names the featured star and the thumbnail placeholder', function (): void {
    Product::factory()->create( [ 'name' => 'Star', 'is_featured' => true ] );
    Product::factory()->create( [ 'name' => 'Plain', 'is_featured' => false ] );

    $cells = collect( productsPage()['table']['rows'] )->mapWithKeys( static fn ( array $row ): array => [ $row['label'] => $row['cells'] ] );

    expect( $cells['Star']['featured'] )->toBe( [ 'featured' => true, 'label' => 'Featured' ] )
        ->and( $cells['Plain']['featured'] )->toBe( [ 'featured' => false, 'label' => 'Not featured' ] )
        ->and( $cells['Star']['image'] )->toBe( [ 'url' => null, 'alt' => 'Star', 'label' => 'Star: no image' ] );
} );

it( 'still sorts by columns that left the grid, from the URL', function ( string $column, string $direction, array $expected ): void {
    $apron = Product::factory()->create( [ 'name' => 'Apron', 'sku' => 'B-2', 'position' => 2 ] );
    Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'A-1', 'position' => 1 ] );
    $apron->forceFill( [ 'updated_at' => now()->subDay() ] )->saveQuietly();

    expect( productNames( [ 'sort' => $column, 'dir' => $direction ] ) )->toBe( $expected );
} )->with( [
    'sku'              => [ 'sku', 'asc', [ 'Mug', 'Apron' ] ],
    'position'         => [ 'position', 'desc', [ 'Apron', 'Mug' ] ],
    'updated, default' => [ '', '', [ 'Mug', 'Apron' ] ],
] );

it( 'resolves the page\'s thumbnails at once instead of a gallery lookup per row', function (): void {
    $products = Product::factory()->count( 10 )->create();

    foreach ( $products as $index => $product ) {
        ProductImage::query()->create( [ 'product_id' => $product->id, 'image_url' => "https://example.com/{$index}.jpg", 'alt_text' => "Photo {$index}", 'position' => 0 ] );
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    $rows = collect( productsPage()['table']['rows'] )->keyBy( 'key' );

    $imageQueries = array_filter( DB::getQueryLog(), static fn ( array $query ): bool => str_contains( $query['query'], 'product_images' ) );

    expect( $rows[ (string) $products[3]->id ]['cells']['image']['url'] )->toBe( 'https://example.com/3.jpg' )
        ->and( $imageQueries )->toHaveCount( 1 );
} );

it( 'translates its strings', function (): void {
    app( 'translator' )->addLines( [ '*.Products' => 'Productos', '*.Publish' => 'Publicar' ], 'es', '*' );
    app()->setLocale( 'es' );

    $props = productsPage();

    expect( $props['table']['caption'] )->toBe( 'Productos' )
        ->and( $props['table']['bulkActions'][0]['label'] )->toBe( 'Publicar' );
} );
