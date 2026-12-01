<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ActivityLogEntry;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'inventory.viewAny', 'inventory.adjust' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A stock row for a product or variant.
 *
 * @param  Model     $stockable  The product or variant.
 * @param  int       $onHand     On hand.
 * @param  int|null  $threshold  Low-stock threshold.
 * @param  int       $reserved   Reserved.
 * @param  bool      $tracked    Whether stock is tracked.
 *
 * @return InventoryItem
 */
function stockRow( Model $stockable, int $onHand, ?int $threshold = null, int $reserved = 0, bool $tracked = true ): InventoryItem
{
    return InventoryItem::query()->create( [
        'stockable_type'      => $stockable->getMorphClass(),
        'stockable_id'        => $stockable->getKey(),
        'track_inventory'     => $tracked,
        'quantity_on_hand'    => $onHand,
        'quantity_reserved'   => $reserved,
        'low_stock_threshold' => $threshold,
    ] );
}

/**
 * The inventory list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function inventoryPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.inventory.index', $query ) )->assertOk() );
}

/**
 * The listed rows' labels.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<int, string>
 */
function inventoryLabels( array $query = [] ): array
{
    return array_column( inventoryPage( $query )['table']['rows'], 'label' );
}

/**
 * Adjusts a stock row with a fresh token.
 *
 * @param  InventoryItem         $item  The stock row.
 * @param  array<string, mixed>  $data  The fields.
 *
 * @return Illuminate\Testing\TestResponse
 */
function adjustStock( InventoryItem $item, array $data ): Illuminate\Testing\TestResponse
{
    $dialog = test()->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $item->id ] ) )->assertOk()->json();

    return test()->post( $dialog['url'], $data + [ 'token' => $dialog['token'] ] );
}

/**
 * A fake CSV upload.
 *
 * @param  string  $content  The CSV.
 *
 * @return UploadedFile
 */
function stockCsv( string $content ): UploadedFile
{
    return UploadedFile::fake()->createWithContent( 'stock.csv', $content );
}

/**
 * Checks a bulk adjustment.
 *
 * @param  string                $csv   The CSV.
 * @param  array<string, mixed>  $data  Overrides.
 *
 * @return Illuminate\Testing\TestResponse
 */
function checkStockCsv( string $csv, array $data = [] ): Illuminate\Testing\TestResponse
{
    return test()->postJson( route( 'artisanpack.ecommerce.admin.inventory.bulk-adjust.check' ), $data + [ 'file' => stockCsv( $csv ), 'mode' => 'set', 'reason' => 'Stock take' ] );
}

/**
 * Applies a bulk adjustment.
 *
 * @param  string                $csv    The CSV.
 * @param  string|null           $token  The check's token.
 * @param  array<string, mixed>  $data   Overrides.
 *
 * @return Illuminate\Testing\TestResponse
 */
function applyStockCsv( string $csv, ?string $token, array $data = [] ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.inventory.bulk-adjust.apply' ), $data + [ 'file' => stockCsv( $csv ), 'mode' => 'set', 'reason' => 'Stock take', 'token' => $token ] );
}

it( 'renders one row per stock record with on hand, reserved, and available', function (): void {
    $mug     = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1' ] );
    $tee     = Product::factory()->variable()->create( [ 'name' => 'Tee' ] );
    $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => 'Large', 'sku' => 'TEE-L' ] );
    stockRow( $mug, 10, 3, 4 );
    stockRow( $variant, 0 );

    $this->get( route( 'artisanpack.ecommerce.admin.inventory.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Inventory/Index' )->where( 'table.caption', 'Inventory' )->etc() );

    $rows = collect( inventoryPage()['table']['rows'] )->keyBy( 'label' );

    expect( $rows->keys()->all() )->toBe( [ 'Tee — Large', 'Blue Mug' ] )
        ->and( $rows['Blue Mug']['cells'] )->toMatchArray( [ 'sku' => 'MUG-1', 'on_hand' => '10', 'reserved' => '4', 'available' => [ 'available' => 6, 'stock' => null ] ] )
        ->and( $rows['Tee — Large']['cells']['item'] )->toMatchArray( [ 'name' => 'Tee', 'variant' => 'Large', 'readOnly' => null, 'tracked' => true ] )
        ->and( $rows['Tee — Large']['cells']['available'] )->toBe( [ 'available' => 0, 'stock' => 'out' ] )
        ->and( $rows['Blue Mug']['cells']['actions']['label'] )->toBe( 'Adjust stock of Blue Mug' );
} );

it( 'is denied without inventory.viewAny, product abilities included', function (): void {
    Gate::define( 'ecommerce.inventory.viewAny', static fn (): bool => false );
    grantAbilities( [ 'product.viewAny', 'product.update' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.inventory.index' ) )->assertForbidden();
} );

it( 'refuses the stock writes and the adjust dialog without inventory.viewAny', function (): void {
    $item = stockRow( Product::factory()->create( [ 'sku' => 'MUG-1' ] ), 10 );

    Gate::define( 'ecommerce.inventory.viewAny', static fn (): bool => false );

    $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $item->id ] ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.inventory.adjust', [ 'item' => $item->id ] ), [ 'mode' => 'delta', 'quantity' => 1, 'reason' => 'x', 'token' => 'x' ] )->assertForbidden();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.threshold', [ 'item' => $item->id ] ), [ 'threshold' => 3 ] )->assertForbidden();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.backorder', [ 'item' => $item->id ] ), [ 'allow_backorder' => true ] )->assertForbidden();
    checkStockCsv( "sku,quantity\nMUG-1,5\n" )->assertForbidden();
    applyStockCsv( "sku,quantity\nMUG-1,5\n", 'x' )->assertForbidden();

    expect( $item->refresh() )->quantity_on_hand->toBe( 10 )->allow_backorder->toBeFalse();
} );

it( 'filters by low stock, out of stock, at or below threshold, and tracked only', function (): void {
    stockRow( Product::factory()->create( [ 'name' => 'Plenty' ] ), 50, 5 );
    stockRow( Product::factory()->create( [ 'name' => 'Running low' ] ), 3, 5 );
    stockRow( Product::factory()->create( [ 'name' => 'Sold out' ] ), 2, 5, 2 );
    stockRow( Product::factory()->create( [ 'name' => 'Untracked' ] ), 0, null, 0, false );

    expect( inventoryLabels( [ 'filters' => [ 'stock' => 'low' ] ] ) )->toBe( [ 'Running low' ] )
        ->and( inventoryLabels( [ 'filters' => [ 'stock' => 'out' ] ] ) )->toBe( [ 'Sold out' ] )
        ->and( inventoryLabels( [ 'filters' => [ 'stock' => 'reorder' ] ] ) )->toBe( [ 'Sold out', 'Running low' ] )
        ->and( inventoryLabels( [ 'filters' => [ 'tracked' => '1' ] ] ) )->not->toContain( 'Untracked' )
        ->and( inventoryLabels( [ 'filters' => [ 'tracked' => '0' ] ] ) )->toBe( [ 'Untracked' ] );
} );

it( 'searches by product name, variant SKU, and product SKU', function (): void {
    $mug     = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1' ] );
    $tee     = Product::factory()->variable()->create( [ 'name' => 'Tee' ] );
    $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => 'XL', 'sku' => 'TEE-XL' ] );
    stockRow( $mug, 1 );
    stockRow( $variant, 1 );

    expect( inventoryLabels( [ 'q' => 'blue' ] ) )->toBe( [ 'Blue Mug' ] )
        ->and( inventoryLabels( [ 'q' => 'tee-xl' ] ) )->toBe( [ 'Tee — XL' ] )
        ->and( inventoryLabels( [ 'q' => 'mug-1' ] ) )->toBe( [ 'Blue Mug' ] );
} );

it( 'adjusts stock by a delta with a reason, once per token', function (): void {
    $item   = stockRow( Product::factory()->create( [ 'name' => 'Mug' ] ), 10 );
    $dialog = $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $item->id ] ) )->assertOk()->json();

    expect( $dialog )->toMatchArray( [ 'title' => 'Adjust stock of Mug', 'onHand' => 10, 'available' => 10, 'levels' => 'On hand: 10. Reserved: 0. Available: 10.' ] );

    $this->post( $dialog['url'], [ 'mode' => 'delta', 'quantity' => 200, 'reason' => 'Delivery received', 'token' => $dialog['token'] ] )->assertSessionHasNoErrors();

    expect( $item->refresh()->quantity_on_hand )->toBe( 210 )
        ->and( queuedToasts() )->toContain( 'Mug now has 210 on hand.' );

    $this->post( $dialog['url'], [ 'mode' => 'delta', 'quantity' => 5, 'reason' => 'Again', 'token' => $dialog['token'] ] );

    expect( $item->refresh()->quantity_on_hand )->toBe( 210 );
} );

it( 'sets the count after a stock take', function (): void {
    $item = stockRow( Product::factory()->create(), 37, null, 2 );

    adjustStock( $item, [ 'mode' => 'set', 'quantity' => 30, 'reason' => 'Stock take' ] )->assertSessionHasNoErrors();

    expect( $item->refresh() )->quantity_on_hand->toBe( 30 )->quantity_reserved->toBe( 2 )
        ->and( ActivityLogEntry::query()->count() )->toBeGreaterThan( 0 );
} );

it( 'validates the adjustment', function (): void {
    $item = stockRow( Product::factory()->create(), 10 );

    adjustStock( $item, [ 'mode' => 'delta', 'quantity' => 0, 'reason' => '' ] )
        ->assertSessionHasErrors( [ 'quantity' => 'Enter a number of units other than 0.', 'reason' ] );
    adjustStock( $item, [ 'mode' => 'set', 'quantity' => -1, 'reason' => 'Count' ] )->assertSessionHasErrors( 'quantity' );
    adjustStock( $item, [ 'mode' => 'sideways', 'quantity' => 1, 'reason' => 'Count' ] )->assertSessionHasErrors( 'mode' );

    expect( $item->refresh()->quantity_on_hand )->toBe( 10 );
} );

it( 'refuses to adjust without inventory.adjust', function (): void {
    Gate::define( 'ecommerce.inventory.adjust', static fn (): bool => false );
    $item = stockRow( Product::factory()->create(), 10 );
    $page = inventoryPage();

    expect( $page['canAdjust'] )->toBeFalse()
        ->and( $page['table']['rows'][0]['cells']['actions']['adjustUrl'] )->toBeNull()
        ->and( $page['table']['rows'][0]['cells']['backorder']['url'] )->toBeNull();

    $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $item->id ] ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.inventory.adjust', [ 'item' => $item->id ] ), [ 'mode' => 'delta', 'quantity' => 1, 'reason' => 'x', 'token' => 'x' ] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.inventory.bulk-adjust.check' ), [ 'file' => stockCsv( "sku,quantity\nA,1\n" ), 'mode' => 'set', 'reason' => 'x' ] )->assertForbidden();
} );

it( 'keeps stock of products whose type is missing read-only', function (): void {
    $item = stockRow( Product::factory()->create( [ 'name' => 'Coffee club', 'type' => 'subscription' ] ), 10 );
    $row  = inventoryPage()['table']['rows'][0]['cells'];

    expect( $row['item']['readOnly'] )->toMatchArray( [ 'type' => 'subscription', 'title' => 'This product is read-only' ] )
        ->and( $row['actions']['adjustUrl'] )->toBeNull()
        ->and( $row['threshold']['url'] )->toBeNull()
        ->and( $row['backorder'] )->toMatchArray( [ 'url' => null, 'label' => 'backorders of Coffee club' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $item->id ] ) )->assertNotFound();
    $this->post( route( 'artisanpack.ecommerce.admin.inventory.adjust', [ 'item' => $item->id ] ), [ 'mode' => 'delta', 'quantity' => 1, 'reason' => 'x', 'token' => 'x' ] )->assertNotFound();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.threshold', [ 'item' => $item->id ] ), [ 'threshold' => 3 ] );
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.backorder', [ 'item' => $item->id ] ), [ 'allow_backorder' => true ] );

    expect( $item->refresh() )->quantity_on_hand->toBe( 10 )->low_stock_threshold->toBeNull()->allow_backorder->toBeFalse();
} );

it( 'edits the threshold and sets backorders', function (): void {
    $tee     = Product::factory()->variable()->create();
    $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id ] );
    $item    = stockRow( $variant, 10, 2 );
    $cells   = inventoryPage()['table']['rows'][0]['cells'];

    $this->patch( $cells['threshold']['url'], [ 'threshold' => -2 ] )->assertSessionHasErrors( 'threshold' );
    $this->patch( $cells['threshold']['url'], [ 'threshold' => 8 ] )->assertSessionHasNoErrors();
    $this->patch( $cells['backorder']['url'], [ 'allow_backorder' => true ] )->assertSessionHasNoErrors();
    $this->patch( $cells['backorder']['url'], [ 'allow_backorder' => true ] )->assertSessionHasNoErrors();

    expect( $item->refresh() )->low_stock_threshold->toBe( 8 )->allow_backorder->toBeTrue();
} );

it( 'edits the settings of a row in another warehouse through the inventory service', function (): void {
    $mug  = Product::factory()->create();
    $main = stockRow( $mug, 10, 2 );
    $east = InventoryItem::query()->create( [
        'stockable_type'      => $mug->getMorphClass(),
        'stockable_id'        => $mug->id,
        'warehouse_id'        => 7,
        'track_inventory'     => true,
        'quantity_on_hand'    => 4,
        'low_stock_threshold' => 1,
    ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.threshold', [ 'item' => $east->id ] ), [ 'threshold' => 3 ] )->assertSessionHasNoErrors();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.backorder', [ 'item' => $east->id ] ), [ 'allow_backorder' => true ] );

    expect( $east->refresh() )->low_stock_threshold->toBe( 3 )->allow_backorder->toBeTrue()
        ->and( $main->refresh() )->low_stock_threshold->toBe( 2 )->allow_backorder->toBeFalse();
} );

it( 'clears the threshold when left empty', function (): void {
    $item = stockRow( Product::factory()->create(), 10, 4 );

    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.threshold', [ 'item' => $item->id ] ), [ 'threshold' => '' ] )->assertSessionHasNoErrors();

    expect( $item->refresh()->low_stock_threshold )->toBeNull();
} );

it( 'reports a backorder change the engine refuses', function (): void {
    $item = stockRow( Product::factory()->create( [ 'name' => 'Mug' ] ), 3 );

    // The product's type goes missing between render and click.
    $item->stockable->forceFill( [ 'type' => 'subscription' ] )->saveQuietly();

    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.backorder', [ 'item' => $item->id ] ), [ 'allow_backorder' => true ] );

    expect( $item->refresh()->allow_backorder )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'The setting was not changed.' );
} );

it( 'checks a bulk adjustment from CSV, then applies the valid rows', function (): void {
    $mug     = Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG-1' ] );
    $tee     = Product::factory()->variable()->create( [ 'name' => 'Tee' ] );
    $variant = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'sku' => 'TEE-L' ] );
    $mugRow  = stockRow( $mug, 10 );
    $teeRow  = stockRow( $variant, 5 );
    $csv     = "sku,quantity,mode\nMUG-1,25,\nTEE-L,3,delta\nNOPE,1,\nMUG-1,abc,\n";

    $report = checkStockCsv( $csv )->assertOk()->json();

    expect( $report )->toMatchArray( [ 'valid' => 2, 'skipped' => 2, 'summary' => '2 rows will change stock.', 'skips' => '2 rows have errors and will be skipped.', 'apply' => 'Apply 2 changes' ] )
        ->and( array_column( $report['rows'], 'error' ) )->toBe( [ null, null, 'No product or variant has this SKU.', 'The quantity must be a whole number.' ] )
        ->and( $report['rows'][0] )->toMatchArray( [ 'line' => 2, 'onHand' => 10, 'change' => 15, 'result' => 25 ] )
        ->and( $mugRow->refresh()->quantity_on_hand )->toBe( 10 );

    applyStockCsv( $csv, $report['token'] )->assertSessionHasNoErrors();

    expect( $mugRow->refresh()->quantity_on_hand )->toBe( 25 )
        ->and( $teeRow->refresh()->quantity_on_hand )->toBe( 8 )
        ->and( queuedToasts() )->toContain( '2 stock rows updated.' )
        ->and( queuedToasts() )->toContain( '2 rows were skipped.' );

    applyStockCsv( $csv, $report['token'] );

    expect( $mugRow->refresh()->quantity_on_hand )->toBe( 25 );
} );

it( 'applies only the file and choices that were checked', function (): void {
    $item  = stockRow( Product::factory()->create( [ 'sku' => 'MUG-1' ] ), 10 );
    $token = checkStockCsv( "sku,quantity\nMUG-1,25\n" )->json( 'token' );

    applyStockCsv( "sku,quantity\nMUG-1,999\n", $token );
    applyStockCsv( "sku,quantity\nMUG-1,25\n", $token, [ 'reason' => 'Something else' ] );

    expect( $item->refresh()->quantity_on_hand )->toBe( 10 )
        ->and( queuedToasts() )->toContain( 'This action has expired.' );
} );

it( 'validates the bulk-adjust file and reason', function (): void {
    $this->postJson( route( 'artisanpack.ecommerce.admin.inventory.bulk-adjust.check' ), [ 'mode' => 'set' ] )
        ->assertUnprocessable()->assertJsonValidationErrors( [ 'file', 'reason' ] );
    $this->postJson( route( 'artisanpack.ecommerce.admin.inventory.bulk-adjust.check' ), [ 'file' => UploadedFile::fake()->create( 'stock.pdf', 10, 'application/pdf' ), 'mode' => 'set', 'reason' => 'Count' ] )
        ->assertJsonValidationErrors( 'file' );

    checkStockCsv( "name,count\nMug,3\n" )->assertJsonValidationErrors( [ 'file' => 'The file needs "sku" and "quantity" columns.' ] );
    checkStockCsv( "sku,quantity\n" )->assertJsonValidationErrors( [ 'file' => 'The file has no rows.' ] );
} );

it( 'refuses files over the row limit', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.imports.max_rows', 2 );

    checkStockCsv( "sku,quantity\nA,1\nB,1\nC,1\n" )->assertJsonValidationErrors( [ 'file' => 'The file has more than 2 rows.' ] );
} );

it( 'does not create stock rows during the check', function (): void {
    Product::factory()->create( [ 'sku' => 'NEW-STOCK' ] );
    $csv = "sku,quantity\nNEW-STOCK,4\n";

    $report = checkStockCsv( $csv, [ 'reason' => 'Opening count' ] )->json();

    expect( $report['rows'][0]['change'] )->toBe( 4 )
        ->and( InventoryItem::query()->count() )->toBe( 0 );

    applyStockCsv( $csv, $report['token'], [ 'reason' => 'Opening count' ] );

    expect( (int) InventoryItem::query()->value( 'quantity_on_hand' ) )->toBe( 4 );
} );

it( 'carries the projected count across repeated SKUs in the check', function (): void {
    $item = stockRow( Product::factory()->create( [ 'sku' => 'MUG-1' ] ), 10 );
    $csv  = "sku,quantity,mode\nMUG-1,25,set\nMUG-1,3,delta\n";

    $report = checkStockCsv( $csv, [ 'reason' => 'Delivery' ] )->json();

    expect( array_column( $report['rows'], 'result' ) )->toBe( [ 25, 28 ] );

    applyStockCsv( $csv, $report['token'], [ 'reason' => 'Delivery' ] );

    expect( $item->refresh()->quantity_on_hand )->toBe( 28 );
} );

it( 'passes the stock row to the inventory.adjust policy, single and in bulk', function (): void {
    $mugRow = stockRow( Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG-1' ] ), 10 );
    $cupRow = stockRow( Product::factory()->create( [ 'name' => 'Cup', 'sku' => 'CUP-1' ] ), 10 );

    // Only the mug's stock row may be adjusted.
    Gate::define( 'ecommerce.inventory.adjust', static fn ( $user, $item = null ): bool => null === $item || ( $item instanceof InventoryItem && $item->is( $mugRow ) ) );

    $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $cupRow->id ] ) )->assertForbidden();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.backorder', [ 'item' => $cupRow->id ] ), [ 'allow_backorder' => true ] )->assertForbidden();
    $this->patch( route( 'artisanpack.ecommerce.admin.inventory.threshold', [ 'item' => $cupRow->id ] ), [ 'threshold' => 1 ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.inventory.adjustment', [ 'item' => $mugRow->id ] ) )->assertOk();

    $csv    = "sku,quantity\nMUG-1,25\nCUP-1,30\n";
    $report = checkStockCsv( $csv )->json();

    expect( $report['rows'][1]['error'] )->toBe( 'You may not adjust this item\'s stock.' )
        ->and( $report['rows'][1]['onHand'] )->toBeNull()
        ->and( $report['rows'][0]['onHand'] )->toBe( 10 );

    applyStockCsv( $csv, $report['token'] );

    expect( $mugRow->refresh()->quantity_on_hand )->toBe( 25 )
        ->and( $cupRow->refresh()->quantity_on_hand )->toBe( 10 );
} );

it( 'refuses bulk rows for product types without stock, and changes over the single-adjust cap', function (): void {
    Product::factory()->create( [ 'name' => 'E-book', 'sku' => 'BOOK-1', 'type' => 'digital' ] );
    stockRow( Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG-1' ] ), 10 );
    $csv = "sku,quantity\nBOOK-1,5\nMUG-1,2000000\n";

    $report = checkStockCsv( $csv )->json();

    expect( array_column( $report['rows'], 'error' ) )->toBe( [ 'This product type has no stock of its own.', 'The quantity must be from -1000000 to 1000000.' ] )
        ->and( $report['token'] )->toBeNull();

    applyStockCsv( $csv, 'x' );

    expect( InventoryItem::query()->count() )->toBe( 1 );
} );

it( 'checks a bulk upload in a handful of queries, not several per row', function (): void {
    $rows = [];

    foreach ( range( 1, 40 ) as $n ) {
        stockRow( Product::factory()->create( [ 'sku' => "SKU-{$n}" ] ), 1 );
        $rows[] = "SKU-{$n},5";
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    checkStockCsv( "sku,quantity\n" . implode( "\n", $rows ) . "\n" )->assertOk();

    expect( count( DB::getQueryLog() ) )->toBeLessThan( 25 );
} );

it( 'counts the bulk-adjust check toward the admin mutation limit', function (): void {
    stockRow( Product::factory()->create( [ 'sku' => 'MUG-1' ] ), 10 );
    config()->set( 'artisanpack.ecommerce.rate_limits.admin.mutate.per_user', 2 );

    try {
        checkStockCsv( "sku,quantity\nMUG-1,5\n" )->assertOk();
        checkStockCsv( "sku,quantity\nMUG-1,5\n" )->assertOk();
        checkStockCsv( "sku,quantity\nMUG-1,5\n" )->assertStatus( 429 );
    } finally {
        Illuminate\Support\Facades\RateLimiter::clear( 'ecommerce.admin.mutate' );
    }
} );

it( 'exports the filtered stock as CSV', function (): void {
    stockRow( Product::factory()->create( [ 'name' => 'Mug', 'sku' => 'MUG-1' ] ), 7, 2 );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.inventory.export' ) )->assertOk()->getContent();

    expect( $csv )->toContain( 'Product,SKU,"On hand",Reserved,Available,"Low-stock threshold",Backorders' )
        ->toContain( 'Mug,MUG-1,7,0,7,2,0' );
} );
