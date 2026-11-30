<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\ProductImportsController;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products\ProductImportPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Jobs\RunProductImport;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductImports;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    Storage::fake( 'local' );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.features.scout', false );
    grantAbilities( [ 'product.viewAny', 'product.create', 'product.update', 'inventory.adjust' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A fake CSV upload.
 */
function importCsvUpload( string $content, string $name = 'products.csv' ): UploadedFile
{
    return UploadedFile::fake()->createWithContent( $name, $content );
}

/**
 * Uploads a CSV and returns the new import's id.
 */
function uploadProductImport( string $content ): string
{
    $location = (string) test()->post( route( 'artisanpack.ecommerce.admin.products.import.upload' ), [ 'csv' => importCsvUpload( $content ) ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->headers->get( 'Location' );

    parse_str( (string) parse_url( $location, PHP_URL_QUERY ), $query );

    return (string) $query['import'];
}

/**
 * The import screen's props.
 *
 * @return array<string, mixed>
 */
function productImportPage( ?string $id = null, array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.products.import', ( null === $id ? [] : [ 'import' => $id ] ) + $query ) )->assertOk() );
}

/**
 * Checks an import with its guessed mapping, or the one given.
 *
 * @param  array<int, mixed>|null  $mapping
 */
function checkProductImport( string $id, ?array $mapping = null ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.products.import.check', [ 'import' => $id ] ), [ 'mapping' => $mapping ?? productImportPage( $id )['mapping'] ] );
}

/**
 * Applies a checked import with the token its page carries.
 */
function applyProductImport( string $id, ?string $token = null ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.products.import.apply', [ 'import' => $id ] ), [ 'token' => $token ?? productImportPage( $id )['applyToken'] ] );
}

/**
 * Uploads, checks and applies a CSV; returns the import id.
 */
function runProductImport( string $content ): string
{
    $id = uploadProductImport( $content );

    checkProductImport( $id )->assertSessionHasNoErrors();
    applyProductImport( $id );

    return $id;
}

it( 'renders the upload step', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.products.import' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Products/Import' )
            ->where( 'step', 'upload' )
            ->where( 'import', null )
            ->where( 'maxRows', 5000 )
            ->where( 'maxUploadMb', 10 )
            ->where( 'urls.upload', route( 'artisanpack.ecommerce.admin.products.import.upload' ) )
            ->where( 'urls.sample', route( 'artisanpack.ecommerce.admin.products.import.sample' ) )
            ->etc() );
} );

it( 'is denied without product.create or product.update', function (): void {
    Gate::define( 'ecommerce.product.create', static fn (): bool => false );
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.products.import' ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.products.import.upload' ), [ 'csv' => importCsvUpload( "name\nMug\n" ) ] )->assertForbidden();
    $this->get( route( 'artisanpack.ecommerce.admin.products.import.sample' ) )->assertForbidden();
} );

it( 'lets a user who may only update products import updates', function (): void {
    Gate::define( 'ecommerce.product.create', static fn (): bool => false );
    Product::factory()->create( [ 'sku' => 'MUG-1', 'name' => 'Mug' ] );

    $id = runProductImport( "sku,name\nMUG-1,Renamed\nNEW-1,New\n" );

    expect( Product::query()->where( 'sku', 'MUG-1' )->value( 'name' ) )->toBe( 'Renamed' )
        ->and( Product::query()->where( 'sku', 'NEW-1' )->exists() )->toBeFalse()
        ->and( ProductImports::find( $id )['errors'][0]['message'] )->toBe( 'You may not create products.' );
} );

it( 'validates the upload by type, size, and row count', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.imports.max_rows', 2 );

    $upload = fn ( mixed $file ) => $this->post( route( 'artisanpack.ecommerce.admin.products.import.upload' ), null === $file ? [] : [ 'csv' => $file ] );

    $upload( null )->assertSessionHasErrors( 'csv' );
    $upload( UploadedFile::fake()->create( 'products.pdf', 10, 'application/pdf' ) )->assertSessionHasErrors( 'csv' );
    $upload( UploadedFile::fake()->create( 'products.csv', ProductImportPresenter::MAX_UPLOAD_KB + 1, 'text/csv' ) )->assertSessionHasErrors( 'csv' );
    $upload( importCsvUpload( "name\nA\nB\nC\n" ) )->assertSessionHasErrors( [ 'csv' => 'The file has more than 2 rows.' ] );
    $upload( importCsvUpload( "name\n" ) )->assertSessionHasErrors( [ 'csv' => 'The file has no rows.' ] );
    $upload( importCsvUpload( "name,name\nA,B\n" ) )->assertSessionHasErrors( [ 'csv' => 'Two columns in the file have the same header.' ] );

    expect( Storage::disk( 'local' )->directories( ProductImports::DIRECTORY ) )->toBe( [] );
} );

it( 'stores the upload and guesses the column mapping', function (): void {
    $id    = uploadProductImport( "Name,SKU,Price (USD),Notes\nMug,MUG-1,12.50,x\n" );
    $props = productImportPage( $id );

    expect( $props )
        ->step->toBe( 'mapping' )
        ->mapping->toBe( [ 'name', 'sku', 'price_USD', '' ] )
        ->sample->toBe( [ 'Mug', 'MUG-1', '12.50', 'x' ] )
        ->and( $props['import'] )->toMatchArray( [ 'id' => $id, 'fileName' => 'products.csv', 'total' => 1, 'headers' => [ 'Name', 'SKU', 'Price (USD)', 'Notes' ] ] )
        ->and( $props['urls']['check'] )->toBe( route( 'artisanpack.ecommerce.admin.products.import.check', [ 'import' => $id ] ) )
        ->and( Storage::disk( 'local' )->exists( ProductImports::DIRECTORY . '/' . $id . '/source.csv' ) )->toBeTrue();

    // The screen reopens the user's unfinished import.
    expect( productImportPage()['import']['id'] )->toBe( $id );
} );

it( 'validates the mapping', function (): void {
    $id = uploadProductImport( "a,b\n1,2\n" );

    checkProductImport( $id, [ '', '' ] )->assertSessionHasErrors( [ 'mapping' => 'Map at least one of SKU, slug, name, or variant SKU so rows can be matched.' ] );
    checkProductImport( $id, [ 'name', 'name' ] )->assertSessionHasErrors( [ 'mapping' => 'Each column can be mapped from only one header.' ] );
    checkProductImport( $id, [ 'bogus', '' ] )->assertSessionHasErrors( [ 'mapping.0' => 'Choose a column from the list.' ] );
    checkProductImport( $id, [ [ 'sku' ], '' ] )->assertSessionHasErrors( 'mapping.0' );

    expect( ProductImports::find( $id )['status'] )->toBe( 'mapping' );
} );

it( 'dry-runs the file: creates, updates, and errors per row, without writing', function (): void {
    Product::factory()->create( [ 'name' => 'Old mug', 'sku' => 'MUG-1' ] );
    Product::factory()->create( [ 'name' => 'Taken', 'sku' => 'TAKEN' ] );

    $csv = "name,sku,slug,price_USD,status\n"
        . "Blue Mug,MUG-1,,13.00,active\n"
        . "Red Mug,MUG-2,,9.50,\n"
        . "Bad price,MUG-3,,abc,\n"
        . "Dupe,MUG-2,,1.00,\n"
        . ",,,,\n"
        . "No name,,no-name,,bogus\n";

    $id = uploadProductImport( $csv );

    checkProductImport( $id )->assertSessionHasNoErrors()->assertRedirect( route( 'artisanpack.ecommerce.admin.products.import', [ 'import' => $id ] ) );

    $props  = productImportPage( $id );
    $errors = implode( ' ', array_column( $props['reportErrors'], 'error' ) );

    expect( $props['step'] )->toBe( 'checked' )
        ->and( $props['reportCounts'] )->toBe( [ 'create' => 1, 'update' => 1, 'error' => 3 ] )
        ->and( $props['applyToken'] )->toBeString()
        ->and( $errors )->toContain( 'must be an amount' )->toContain( 'used by an earlier row' )->toContain( 'Status must be draft, active, or archived.' )
        ->and( array_column( $props['reportPreview'], 'line' ) )->toBe( [ 2, 3 ] )
        ->and( Product::query()->count() )->toBe( 2 );
} );

it( 'goes back from the dry run to the column matching', function (): void {
    $id = uploadProductImport( "name\nMug\n" );

    checkProductImport( $id );

    $this->post( route( 'artisanpack.ecommerce.admin.products.import.edit-mapping', [ 'import' => $id ] ) )->assertRedirect();

    expect( productImportPage( $id ) )
        ->step->toBe( 'mapping' )
        ->applyToken->toBeNull()
        ->reportCounts->toBe( [] );
} );

it( 'imports products, variants, prices, categories, tags, and stock', function (): void {
    ProductCategory::factory()->create( [ 'slug' => 'kitchen' ] );

    $csv = "type,name,slug,sku,status,categories,tags,quantity_on_hand,variant_sku,variant_name,price_USD,compare_at_price_USD\n"
        . "simple,Blue Mug,blue-mug,MUG-1,active,kitchen,gift|sale,12,,,12.50,15.00\n"
        . "variable,Tee,tee,TEE,active,,,,,,,\n"
        . "variable,Tee,tee,TEE,,,,5,TEE-S,Small,20.00,\n";

    $id = uploadProductImport( $csv );

    checkProductImport( $id );

    expect( productImportPage( $id )['reportCounts'] )->toBe( [ 'create' => 3, 'update' => 0, 'error' => 0 ] );

    applyProductImport( $id )->assertRedirect( route( 'artisanpack.ecommerce.admin.products.import', [ 'import' => $id ] ) );

    $mug = Product::query()->where( 'sku', 'MUG-1' )->firstOrFail();
    $tee = Product::query()->where( 'sku', 'TEE' )->firstOrFail();

    expect( $mug->status )->toBe( 'active' )
        ->and( $mug->categories()->pluck( 'slug' )->all() )->toBe( [ 'kitchen' ] )
        ->and( $mug->tags()->pluck( 'name' )->sort()->values()->all() )->toBe( [ 'gift', 'sale' ] )
        ->and( ProductPrice::query()->where( 'priceable_id', $mug->id )->where( 'priceable_type', $mug->getMorphClass() )->first() )
        ->price_amount->toBe( 1250 )->compare_at_amount->toBe( 1500 );

    $variant = ProductVariant::query()->where( 'sku', 'TEE-S' )->firstOrFail();

    expect( $variant->product_id )->toBe( $tee->id )
        ->and( (int) InventoryItem::query()->where( 'stockable_id', $variant->id )->where( 'stockable_type', $variant->getMorphClass() )->value( 'quantity_on_hand' ) )->toBe( 5 );

    $props = productImportPage( $id );

    expect( $props['step'] )->toBe( 'completed' )
        ->and( $props['progress'] )->toBe( 100 )
        ->and( $props['announcement'] )->toBe( 'The import is complete.' )
        ->and( $props['import']['counts'] )->toBe( [ 'created' => 3, 'updated' => 0, 'failed' => 0 ] )
        ->and( Storage::disk( 'local' )->exists( ProductImports::DIRECTORY . '/' . $id . '/source.csv' ) )->toBeFalse();

    // A completed import isn't reopened by a plain visit.
    expect( productImportPage()['step'] )->toBe( 'upload' );
} );

it( 'updates prices of exported products on re-import, leaving blank cells alone', function (): void {
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-1', 'status' => 'active' ] );
    ProductPrice::factory()->forPriceable( $mug )->create( [ 'currency' => 'USD', 'price_amount' => 1250 ] );

    runProductImport( "sku,name,status,price_USD\nMUG-1,,,14.00\n" );

    expect( $mug->refresh() )->name->toBe( 'Blue Mug' )->status->toBe( 'active' )
        ->and( ProductPrice::query()->where( 'priceable_id', $mug->id )->count() )->toBe( 1 )
        ->and( ProductPrice::query()->where( 'priceable_id', $mug->id )->value( 'price_amount' ) )->toBe( 1400 );
} );

it( 'records failed rows and offers the error report', function (): void {
    $id = runProductImport( "name,sku\nGood,G-1\n,G-2\n" );

    $props = productImportPage( $id );

    expect( $props['import']['counts'] )->toBe( [ 'created' => 1, 'updated' => 0, 'failed' => 1 ] )
        ->and( $props['import']['errors'] )->toBe( 1 );

    $response = $this->get( $props['urls']['errors'] )
        ->assertOk()
        ->assertHeader( 'Content-Type', 'text/csv; charset=UTF-8' )
        ->assertHeader( 'Content-Disposition', 'attachment; filename="product-import-errors-' . substr( $id, 0, 8 ) . '.csv"' );

    expect( (string) $response->getContent() )->toContain( 'Line' )->toContain( '3' );
} );

it( 'applies once per token', function (): void {
    Queue::fake();

    $id = uploadProductImport( "name\nMug\n" );

    checkProductImport( $id );

    $token = productImportPage( $id )['applyToken'];

    applyProductImport( $id, $token );

    expect( productImportPage( $id )['step'] )->toBe( 'queued' );

    Queue::assertPushed( RunProductImport::class, 1 );

    $state           = ProductImports::find( $id );
    $state['status'] = 'checked';
    ProductImports::save( $state );

    applyProductImport( $id, $token );

    Queue::assertPushed( RunProductImport::class, 1 );

    expect( queuedToasts() )->toContain( 'That action was already submitted.' );

    applyProductImport( $id, 'forged' );

    Queue::assertPushed( RunProductImport::class, 1 );
} );

it( 'reports progress as JSON while the import runs', function (): void {
    Queue::fake();

    $id = runProductImport( "name\nMug\nCup\n" );

    $state              = ProductImports::find( $id );
    $state['status']    = 'running';
    $state['processed'] = 1;
    ProductImports::save( $state );

    $this->getJson( route( 'artisanpack.ecommerce.admin.products.import.progress', [ 'import' => $id ] ) )
        ->assertOk()
        ->assertExactJson( [
            'status'       => 'running',
            'processed'    => 1,
            'total'        => 2,
            'progress'     => 50,
            'announcement' => 'Importing: 50 percent done.',
            'active'       => true,
        ] );
} );

it( 'announces progress only at quarter marks, not on every poll', function (): void {
    Queue::fake();

    $id = runProductImport( "name\n" . implode( "\n", array_map( static fn ( int $n ): string => "Mug {$n}", range( 1, 100 ) ) ) . "\n" );

    $state           = ProductImports::find( $id );
    $state['status'] = 'running';

    $announcements = [];

    foreach ( [ 10, 20, 30, 60 ] as $processed ) {
        $state['processed'] = $processed;
        ProductImports::save( $state );

        $announcements[] = $this->getJson( route( 'artisanpack.ecommerce.admin.products.import.progress', [ 'import' => $id ] ) )->json( 'announcement' );
    }

    expect( $announcements )->toBe( [
        'Importing: 0 percent done.',
        'Importing: 0 percent done.',
        'Importing: 25 percent done.',
        'Importing: 50 percent done.',
    ] );
} );

it( 'resumes a stopped import from the next row', function (): void {
    $id = uploadProductImport( "name,sku\nFirst,A-1\nSecond,A-2\n" );

    checkProductImport( $id );

    $state              = ProductImports::find( $id );
    $state['status']    = 'failed';
    $state['processed'] = 1;
    $state['message']   = 'Stopped';
    ProductImports::save( $state );

    $props = productImportPage();

    expect( $props['import']['id'] )->toBe( $id )
        ->and( $props['import']['canResume'] )->toBeTrue()
        ->and( $props['import']['message'] )->toBe( 'Stopped' );

    $this->post( $props['urls']['resume'], [ 'token' => $props['resumeToken'] ] )->assertRedirect();

    expect( productImportPage( $id )['step'] )->toBe( 'completed' )
        ->and( Product::query()->pluck( 'sku' )->all() )->toBe( [ 'A-2' ] );
} );

it( 'resumes once per token, and not without one', function (): void {
    Queue::fake();

    $id = runProductImport( "name\nMug\nCup\n" );

    $state              = ProductImports::find( $id );
    $state['status']    = 'failed';
    $state['processed'] = 1;
    ProductImports::save( $state );

    $url   = route( 'artisanpack.ecommerce.admin.products.import.resume', [ 'import' => $id ] );
    $token = productImportPage( $id )['resumeToken'];

    expect( $token )->toBeString();

    $this->post( $url, [ 'token' => 'forged' ] );

    expect( ProductImports::find( $id )['status'] )->toBe( 'failed' );

    $this->post( $url, [ 'token' => $token ] );
    $this->post( $url, [ 'token' => $token ] );

    expect( ProductImports::find( $id )['status'] )->toBe( 'queued' );
    Queue::assertPushed( RunProductImport::class, 2 );
} );

it( 'keeps a newer status when a dry run finishes after the import moved on', function (): void {
    $id = uploadProductImport( "name,sku\nFirst,A-1\n" );

    checkProductImport( $id );

    $applied           = ProductImports::find( $id );
    $applied['status'] = 'queued';
    ProductImports::save( $applied );

    // A dry run started before Apply was clicked finishes now.
    $checked = ( new ReflectionMethod( ProductImportsController::class, 'saveChecked' ) )
        ->invoke( null, [ ...$applied, 'status' => 'checked' ] );

    expect( $checked['status'] )->toBe( 'queued' )
        ->and( ProductImports::find( $id )['status'] )->toBe( 'queued' );
} );

it( 'stops when the importing user loses access', function (): void {
    Queue::fake();

    $id = runProductImport( "name\nMug\n" );

    Gate::define( 'ecommerce.product.create', static fn (): bool => false );
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    ( new RunProductImport( $id ) )->handle();

    expect( ProductImports::find( $id )['status'] )->toBe( 'failed' )
        ->and( Product::query()->count() )->toBe( 0 );
} );

it( 'refuses rows the user may not write', function (): void {
    Product::factory()->create( [ 'sku' => 'MUG-1' ] );
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    $id = runProductImport( "sku,name\nMUG-1,Renamed\nNEW-1,New\n" );

    expect( Product::query()->where( 'sku', 'MUG-1' )->value( 'name' ) )->not->toBe( 'Renamed' )
        ->and( Product::query()->where( 'sku', 'NEW-1' )->exists() )->toBeTrue()
        ->and( ProductImports::find( $id )['errors'][0]['message'] )->toBe( 'You may not edit this product.' );
} );

it( 'discards an import and its file, opening the upload step', function (): void {
    $id = uploadProductImport( "name\nMug\n" );

    $this->delete( route( 'artisanpack.ecommerce.admin.products.import.discard', [ 'import' => $id ] ) )
        ->assertRedirect( route( 'artisanpack.ecommerce.admin.products.import', [ 'fresh' => 1 ] ) );

    expect( Storage::disk( 'local' )->exists( ProductImports::DIRECTORY . '/' . $id ) )->toBeFalse()
        ->and( productImportPage( null, [ 'fresh' => 1 ] )['step'] )->toBe( 'upload' );
} );

it( 'does not show or touch another user\'s import', function (): void {
    $id = uploadProductImport( "name\nMug\n" );

    $this->actingAs( makeUser() );

    expect( productImportPage()['import'] )->toBeNull()
        ->and( productImportPage( $id )['import'] )->toBeNull();

    checkProductImport( $id, [ 'name' ] )->assertNotFound();
    $this->getJson( route( 'artisanpack.ecommerce.admin.products.import.progress', [ 'import' => $id ] ) )->assertNotFound();
    $this->get( route( 'artisanpack.ecommerce.admin.products.import.errors', [ 'import' => $id ] ) )->assertNotFound();
    $this->delete( route( 'artisanpack.ecommerce.admin.products.import.discard', [ 'import' => $id ] ) );

    expect( ProductImports::find( $id ) )->not->toBeNull();
} );

it( 'downloads the sample file', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.products.import.sample' ) )
        ->assertOk()
        ->assertHeader( 'Content-Disposition', 'attachment; filename="products-import-sample.csv"' );
} );

it( 'imports the shipped sample file cleanly', function (): void {
    foreach ( [ 'kitchen', 'apparel', 'books' ] as $slug ) {
        ProductCategory::factory()->create( [ 'slug' => $slug ] );
    }

    $id = uploadProductImport( (string) file_get_contents( __DIR__ . '/../../../resources/samples/products-import-sample.csv' ) );

    checkProductImport( $id );

    expect( productImportPage( $id )['reportCounts'] )->toMatchArray( [ 'create' => 5, 'error' => 0 ] );
} );

it( 'ignores a header that would overwrite the row line number', function (): void {
    $id = uploadProductImport( "name,__line\nMug,99\n" );

    expect( productImportPage( $id )['mapping'] )->toBe( [ 'name' ] )
        ->and( ProductImports::find( $id )['headers'] )->toBe( [ 'name' ] );
} );

it( 'strips the export\'s formula guard on re-import', function (): void {
    runProductImport( "sku,name,short_description\nPLUS-1,'+Plus,'- Feature list\n" );

    expect( Product::query()->where( 'sku', 'PLUS-1' )->firstOrFail() )
        ->name->toBe( '+Plus' )
        ->short_description->toContain( '- Feature list' )
        ->short_description->not->toContain( "'" );
} );

it( 'cuts the first row to 80 characters, counting multibyte text by character', function ( string $character ): void {
    $sample = productImportPage( uploadProductImport( "name\n" . str_repeat( $character, 100 ) . "\n" ) )['sample'][0];

    expect( mb_strlen( $sample ) )->toBe( 80 )
        ->and( $sample )->toBe( str_repeat( $character, 79 ) . '…' );
} )->with( [
    'latin'    => 'a',
    'accented' => 'é',
    'cjk'      => '漢',
] );

it( 'keeps the import when the first row has a non-UTF-8 byte in an ignored column', function (): void {
    $sample = productImportPage( uploadProductImport( "sku,notes\nA-1,caf\xE9\n" ) )['sample'];

    expect( $sample[0] )->toBe( 'A-1' )
        ->and( mb_check_encoding( $sample[1], 'UTF-8' ) )->toBeTrue()
        ->and( $sample[1] )->toStartWith( 'caf' );
} );

it( 'lets a running import whose worker died be resumed', function (): void {
    Queue::fake();

    $id = runProductImport( "name\nMug\nCup\n" );

    $state              = ProductImports::find( $id );
    $state['status']    = 'running';
    $state['processed'] = 1;
    ProductImports::save( $state );

    $this->travel( RunProductImport::TIMEOUT + ProductImports::ABANDONED_GRACE_SECONDS + 5 )->seconds();

    expect( productImportPage( $id )['step'] )->toBe( 'failed' );

    $this->post( route( 'artisanpack.ecommerce.admin.products.import.resume', [ 'import' => $id ] ), [ 'token' => productImportPage( $id )['resumeToken'] ] );

    expect( ProductImports::find( $id )['status'] )->toBe( 'queued' );
    Queue::assertPushed( RunProductImport::class, 2 );
} );

it( 'does not discard a running import that is still saving progress', function (): void {
    Queue::fake();

    $id = runProductImport( "name\nMug\nCup\n" );

    $state           = ProductImports::find( $id );
    $state['status'] = 'running';
    ProductImports::save( $state );

    $this->travel( RunProductImport::TIMEOUT )->seconds();

    $this->delete( route( 'artisanpack.ecommerce.admin.products.import.discard', [ 'import' => $id ] ) );

    expect( ProductImports::find( $id )['status'] )->toBe( 'running' );
} );

it( 'restores the checked step with a message when the queue refuses the job', function (): void {
    $id = uploadProductImport( "name\nMug\n" );

    checkProductImport( $id );

    $token = productImportPage( $id )['applyToken'];

    $this->mock( Illuminate\Contracts\Bus\Dispatcher::class, static function ( Mockery\MockInterface $mock ): void {
        $mock->shouldReceive( 'dispatch' )->andThrow( new RuntimeException( 'Queue down' ) );
    } );

    applyProductImport( $id, $token );

    $props = productImportPage( $id );

    expect( $props['step'] )->toBe( 'checked' )
        ->and( $props['import']['message'] )->toBe( 'The import could not be queued. Try again in a moment.' )
        ->and( $props['reportCounts'] )->not->toBe( [] );
} );

it( 'warns before importing that stock columns will be skipped without inventory.adjust', function (): void {
    Gate::define( 'ecommerce.inventory.adjust', static fn (): bool => false );

    $id = uploadProductImport( "name,quantity_on_hand\nMug,5\n" );

    expect( productImportPage( $id )['stockWarning'] )->toBeFalse();

    checkProductImport( $id );

    expect( productImportPage( $id )['stockWarning'] )->toBeTrue();
} );

it( 'answers 404 for an import id that doesn\'t exist', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.products.import.check', [ 'import' => (string) Illuminate\Support\Str::uuid() ] ), [ 'mapping' => [ 'name' ] ] )->assertNotFound();
} );
