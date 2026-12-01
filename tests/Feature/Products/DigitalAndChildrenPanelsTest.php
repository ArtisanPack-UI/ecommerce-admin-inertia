<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Events\DigitalProductUpdated;
use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\DigitalPanel;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\User;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    config()->set( 'auth.providers.users.model', User::class );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.features.scout', false );
    config()->set( 'artisanpack.ecommerce.digital.allowed_disks', [ 'local' ] );
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create', 'product.update', 'digitalFile.create', 'digitalFile.update', 'digitalFile.delete' ] );
    ProductMedia::fake( false );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    ProductMedia::fake( null );
    DigitalDisks::fakeMediaDisks( null );
    DigitalDisks::fakeViewableMedia( null );
} );

/**
 * A digital file row in panel state.
 *
 * @return array<string, mixed>
 */
function digitalFileRow( array $overrides = [] ): array
{
    return $overrides + [
        'id'                => null,
        'label'             => 'Field guide (PDF)',
        'version'           => '1.0',
        'is_streaming_only' => false,
        'is_archived'       => false,
        'source'            => 'path',
        'disk'              => 'local',
        'path'              => 'downloads/guide.pdf',
        'media_id'          => null,
    ];
}

/**
 * The digital panel's state with some files.
 *
 * @param  array<int, array<string, mixed>>  $files
 *
 * @return array<string, mixed>
 */
function digitalPanelState( array $files = [], array $overrides = [] ): array
{
    return $overrides + [
        'files'                   => $files,
        'download_limit'          => '',
        'download_expiry_days'    => '',
        'licensing_enabled'       => false,
        'activations_limit'       => '',
        'license_expires_in_days' => '',
    ];
}

/**
 * Saves a new digital product with a panel state.
 */
function saveDigitalProduct( array $state ): Illuminate\Testing\TestResponse
{
    return saveProductForm( null, [ 'name' => 'Field Guide', 'type' => 'digital', 'panelState' => $state ] );
}

it( 'sends the digital panel with its defaults and disks', function (): void {
    $panel = productFormPage()['panels']['digital'];

    expect( $panel['component'] )->toBe( 'digital' )
        ->and( $panel['label'] )->toBe( 'Downloads' )
        ->and( $panel['state']['files'] )->toBe( [] )
        ->and( $panel['props'] )->toMatchArray( [
            'mediaLibrary'  => false,
            'diskOptions'   => [ [ 'value' => 'local', 'label' => 'local' ] ],
            'defaultDisk'   => DigitalDisks::default(),
            'defaultLimit'  => (int) config( 'artisanpack.ecommerce.digital.download_limit', 5 ),
            'defaultExpiry' => (int) config( 'artisanpack.ecommerce.digital.download_expiry_days', 30 ),
        ] );
} );

it( 'creates a digital product with a file, 3 downloads in 30 days, and license keys', function (): void {
    saveDigitalProduct( digitalPanelState( [ digitalFileRow() ], [
        'download_limit'          => '3',
        'download_expiry_days'    => '30',
        'licensing_enabled'       => true,
        'activations_limit'       => '2',
        'license_expires_in_days' => '',
    ] ) )->assertSessionHasNoErrors();

    $product = Product::query()->sole();
    $file    = DigitalFile::query()->sole();

    expect( $product->type )->toBe( 'digital' )
        ->and( $product->meta['digital'] )->toBe( [ 'download_limit' => 3, 'download_expiry_days' => 30 ] )
        ->and( $product->meta['licensing'] )->toBe( [ 'enabled' => true, 'activations_limit' => 2 ] )
        ->and( $file->product_id )->toBe( $product->id )
        ->and( $file->label )->toBe( 'Field guide (PDF)' )
        ->and( $file->path )->toBe( 'downloads/guide.pdf' );
} );

it( 'loads, updates, and removes files, announcing a new version', function (): void {
    Event::fake( [ DigitalProductUpdated::class ] );

    $product = Product::factory()->digital()->create( [ 'meta' => [ 'digital' => [ 'download_limit' => 0 ] ] ] );
    $keep    = DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide', 'version' => '1.0', 'disk' => 'local', 'path' => 'a.pdf' ] );
    DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Old', 'disk' => 'local', 'path' => 'b.pdf' ] );

    $state = productFormPage( $product )['panels']['digital']['state'];

    expect( $state['files'] )->toHaveCount( 2 )
        ->and( $state['download_limit'] )->toBe( '0' )
        ->and( $state['download_expiry_days'] )->toBe( '' );

    $state['files']                = [ array_merge( $state['files'][0], [ 'version' => '2.0', 'is_streaming_only' => true ] ) ];
    $state['download_expiry_days'] = '7';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( DigitalFile::query()->pluck( 'id' )->all() )->toBe( [ $keep->id ] )
        ->and( $keep->refresh()->version )->toBe( '2.0' )
        ->and( $keep->is_streaming_only )->toBeTrue()
        ->and( $product->refresh()->meta['digital'] )->toBe( [ 'download_limit' => 0, 'download_expiry_days' => 7 ] );

    Event::assertDispatched( DigitalProductUpdated::class );
} );

it( 'keeps a purchased file when it is removed, and archives it instead', function (): void {
    $product = Product::factory()->digital()->create();
    $file    = DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide', 'disk' => 'local', 'path' => 'a.pdf' ] );
    DigitalDownload::factory()->create( [ 'digital_file_id' => $file->id ] );

    $state          = DigitalPanel::initialState( $product );
    $state['files'] = [];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.files' );

    expect( $file->refresh()->exists )->toBeTrue();

    $state = DigitalPanel::initialState( $product );

    expect( $state['files'][0]['is_archived'] )->toBeFalse();

    $state['files'][0]['is_archived'] = true;

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $file->refresh()->archived_at )->not->toBeNull()
        ->and( DigitalPanel::initialState( $product )['files'][0]['is_archived'] )->toBeTrue();
} );

it( 'validates digital files and limits', function ( array $file, array $extra, string $error ): void {
    saveDigitalProduct( digitalPanelState( [ digitalFileRow( $file ) ], $extra ) )->assertSessionHasErrors( $error );

    expect( Product::query()->count() )->toBe( 0 );
} )->with( [
    'missing label'      => [ [ 'label' => '' ], [], 'panelState.files.0.label' ],
    'parent traversal'   => [ [ 'path' => '../.env' ], [], 'panelState.files.0.path' ],
    'absolute path'      => [ [ 'path' => '/etc/passwd' ], [], 'panelState.files.0.path' ],
    'disallowed disk'    => [ [ 'disk' => 'public' ], [], 'panelState.files.0.disk' ],
    'media without file' => [ [ 'source' => 'media', 'media_id' => null ], [], 'panelState.files.0.media_id' ],
    'negative limit'     => [ [], [ 'download_limit' => '-1' ], 'panelState.download_limit' ],
] );

it( 'leaves another product\'s digital files alone when their ids are sent', function (): void {
    $other   = Product::factory()->digital()->create();
    $foreign = DigitalFile::factory()->create( [ 'product_id' => $other->id, 'label' => 'Theirs', 'disk' => 'local', 'path' => 'x.pdf' ] );
    $product = Product::factory()->digital()->create();

    $state          = DigitalPanel::initialState( $product );
    $state['files'] = [ digitalFileRow( [ 'id' => $foreign->id, 'label' => 'Hijacked' ] ) ];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $foreign->refresh()->label )->toBe( 'Theirs' )
        ->and( DigitalFile::query()->where( 'product_id', $product->id )->value( 'label' ) )->toBe( 'Hijacked' );
} );

it( 'keeps the meta keys it doesn\'t manage, such as licensing types', function (): void {
    $product = Product::factory()->digital()->create( [ 'meta' => [
        'licensing' => [ 'enabled' => true, 'activations_limit' => 3, 'types' => [ 'personal', 'team' ] ],
        'digital'   => [ 'download_limit' => 5, 'foo' => 1 ],
        'other'     => 'kept',
    ] ] );

    $state                      = DigitalPanel::initialState( $product );
    $state['activations_limit'] = '';
    $state['download_limit']    = '9';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $product->refresh()->meta['licensing'] )->toBe( [ 'enabled' => true, 'types' => [ 'personal', 'team' ] ] )
        ->and( $product->meta['digital'] )->toBe( [ 'download_limit' => 9, 'foo' => 1 ] )
        ->and( $product->meta['other'] )->toBe( 'kept' );
} );

it( 'does not let a saved file\'s version be cleared, which would email buyers', function (): void {
    Event::fake( [ DigitalProductUpdated::class ] );

    $product = Product::factory()->digital()->create();
    $file    = DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide', 'version' => '1.0', 'disk' => 'local', 'path' => 'a.pdf' ] );

    $state                        = DigitalPanel::initialState( $product );
    $state['files'][0]['version'] = '';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.files.0.version' );

    expect( $file->refresh()->version )->toBe( '1.0' );
    Event::assertNotDispatched( DigitalProductUpdated::class );
} );

it( 'refuses a media-library file on a public disk in the panel', function (): void {
    DigitalDisks::fakeMediaDisks( [ 7 => 'public' ] );

    saveDigitalProduct( digitalPanelState( [ digitalFileRow( [ 'source' => 'media', 'media_id' => 7, 'disk' => null, 'path' => '' ] ) ] ) )
        ->assertSessionHasErrors( 'panelState.files.0.media_id' );

    expect( DigitalFile::query()->count() )->toBe( 0 );
} );

it( 'refuses a media item the user may not view, but keeps one already saved on the file', function (): void {
    DigitalDisks::fakeMediaDisks( [ 7 => 'local', 8 => 'local' ] );
    DigitalDisks::fakeViewableMedia( [] );

    saveDigitalProduct( digitalPanelState( [ digitalFileRow( [ 'source' => 'media', 'media_id' => 7, 'disk' => null, 'path' => '' ] ) ] ) )
        ->assertSessionHasErrors( 'panelState.files.0.media_id' );

    expect( DigitalFile::query()->count() )->toBe( 0 );

    // Media attached earlier (by someone who could see it) stays valid.
    $product = Product::factory()->digital()->create();
    $file    = DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide', 'media_id' => 8, 'disk' => null, 'path' => null ] );
    $state   = DigitalPanel::initialState( $product );

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    // ...but its id can't vouch for another file's row.
    $state['files'][] = digitalFileRow( [ 'label' => 'Copy', 'source' => 'media', 'media_id' => 8, 'disk' => null, 'path' => '' ] );

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.files.1.media_id' );

    expect( DigitalFile::query()->where( 'product_id', $product->id )->count() )->toBe( 1 )
        ->and( $file->refresh()->media_id )->toBe( 8 );
} );

it( 'needs digitalFile abilities to add, change, or remove files in the panel', function (): void {
    Gate::define( 'ecommerce.digitalFile.create', static fn (): bool => false );

    saveDigitalProduct( digitalPanelState( [ digitalFileRow() ] ) )->assertSessionHasErrors( 'panelState.files' );

    expect( Product::query()->count() )->toBe( 0 )
        ->and( DigitalFile::query()->count() )->toBe( 0 );

    $product = Product::factory()->digital()->create();
    $file    = DigitalFile::factory()->create( [ 'product_id' => $product->id, 'label' => 'Guide', 'disk' => 'local', 'path' => 'a.pdf' ] );

    Gate::define( 'ecommerce.digitalFile.update', static fn (): bool => false );
    Gate::define( 'ecommerce.digitalFile.delete', static fn (): bool => false );

    // Untouched files save without digitalFile.update.
    $state                   = DigitalPanel::initialState( $product );
    $state['download_limit'] = '4';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    $state['files'][0]['label'] = 'Renamed';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.files' );

    expect( $file->refresh()->label )->toBe( 'Guide' );

    $state['files'] = [];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.files' );

    expect( DigitalFile::query()->whereKey( $file->id )->exists() )->toBeTrue();
} );

it( 'sends the children panel for grouped and bundled products, with the product picker', function (): void {
    $bundle = Product::factory()->bundled()->create();
    $mug    = Product::factory()->create( [ 'name' => 'Mug' ] );
    $tee    = Product::factory()->variable()->create( [ 'name' => 'Tee' ] );
    $small  = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => 'Small' ] );

    app( ProductService::class )->syncChildren( $bundle, [ [ 'product_id' => $mug->id, 'quantity' => 2 ], [ 'product_id' => $tee->id, 'variant_id' => $small->id, 'quantity' => 1 ] ] );

    $props = productFormPage( $bundle );
    $panel = $props['panels']['bundled'];

    expect( $props['tabLabels']['panel'] )->toBe( 'Products included' )
        ->and( $panel['component'] )->toBe( 'children' )
        ->and( array_column( $panel['state']['children'], 'product_id' ) )->toBe( [ $mug->id, $tee->id ] )
        ->and( $panel['state']['children'][1]['variant_id'] )->toBe( (string) $small->id )
        ->and( $panel['props']['picker']['type'] )->toBe( 'product' )
        ->and( array_column( $panel['props']['picker']['options'], 'label' ) )->toContain( 'Mug', 'Tee' )->not->toContain( $bundle->name )
        ->and( $panel['props']['variantOptions'] )->toBe( [ (string) $tee->id => [ [ 'value' => (string) $small->id, 'label' => 'Small' ] ] ] )
        ->and( $panel['props']['variantsUrl'] )->toBe( str_replace( '0000000000', '{product}', route( 'artisanpack.ecommerce.admin.products.variants', [ 'product' => '0000000000' ] ) ) );
} );

it( 'lists a product\'s variants for the children panel', function (): void {
    $tee   = Product::factory()->variable()->create();
    $small = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => 'Small' ] );
    $bare  = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => null, 'sku' => null ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.products.variants', [ 'product' => $tee->id ] ) )
        ->assertOk()
        ->assertExactJson( [ 'options' => [
            [ 'value' => (string) $small->id, 'label' => 'Small' ],
            [ 'value' => (string) $bare->id, 'label' => 'Variant #' . $bare->id ],
        ] ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.products.variants', [ 'product' => 999 ] ) )->assertNotFound();

    Gate::define( 'ecommerce.product.view', static fn (): bool => false );

    $this->getJson( route( 'artisanpack.ecommerce.admin.products.variants', [ 'product' => $tee->id ] ) )->assertForbidden();
} );

it( 'creates a starter-kit bundle of five products in order with quantities', function (): void {
    $items = Product::factory()->count( 4 )->create();
    $tee   = Product::factory()->variable()->create();
    $large = ProductVariant::factory()->create( [ 'product_id' => $tee->id, 'name' => 'Large' ] );

    $children   = $items->map( static fn ( Product $item, int $i ): array => [ 'uid' => "n{$i}", 'product_id' => $item->id, 'variant_id' => '', 'quantity' => $i + 1 ] )->all();
    $children[] = [ 'uid' => 'n9', 'product_id' => $tee->id, 'variant_id' => (string) $large->id, 'quantity' => 1 ];

    saveProductForm( null, [ 'name' => 'Starter kit', 'type' => 'bundled', 'panelState' => [ 'children' => $children ] ] )->assertSessionHasNoErrors();

    $bundle = Product::query()->where( 'name', 'Starter kit' )->sole();

    expect( $bundle->children()->pluck( 'child_product_id' )->all() )->toBe( [ ...$items->pluck( 'id' )->all(), $tee->id ] )
        ->and( $bundle->children()->pluck( 'quantity' )->all() )->toBe( [ 1, 2, 3, 4, 1 ] )
        ->and( $bundle->children()->get()->last()->child_variant_id )->toBe( $large->id );
} );

it( 'refuses a product that contains itself, a duplicate row, or a loop', function (): void {
    $products = app( ProductService::class );
    $inner    = $products->create( [ 'type' => 'bundled', 'name' => 'Inner kit' ] );
    $outer    = $products->create( [ 'type' => 'grouped', 'name' => 'Everything', 'children' => [ [ 'product_id' => $inner->id ] ] ] );
    $mug      = Product::factory()->create();

    $save = static fn ( array $children ): Illuminate\Testing\TestResponse => saveProductForm( $inner, [ 'panelState' => [ 'children' => $children ] ] );

    $save( [ [ 'product_id' => $inner->id, 'variant_id' => '', 'quantity' => 1 ] ] )->assertSessionHasErrors( 'panelState.children.0.product_id' );
    $save( [ [ 'product_id' => $mug->id, 'variant_id' => '', 'quantity' => 1 ], [ 'product_id' => $mug->id, 'variant_id' => '', 'quantity' => 2 ] ] )->assertSessionHasErrors( 'panelState.children' );
    $save( [ [ 'product_id' => $outer->id, 'variant_id' => '', 'quantity' => 1 ] ] )->assertSessionHasErrors( 'panelState.children.0.product_id' );
    $save( [ [ 'product_id' => $mug->id, 'variant_id' => '', 'quantity' => 0 ] ] )->assertSessionHasErrors( 'panelState.children.0.quantity' );

    expect( ProductChild::query()->where( 'parent_product_id', $inner->id )->count() )->toBe( 0 );
} );

it( 'looks the picked products up once, however many rows there are', function (): void {
    $items    = Product::factory()->count( 12 )->create();
    $bundle   = Product::factory()->bundled()->create();
    $children = $items->map( static fn ( Product $item ): array => [ 'product_id' => $item->id, 'quantity' => 1 ] )->all();

    app( ProductService::class )->syncChildren( $bundle, $children );

    Illuminate\Support\Facades\DB::enableQueryLog();
    Illuminate\Support\Facades\DB::flushQueryLog();

    $props = ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ChildrenPanel::props( $bundle, auth()->user(), ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ChildrenPanel::initialState( $bundle ) );

    expect( count( Illuminate\Support\Facades\DB::getQueryLog() ) )->toBeLessThan( 8 )
        ->and( array_column( $props['picker']['options'], 'value' ) )->toContain( $items[11]->id );
} );
