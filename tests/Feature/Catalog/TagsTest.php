<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'product.viewAny', 'product.create', 'product.update', 'product.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The tags list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function tagsPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.tags.index', $query ) )->assertOk() );
}

/**
 * The token of a bulk action on the tags table.
 *
 * @param  string  $key  The action key.
 *
 * @return string
 */
function tagsBulkToken( string $key ): string
{
    return (string) collect( tagsPage()['table']['bulkActions'] )->firstWhere( 'key', $key )['token'];
}

/**
 * The merge confirmation for a target.
 *
 * @param  ProductTag  $target  The tag to merge into.
 *
 * @return array{confirm: string, token: string}
 */
function tagsMergeConfirmation( ProductTag $target ): array
{
    return test()->getJson( route( 'artisanpack.ecommerce.admin.tags.merge', [ 'target' => $target->id ] ) )->assertOk()->json();
}

/**
 * Posts a bulk action on the tags table.
 *
 * @param  array<string, mixed>  $data  The request body.
 *
 * @return Illuminate\Testing\TestResponse
 */
function tagsBulk( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.tags.bulk' ), $data );
}

it( 'renders tags with product counts', function (): void {
    $sale = ProductTag::factory()->create( [ 'name' => 'Sale', 'slug' => 'sale' ] );
    ProductTag::factory()->create( [ 'name' => 'New', 'slug' => 'new' ] );
    Product::factory()->count( 3 )->create()->each( fn ( Product $product ) => $product->tags()->attach( $sale->id ) );

    $this->get( route( 'artisanpack.ecommerce.admin.tags.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Tags/Index' )->where( 'table.caption', 'Tags' )->etc() );

    $table = tagsPage()['table'];
    $rows  = collect( $table['rows'] );

    expect( $rows->pluck( 'label' )->all() )->toBe( [ 'New', 'Sale' ] )
        ->and( $rows->firstWhere( 'label', 'Sale' )['cells']['products'] )->toMatchArray( [ 'count' => 3, 'label' => '3 products tagged Sale' ] )
        ->and( array_column( $table['bulkActions'], 'key' ) )->toBe( [ 'merge', 'delete', 'export' ] );
} );

it( 'links product counts to the products list filtered by the tag once it exists', function (): void {
    fakeAdminRoutes( [ 'products.index' ] );
    $sale  = ProductTag::factory()->create( [ 'name' => 'Sale' ] );
    $empty = ProductTag::factory()->create( [ 'name' => 'Unused' ] );
    $sale->products()->attach( Product::factory()->create()->id );

    $rows = collect( tagsPage()['table']['rows'] )->keyBy( 'label' );

    expect( $rows['Sale']['cells']['products']['url'] )->toContain( 'filters%5Btag%5D=' . $sale->id )
        ->and( $rows['Unused']['cells']['products']['url'] )->toBeNull()
        ->and( $rows['Sale']['cells']['actions'] )->toMatchArray( [ 'deletable' => true, 'labels' => [ 'rename' => 'Rename Sale', 'delete' => 'Delete Sale' ] ] );
} );

it( 'is denied without product.viewAny', function (): void {
    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.tags.index' ) )->assertForbidden();
} );

it( 'refuses to create or rename tags without product.viewAny', function (): void {
    $tag = ProductTag::factory()->create( [ 'name' => 'Sale', 'slug' => 'sale' ] );

    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->post( route( 'artisanpack.ecommerce.admin.tags.store' ), [ 'name' => 'Gift ideas' ] )->assertForbidden();
    $this->patch( route( 'artisanpack.ecommerce.admin.tags.update', [ 'tag' => $tag->id ] ), [ 'name' => 'On sale', 'slug' => 'on-sale' ] )->assertForbidden();

    expect( $tag->refresh()->name )->toBe( 'Sale' )
        ->and( ProductTag::query()->count() )->toBe( 1 );
} );

it( 'searches and sorts by product count', function (): void {
    $sale = ProductTag::factory()->create( [ 'name' => 'Sale' ] );
    ProductTag::factory()->create( [ 'name' => 'Autumn' ] );
    $sale->products()->attach( Product::factory()->create()->id );

    expect( collect( tagsPage( [ 'q' => 'sal' ] )['table']['rows'] )->pluck( 'label' )->all() )->toBe( [ 'Sale' ] )
        ->and( collect( tagsPage( [ 'sort' => 'products', 'dir' => 'desc' ] )['table']['rows'] )->pluck( 'label' )->all() )->toBe( [ 'Sale', 'Autumn' ] );
} );

it( 'creates a tag', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.tags.store' ), [ 'name' => 'Gift ideas' ] )->assertSessionHasNoErrors();

    expect( ProductTag::query()->where( 'slug', 'gift-ideas' )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Tag \"Gift ideas\" added.' );
} );

it( 'validates the new tag name', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.tags.store' ), [ 'name' => '' ] )->assertSessionHasErrors( 'name' );
} );

it( 'refuses to create without product.create', function (): void {
    Gate::define( 'ecommerce.product.create', static fn (): bool => false );

    expect( tagsPage()['canCreate'] )->toBeFalse();

    $this->post( route( 'artisanpack.ecommerce.admin.tags.store' ), [ 'name' => 'Sale' ] )->assertForbidden();
} );

it( 'renames a tag', function (): void {
    $tag = ProductTag::factory()->create( [ 'name' => 'sale', 'slug' => 'sale' ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.tags.update', [ 'tag' => $tag->id ] ), [ 'name' => 'On sale', 'slug' => 'on-sale' ] )
        ->assertSessionHasNoErrors();

    expect( $tag->refresh() )->name->toBe( 'On sale' )->slug->toBe( 'on-sale' )
        ->and( queuedToasts() )->toContain( 'Tag renamed to \"On sale\".' );
} );

it( 'reports a taken slug and a missing name when renaming', function (): void {
    ProductTag::factory()->create( [ 'name' => 'Sale', 'slug' => 'sale' ] );
    $other = ProductTag::factory()->create( [ 'name' => 'Deals', 'slug' => 'deals' ] );
    $url   = route( 'artisanpack.ecommerce.admin.tags.update', [ 'tag' => $other->id ] );

    $this->patch( $url, [ 'name' => 'Deals', 'slug' => 'sale' ] )->assertSessionHasErrors( 'slug' );
    $this->patch( $url, [ 'name' => '', 'slug' => 'deals' ] )->assertSessionHasErrors( 'name' );
} );

it( 'refuses to rename without product.update and hides the row buttons without their abilities', function (): void {
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );
    Gate::define( 'ecommerce.product.delete', static fn (): bool => false );
    $tag = ProductTag::factory()->create( [ 'name' => 'Sale' ] );

    expect( tagsPage()['table']['rows'][0]['cells']['actions'] )->toMatchArray( [ 'renameUrl' => null, 'deletable' => false ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.tags.update', [ 'tag' => $tag->id ] ), [ 'name' => 'X', 'slug' => 'x' ] )->assertForbidden();
} );

it( 'deletes a tag after confirmation, keeping its products', function (): void {
    $tag     = ProductTag::factory()->create( [ 'name' => 'Old' ] );
    $product = Product::factory()->create();
    $tag->products()->attach( $product->id );

    tagsBulk( [ 'action' => 'delete', 'selected' => [ $tag->id ], 'token' => tagsBulkToken( 'delete' ) ] );

    expect( ProductTag::query()->find( $tag->id ) )->toBeNull()
        ->and( Product::query()->find( $product->id ) )->not->toBeNull()
        ->and( queuedToasts() )->toContain( '1 tag deleted.' );
} );

it( 'merges duplicate tags into one', function (): void {
    $lower = ProductTag::factory()->create( [ 'name' => 'sale', 'slug' => 'sale' ] );
    $upper = ProductTag::factory()->create( [ 'name' => 'Sale', 'slug' => 'sale-2' ] );
    $a     = Product::factory()->create();
    $b     = Product::factory()->create();
    $lower->products()->attach( [ $a->id, $b->id ] );
    $upper->products()->attach( $b->id );
    $selected = [ $lower->id, $upper->id ];

    tagsBulk( [ 'action' => 'merge', 'selected' => $selected, 'token' => 'x' ] )->assertSessionHasErrors( 'merge_target_id' );

    $confirmation = tagsMergeConfirmation( $upper );

    expect( $confirmation['confirm'] )->toBe( 'Move every product from the selected tags onto "Sale", then delete the other selected tags? This can\'t be undone.' );

    tagsBulk( [ 'action' => 'merge', 'selected' => $selected, 'merge_target_id' => $upper->id, 'token' => $confirmation['token'] ] )
        ->assertSessionHasNoErrors();

    expect( ProductTag::query()->find( $lower->id ) )->toBeNull()
        ->and( $upper->products()->pluck( ( new Product() )->qualifyColumn( 'id' ) )->sort()->values()->all() )->toBe( [ $a->id, $b->id ] )
        ->and( queuedToasts() )->toContain( 'Merged 1 tag into \"Sale\".' );
} );

it( 'refuses a merge token minted for a different target', function (): void {
    $lower = ProductTag::factory()->create( [ 'name' => 'sale', 'slug' => 'sale' ] );
    $upper = ProductTag::factory()->create( [ 'name' => 'Sale', 'slug' => 'sale-2' ] );
    $other = ProductTag::factory()->create( [ 'name' => 'Clearance', 'slug' => 'clearance' ] );
    $data  = [ 'action' => 'merge', 'selected' => [ $lower->id, $upper->id ] ];

    tagsBulk( $data + [ 'merge_target_id' => $other->id, 'token' => tagsMergeConfirmation( $upper )['token'] ] );
    tagsBulk( $data + [ 'merge_target_id' => $other->id, 'token' => tagsBulkToken( 'merge' ) ] );

    expect( ProductTag::query()->whereKey( [ $lower->id, $upper->id, $other->id ] )->count() )->toBe( 3 );

    tagsBulk( $data + [ 'merge_target_id' => $other->id, 'token' => tagsMergeConfirmation( $other )['token'] ] );

    expect( ProductTag::query()->find( $lower->id ) )->toBeNull()
        ->and( ProductTag::query()->find( $other->id ) )->not->toBeNull();
} );

it( 'refuses to merge without product.update', function (): void {
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );
    $tag = ProductTag::factory()->create();

    expect( array_column( tagsPage()['table']['bulkActions'], 'key' ) )->toBe( [ 'delete', 'export' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.tags.merge', [ 'target' => $tag->id ] ) )->assertForbidden();
    tagsBulk( [ 'action' => 'merge', 'selected' => [ $tag->id ], 'merge_target_id' => $tag->id ] )->assertForbidden();
} );

it( 'offers the tag picker for the merge target', function (): void {
    expect( tagsPage()['mergeTarget'] )->toMatchArray( [ 'type' => 'tag', 'available' => true ] );
} );
