<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Events\DigitalProductUpdated;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    ProductMedia::fake( false );
    config()->set( 'artisanpack.ecommerce.digital.allowed_disks', [ 'local', 's3-private' ] );
    grantAbilities( [ 'digitalFile.viewAny', 'digitalFile.create', 'digitalFile.update', 'digitalFile.delete', 'product.viewAny' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    ProductMedia::fake( null );
    DigitalDisks::fakeMediaDisks( null );
} );

/**
 * The digital files list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function digitalFilesPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.digital-files.index', $query ) )->assertOk() );
}

/**
 * Creates a file through the drawer.
 *
 * @param  array<string, mixed>  $data  The fields.
 *
 * @return Illuminate\Testing\TestResponse
 */
function storeDigitalFile( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.digital-files.store' ), $data + [ 'source' => 'path', 'disk' => 'local' ] );
}

/**
 * A file's drawer form, with changes, saved.
 *
 * @param  DigitalFile           $file     The file.
 * @param  array<string, mixed>  $changes  The changed fields.
 *
 * @return Illuminate\Testing\TestResponse
 */
function updateDigitalFile( DigitalFile $file, array $changes ): Illuminate\Testing\TestResponse
{
    $form = test()->getJson( route( 'artisanpack.ecommerce.admin.digital-files.edit', [ 'file' => $file->id ] ) )->assertOk()->json();

    return test()->put( $form['url'], $changes + $form['values'] );
}

/**
 * The token of a bulk action on the digital files table.
 *
 * @param  string  $key  The action key.
 *
 * @return string|null
 */
function digitalFilesBulkToken( string $key ): ?string
{
    return collect( digitalFilesPage()['table']['bulkActions'] )->firstWhere( 'key', $key )['token'];
}

it( 'lists files with product, label, version, location, and status', function (): void {
    $book = Product::factory()->digital()->create( [ 'name' => 'Cookbook' ] );
    DigitalFile::factory()->create( [ 'product_id' => $book->id, 'label' => 'Cookbook PDF', 'version' => '1.2', 'disk' => 'local', 'path' => 'books/cook.pdf' ] );
    DigitalFile::factory()->streamingOnly()->create( [ 'label' => 'Video course', 'media_id' => 12, 'path' => null, 'disk' => null ] );

    $this->get( route( 'artisanpack.ecommerce.admin.digital-files.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/DigitalFiles/Index' )->where( 'table.caption', 'Digital files' )->etc() );

    $rows = collect( digitalFilesPage()['table']['rows'] )->keyBy( 'label' );

    expect( $rows['Cookbook PDF']['cells'] )->toMatchArray( [ 'label' => 'Cookbook PDF', 'version' => '1.2', 'file' => 'local:books/cook.pdf', 'status' => [ 'status' => 'offered', 'label' => 'Offered' ] ] )
        ->and( $rows['Cookbook PDF']['cells']['product'] )->toMatchArray( [ 'label' => 'Cookbook', 'deleted' => false ] )
        ->and( $rows['Video course']['cells'] )->toMatchArray( [ 'file' => 'Media library file #12', 'status' => [ 'status' => 'streaming', 'label' => 'Streaming only' ] ] );
} );

it( 'links the product to its form, through the variant when the file is on one, for users who may see products', function (): void {
    fakeAdminRoutes( [ 'products.edit' ] );
    $course  = Product::factory()->variable()->create( [ 'name' => 'Course' ] );
    $variant = ProductVariant::factory()->create( [ 'product_id' => $course->id, 'name' => 'Pro' ] );
    DigitalFile::factory()->create( [ 'product_id' => null, 'product_variant_id' => $variant->id, 'label' => 'Workbook' ] );

    $cell = digitalFilesPage()['table']['rows'][0]['cells']['product'];

    expect( $cell['label'] )->toBe( 'Course — Pro' )
        ->and( $cell['url'] )->toContain( (string) $course->id );

    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    expect( digitalFilesPage()['table']['rows'][0]['cells']['product']['url'] )->toBeNull();
} );

it( 'is denied without digitalFile.viewAny', function (): void {
    Gate::define( 'ecommerce.digitalFile.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.digital-files.index' ) )->assertForbidden();
} );

it( 'refuses to create or edit files without digitalFile.viewAny', function (): void {
    $file = DigitalFile::factory()->create( [ 'label' => 'Manual' ] );

    Gate::define( 'ecommerce.digitalFile.viewAny', static fn (): bool => false );

    $this->getJson( route( 'artisanpack.ecommerce.admin.digital-files.edit', [ 'file' => $file->id ] ) )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.digital-files.update', [ 'file' => $file->id ] ), [ 'label' => 'Guide' ] )->assertForbidden();
    storeDigitalFile( [ 'label' => 'Guide', 'path' => 'files/guide.pdf' ] )->assertForbidden();

    expect( $file->refresh()->label )->toBe( 'Manual' )
        ->and( DigitalFile::query()->count() )->toBe( 1 );
} );

it( 'filters by product and searches by label', function (): void {
    $book = Product::factory()->digital()->create( [ 'name' => 'Cookbook' ] );
    DigitalFile::factory()->create( [ 'product_id' => $book->id, 'label' => 'Cookbook PDF' ] );
    DigitalFile::factory()->create( [ 'label' => 'Other file' ] );

    expect( array_column( digitalFilesPage( [ 'filters' => [ 'product' => (string) $book->id ] ] )['table']['rows'], 'label' ) )->toBe( [ 'Cookbook PDF' ] )
        ->and( array_column( digitalFilesPage( [ 'q' => 'other' ] )['table']['rows'], 'label' ) )->toBe( [ 'Other file' ] );
} );

it( 'creates a file on a disk path', function (): void {
    $book = Product::factory()->digital()->create();

    storeDigitalFile( [ 'product_id' => $book->id, 'label' => 'E-book', 'version' => '1.0', 'disk' => 's3-private', 'path' => 'books/ebook.epub' ] )
        ->assertSessionHasNoErrors();

    expect( DigitalFile::query()->firstOrFail() )
        ->product_id->toBe( $book->id )
        ->label->toBe( 'E-book' )
        ->disk->toBe( 's3-private' )
        ->path->toBe( 'books/ebook.epub' )
        ->and( queuedToasts() )->toContain( 'File \"E-book\" saved.' );
} );

it( 'starts a new file on a disk path', function (): void {
    expect( digitalFilesPage()['defaults'] )->toMatchArray( [ 'source' => 'path', 'disk' => 'local', 'product_id' => null ] );
} );

it( 'lists a product\'s variants and attaches a file to one', function (): void {
    DigitalDisks::fakeMediaDisks( [ 9 => 'local' ] );
    $course  = Product::factory()->variable()->create();
    $variant = ProductVariant::factory()->create( [ 'product_id' => $course->id, 'name' => 'Pro', 'sku' => 'PRO-1' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.digital-files.variants', [ 'product' => $course->id ] ) )
        ->assertOk()
        ->assertExactJson( [ 'options' => [ [ 'value' => (string) $variant->id, 'label' => 'Pro (PRO-1)' ] ] ] );

    storeDigitalFile( [ 'product_id' => $course->id, 'product_variant_id' => $variant->id, 'label' => 'Workbook', 'source' => 'media', 'media_id' => 9 ] )
        ->assertSessionHasNoErrors();

    expect( DigitalFile::query()->firstOrFail() )
        ->product_id->toBeNull()
        ->product_variant_id->toBe( $variant->id )
        ->media_id->toBe( 9 )
        ->path->toBeNull();
} );

it( 'validates the drawer', function (): void {
    $other   = Product::factory()->variable()->create();
    $variant = ProductVariant::factory()->create( [ 'product_id' => $other->id ] );
    $book    = Product::factory()->digital()->create();

    storeDigitalFile( [ 'source' => 'path', 'path' => '../etc/passwd', 'disk' => 'public' ] )
        ->assertSessionHasErrors( [ 'product_id', 'label', 'path', 'disk' ] );
    storeDigitalFile( [ 'product_id' => $book->id, 'product_variant_id' => $variant->id, 'label' => 'X', 'path' => 'a.pdf' ] )
        ->assertSessionHasErrors( 'product_variant_id' );

    expect( DigitalFile::query()->count() )->toBe( 0 );
} );

it( 'loads the drawer form and notifies customers through the service on a new version', function (): void {
    Event::fake( [ DigitalProductUpdated::class ] );
    $file = DigitalFile::factory()->create( [ 'version' => '1.0' ] );

    $form = $this->getJson( route( 'artisanpack.ecommerce.admin.digital-files.edit', [ 'file' => $file->id ] ) )->assertOk()->json();

    expect( $form )->toMatchArray( [ 'savedVersion' => '1.0' ] )
        ->and( $form['values'] )->toMatchArray( [ 'version' => '1.0', 'source' => 'path' ] );

    updateDigitalFile( $file, [ 'label' => 'Renamed', 'version' => '2.0' ] )->assertSessionHasNoErrors();

    expect( $file->refresh() )->version->toBe( '2.0' )->label->toBe( 'Renamed' )
        ->and( queuedToasts() )->toContain( 'Customers who bought it are being told about version 2.0.' );
    Event::assertDispatched( DigitalProductUpdated::class );
} );

it( 'does not notify when the version is unchanged', function (): void {
    Event::fake( [ DigitalProductUpdated::class ] );
    $file = DigitalFile::factory()->create( [ 'version' => '1.0' ] );

    updateDigitalFile( $file, [ 'label' => 'Renamed' ] )->assertSessionHasNoErrors();

    Event::assertNotDispatched( DigitalProductUpdated::class );
} );

it( 'does not let a saved version be cleared, which would notify customers', function (): void {
    Event::fake( [ DigitalProductUpdated::class ] );
    $file = DigitalFile::factory()->create( [ 'version' => '1.0' ] );

    updateDigitalFile( $file, [ 'version' => '' ] )->assertSessionHasErrors( 'version' );

    expect( $file->refresh()->version )->toBe( '1.0' );
    Event::assertNotDispatched( DigitalProductUpdated::class );
} );

it( 'refuses to create or edit without the abilities', function (): void {
    Gate::define( 'ecommerce.digitalFile.create', static fn (): bool => false );
    Gate::define( 'ecommerce.digitalFile.update', static fn (): bool => false );
    $file = DigitalFile::factory()->create();
    $page = digitalFilesPage();

    expect( $page['canCreate'] )->toBeFalse()
        ->and( $page['table']['rows'][0]['cells']['actions']['editUrl'] )->toBeNull();

    storeDigitalFile( [ 'label' => 'X' ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.digital-files.edit', [ 'file' => $file->id ] ) )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.digital-files.update', [ 'file' => $file->id ] ), [ 'label' => 'X' ] )->assertForbidden();
} );

it( 'deletes a file after confirmation', function (): void {
    $file = DigitalFile::factory()->create();

    $this->post( route( 'artisanpack.ecommerce.admin.digital-files.bulk' ), [ 'action' => 'delete', 'selected' => [ $file->id ], 'token' => digitalFilesBulkToken( 'delete' ) ] );

    expect( DigitalFile::query()->find( $file->id ) )->toBeNull();
} );

it( 'keeps files customers bought when deleting, and offers to archive them', function (): void {
    $bought = DigitalFile::factory()->create( [ 'label' => 'Bought' ] );
    $unsold = DigitalFile::factory()->create( [ 'label' => 'Unsold' ] );
    DigitalDownload::factory()->create( [ 'digital_file_id' => $bought->id ] );

    $this->post( route( 'artisanpack.ecommerce.admin.digital-files.bulk' ), [ 'action' => 'delete', 'selected' => [ $bought->id, $unsold->id ], 'token' => digitalFilesBulkToken( 'delete' ) ] );

    expect( DigitalFile::query()->pluck( 'id' )->all() )->toBe( [ $bought->id ] )
        ->and( queuedToasts() )->toContain( '1 file has buyers and was kept.' );

    $kept = digitalFilesPage()['keptIds'];

    expect( $kept )->toBe( [ $bought->id ] )
        ->and( digitalFilesPage()['keptIds'] )->toBe( [] );

    $this->post( route( 'artisanpack.ecommerce.admin.digital-files.bulk' ), [ 'action' => 'archive', 'selected' => $kept ] );

    expect( $bought->refresh()->archived_at )->not->toBeNull();
} );

it( 'archives the selected files and edits the archive flag in the drawer', function (): void {
    $file = DigitalFile::factory()->create();

    $this->post( route( 'artisanpack.ecommerce.admin.digital-files.bulk' ), [ 'action' => 'archive', 'selected' => [ $file->id ] ] );

    expect( $file->refresh()->archived_at )->not->toBeNull()
        ->and( queuedToasts() )->toContain( '1 file archived.' );

    updateDigitalFile( $file, [ 'is_archived' => false ] )->assertSessionHasNoErrors();

    expect( $file->refresh()->archived_at )->toBeNull();
} );

it( 'refuses a media-library file on a public disk', function (): void {
    DigitalDisks::fakeMediaDisks( [ 7 => 'public', 8 => 'local' ] );
    $product = Product::factory()->create();
    $store   = static fn ( int $media ) => storeDigitalFile( [ 'product_id' => $product->id, 'label' => 'Guide', 'source' => 'media', 'media_id' => $media ] );

    $store( 7 )->assertSessionHasErrors( [ 'media_id' => 'That media item is on a public disk. Digital products must live on a private disk.' ] );
    $store( 8 )->assertSessionHasNoErrors();
    $store( 99 )->assertSessionHasErrors( 'media_id' );

    expect( DigitalFile::query()->pluck( 'media_id' )->all() )->toBe( [ 8 ] );
} );

it( 'refuses a media-library file the user may not view, keeping the saved one', function (): void {
    DigitalDisks::fakeMediaDisks( [ 5 => 'local', 6 => 'local' ] );
    DigitalDisks::fakeViewableMedia( [] );

    try {
        $file = DigitalFile::factory()->create( [ 'media_id' => 5, 'disk' => null, 'path' => null ] );

        updateDigitalFile( $file, [] )->assertSessionHasNoErrors();
        updateDigitalFile( $file, [ 'media_id' => 6 ] )->assertSessionHasErrors( 'media_id' );

        expect( $file->refresh()->media_id )->toBe( 5 );
    } finally {
        DigitalDisks::fakeViewableMedia( null );
    }
} );
