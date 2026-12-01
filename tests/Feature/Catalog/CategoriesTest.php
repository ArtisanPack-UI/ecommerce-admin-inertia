<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Services\ProductCategoryService;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'product.viewAny', 'product.create', 'product.update', 'product.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The category tree's props.
 *
 * @return array<string, mixed>
 */
function categoriesPage(): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.categories.index' ) )->assertOk() );
}

/**
 * A category's delete confirmation.
 *
 * @param  ProductCategory  $category  The category.
 *
 * @return array<string, mixed>
 */
function categoryDeletion( ProductCategory $category ): array
{
    return test()->getJson( route( 'artisanpack.ecommerce.admin.categories.deletion', [ 'category' => $category->id ] ) )->assertOk()->json();
}

/**
 * Deletes a category with its confirmation's token.
 *
 * @param  ProductCategory       $category  The category.
 * @param  array<string, mixed>  $data      Extra fields.
 * @param  string|null           $token     The token (a fresh one when null).
 *
 * @return Illuminate\Testing\TestResponse
 */
function deleteCategory( ProductCategory $category, array $data = [], ?string $token = null ): Illuminate\Testing\TestResponse
{
    return test()->delete( route( 'artisanpack.ecommerce.admin.categories.destroy', [ 'category' => $category->id ] ), $data + [ 'token' => $token ?? categoryDeletion( $category )['token'] ] );
}

it( 'renders the tree with depth, labels and product counts', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints', 'position' => 0 ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );
    ProductCategory::factory()->create( [ 'name' => 'Mugs', 'position' => 1 ] );
    Product::factory()->count( 2 )->create()->each( fn ( Product $product ) => $product->categories()->attach( $canvas->id ) );

    $this->get( route( 'artisanpack.ecommerce.admin.categories.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Categories/Index' )->etc() );

    $page = categoriesPage();
    $tree = collect( $page['tree'] );

    expect( $tree->pluck( 'name' )->all() )->toBe( [ 'Prints', 'Canvas', 'Mugs' ] )
        ->and( $page['total'] )->toBe( 3 )
        ->and( $tree->firstWhere( 'name', 'Canvas' ) )->toMatchArray( [ 'depth' => 1, 'parentId' => $prints->id, 'products' => 2, 'productsLabel' => '2 products', 'position' => 1, 'siblings' => 1 ] )
        ->and( $tree->firstWhere( 'name', 'Prints' ) )->toMatchArray( [ 'children' => 1, 'childrenLabel' => '1 subcategory', 'first' => true, 'last' => false ] )
        ->and( $tree->firstWhere( 'name', 'Prints' )['labels']['add'] )->toBe( 'Add a subcategory to Prints' )
        ->and( collect( $page['parentOptions'] )->pluck( 'label' )->all() )->toBe( [ 'Prints', '— Canvas', 'Mugs' ] );
} );

it( 'caps the indent at eight levels', function (): void {
    $child = ProductCategory::factory()->create( [ 'name' => 'Level 0' ] );

    foreach ( range( 1, 9 ) as $depth ) {
        $child = ProductCategory::factory()->create( [ 'name' => "Level {$depth}", 'parent_id' => $child->id ] );
    }

    $deepest = collect( categoriesPage()['tree'] )->firstWhere( 'name', 'Level 9' );

    expect( $deepest )->toMatchArray( [ 'depth' => 9, 'indent' => 8 ] );
} );

it( 'renders an empty tree', function (): void {
    expect( categoriesPage() )->toMatchArray( [ 'tree' => [], 'total' => 0, 'canCreate' => true ] );
} );

it( 'is denied without product.viewAny', function (): void {
    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.categories.index' ) )->assertForbidden();
} );

it( 'refuses the category writes and their dialogs without product.viewAny', function (): void {
    $category = ProductCategory::factory()->create( [ 'name' => 'Mugs' ] );
    $keys     = [ 'category' => $category->id ];

    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->post( route( 'artisanpack.ecommerce.admin.categories.store' ), [ 'name' => 'Cups' ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.edit', $keys ) )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.categories.update', $keys ), [ 'name' => 'Cups' ] )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.categories.move', $keys ), [ 'direction' => 'down' ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.deletion', $keys ) )->assertForbidden();
    $this->delete( route( 'artisanpack.ecommerce.admin.categories.destroy', $keys ), [ 'token' => 'x' ] )->assertForbidden();

    expect( $category->refresh()->name )->toBe( 'Mugs' )
        ->and( ProductCategory::query()->count() )->toBe( 1 );
} );

it( 'leaves out the write controls without the write abilities and refuses the writes', function (): void {
    Gate::define( 'ecommerce.product.create', static fn (): bool => false );
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );
    Gate::define( 'ecommerce.product.delete', static fn (): bool => false );
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );

    $page = categoriesPage();

    expect( $page )->toMatchArray( [ 'canCreate' => false, 'canUpdate' => false, 'canDelete' => false ] )
        ->and( $page['tree'][0]['urls'] )->toBe( [ 'edit' => null, 'move' => null, 'delete' => null ] );

    $this->post( route( 'artisanpack.ecommerce.admin.categories.store' ), [ 'name' => 'Canvas' ] )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.categories.update', [ 'category' => $prints->id ] ), [ 'name' => 'X' ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.edit', [ 'category' => $prints->id ] ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.categories.move', [ 'category' => $prints->id ] ), [ 'direction' => 1 ] )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.deletion', [ 'category' => $prints->id ] ) )->assertForbidden();
    $this->delete( route( 'artisanpack.ecommerce.admin.categories.destroy', [ 'category' => $prints->id ] ), [ 'token' => 'x' ] )->assertForbidden();

    expect( ProductCategory::query()->count() )->toBe( 1 );
} );

it( 'creates a category with a generated slug under a parent', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );

    $this->post( route( 'artisanpack.ecommerce.admin.categories.store' ), [
        'name'        => 'Canvas',
        'parent_id'   => $prints->id,
        'description' => '<p>Stretched <script>alert(1)</script></p>',
        'icon'        => 'o-photo',
    ] )->assertSessionHasNoErrors();

    $canvas = ProductCategory::query()->where( 'name', 'Canvas' )->firstOrFail();

    expect( $canvas->slug )->toBe( 'canvas' )
        ->and( $canvas->parent_id )->toBe( $prints->id )
        ->and( $canvas->icon )->toBe( 'o-photo' )
        ->and( $canvas->description )->not->toContain( '<script' )
        ->and( queuedToasts() )->toContain( 'Category \"Canvas\" saved.' );
} );

it( 'loads the edit form and moves a category under another parent', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas' ] );

    $form = $this->getJson( route( 'artisanpack.ecommerce.admin.categories.edit', [ 'category' => $canvas->id ] ) )->assertOk()->json();

    expect( $form['values'] )->toMatchArray( [ 'name' => 'Canvas', 'parent_id' => null ] );

    $this->put( $form['url'], [ 'name' => 'Canvas prints', 'slug' => 'canvas-prints', 'parent_id' => $prints->id ] )
        ->assertSessionHasNoErrors();

    expect( $canvas->refresh() )
        ->name->toBe( 'Canvas prints' )
        ->slug->toBe( 'canvas-prints' )
        ->parent_id->toBe( $prints->id );
} );

it( 'validates the form', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.categories.store' ), [ 'name' => '', 'parent_id' => 999 ] )
        ->assertSessionHasErrors( [ 'name', 'parent_id' ] );
} );

it( 'reports a taken slug from the engine', function (): void {
    ProductCategory::factory()->create( [ 'name' => 'Prints', 'slug' => 'prints' ] );

    $this->post( route( 'artisanpack.ecommerce.admin.categories.store' ), [ 'name' => 'More prints', 'slug' => 'prints' ] )
        ->assertSessionHasErrors( 'slug' );
} );

it( 'refuses to make a category its own descendant and leaves those out of the parent choices', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );
    $large  = ProductCategory::factory()->create( [ 'name' => 'Large canvas', 'parent_id' => $canvas->id ] );

    $form    = $this->getJson( route( 'artisanpack.ecommerce.admin.categories.edit', [ 'category' => $prints->id ] ) )->json();
    $options = collect( $form['parentOptions'] )->pluck( 'value' )->all();

    expect( $options )->not->toContain( (string) $prints->id, (string) $canvas->id, (string) $large->id );

    $this->put( $form['url'], [ 'name' => 'Prints', 'slug' => 'prints', 'parent_id' => $large->id ] )->assertSessionHasErrors( 'parent_id' );

    expect( $prints->refresh()->parent_id )->toBeNull();
} );

it( 'answers 404 for a category that is gone', function (): void {
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.edit', [ 'category' => 999 ] ) )->assertNotFound();
    $this->getJson( route( 'artisanpack.ecommerce.admin.categories.deletion', [ 'category' => 999 ] ) )->assertNotFound();
    $this->put( route( 'artisanpack.ecommerce.admin.categories.update', [ 'category' => 999 ] ), [ 'name' => 'Ghost' ] )->assertNotFound();

    expect( ProductCategory::query()->where( 'name', 'Ghost' )->exists() )->toBeFalse();
} );

it( 'reorders categories within a parent', function (): void {
    $a    = ProductCategory::factory()->create( [ 'name' => 'Alpha', 'position' => 0 ] );
    $b    = ProductCategory::factory()->create( [ 'name' => 'Beta', 'position' => 1 ] );
    $c    = ProductCategory::factory()->create( [ 'name' => 'Gamma', 'position' => 2 ] );
    $move = fn ( ProductCategory $category, int $direction ) => $this->post( route( 'artisanpack.ecommerce.admin.categories.move', [ 'category' => $category->id ] ), [ 'direction' => $direction ] );

    $move( $c, -1 );
    expect( collect( categoriesPage()['tree'] )->pluck( 'name' )->all() )->toBe( [ 'Alpha', 'Gamma', 'Beta' ] );

    $move( $a, -1 );
    expect( collect( categoriesPage()['tree'] )->pluck( 'name' )->all() )->toBe( [ 'Alpha', 'Gamma', 'Beta' ] );

    $move( $a, 1 );
    expect( collect( categoriesPage()['tree'] )->pluck( 'name' )->all() )->toBe( [ 'Gamma', 'Alpha', 'Beta' ] )
        ->and( $b->refresh()->position )->toBe( 2 );
} );

it( 'deletes a leaf category and unlinks its products', function (): void {
    $mugs    = ProductCategory::factory()->create( [ 'name' => 'Mugs' ] );
    $product = Product::factory()->create();
    $product->categories()->attach( $mugs->id );

    $deletion = categoryDeletion( $mugs );

    expect( $deletion )->toMatchArray( [ 'title' => 'Delete "Mugs"?', 'children' => 0, 'targetOptions' => [] ] );

    deleteCategory( $mugs, [], $deletion['token'] )->assertSessionHasNoErrors();

    expect( ProductCategory::query()->find( $mugs->id ) )->toBeNull()
        ->and( Product::query()->find( $product->id ) )->not->toBeNull()
        ->and( queuedToasts() )->toContain( 'Category \"Mugs\" deleted.' );
} );

it( 'moves subcategories up to the parent when deleting', function (): void {
    $root   = ProductCategory::factory()->create( [ 'name' => 'Art' ] );
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints', 'parent_id' => $root->id ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );

    $deletion = categoryDeletion( $prints );

    expect( $deletion )->toMatchArray( [ 'children' => 1, 'parent' => [ 'id' => $root->id, 'name' => 'Art' ] ] )
        ->and( collect( $deletion['targetOptions'] )->pluck( 'value' )->all() )->toBe( [ (string) $root->id ] );

    deleteCategory( $prints, [ 'children_target' => 'parent' ], $deletion['token'] )->assertSessionHasNoErrors();

    expect( $canvas->refresh()->parent_id )->toBe( $root->id );
} );

it( 'moves subcategories up to the top level when chosen for a nested category', function (): void {
    $root   = ProductCategory::factory()->create( [ 'name' => 'Art', 'position' => 0 ] );
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints', 'parent_id' => $root->id ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );
    ProductCategory::factory()->create( [ 'name' => 'Mugs', 'position' => 4 ] );

    deleteCategory( $prints, [ 'children_target' => 'top' ] )->assertSessionHasNoErrors();

    expect( ProductCategory::query()->find( $prints->id ) )->toBeNull()
        ->and( $canvas->refresh()->parent_id )->toBeNull()
        ->and( $canvas->position )->toBe( 5 );
} );

it( 'appends several subcategories moved to the top level in their order', function (): void {
    $root   = ProductCategory::factory()->create( [ 'name' => 'Art', 'position' => 0 ] );
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints', 'parent_id' => $root->id ] );
    $second = ProductCategory::factory()->create( [ 'name' => 'Posters', 'parent_id' => $prints->id, 'position' => 1 ] );
    $first  = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id, 'position' => 0 ] );
    ProductCategory::factory()->create( [ 'name' => 'Mugs', 'position' => 4 ] );

    deleteCategory( $prints, [ 'children_target' => 'top' ] )->assertSessionHasNoErrors();

    expect( [ $first->refresh()->parent_id, $first->position ] )->toBe( [ null, 5 ] )
        ->and( [ $second->refresh()->parent_id, $second->position ] )->toBe( [ null, 6 ] );
} );

it( 'rejects an unknown subcategory target', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );

    deleteCategory( $prints, [ 'children_target' => 'nowhere' ] )->assertSessionHasErrors( 'children_target' );

    expect( ProductCategory::query()->find( $prints->id ) )->not->toBeNull();
} );

it( 'moves subcategories under another category when chosen', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );
    $wall   = ProductCategory::factory()->create( [ 'name' => 'Wall art' ] );
    $token  = categoryDeletion( $prints )['token'];

    deleteCategory( $prints, [ 'children_target' => 'other' ], $token )->assertSessionHasErrors( 'children_target_id' );
    deleteCategory( $prints, [ 'children_target' => 'other', 'children_target_id' => $canvas->id ], $token )
        ->assertSessionHasErrors( [ 'children_target_id' => 'Choose a category outside the one being deleted.' ] );
    deleteCategory( $prints, [ 'children_target' => 'other', 'children_target_id' => $wall->id ], $token )->assertSessionHasNoErrors();

    expect( ProductCategory::query()->find( $prints->id ) )->toBeNull()
        ->and( $canvas->refresh()->parent_id )->toBe( $wall->id );
} );

it( 'deletes only once per token, and only the category it was issued for', function (): void {
    $mugs  = ProductCategory::factory()->create( [ 'name' => 'Mugs' ] );
    $cups  = ProductCategory::factory()->create( [ 'name' => 'Cups' ] );
    $token = categoryDeletion( $mugs )['token'];

    deleteCategory( $cups, [], $token );
    deleteCategory( $mugs, [], $token );
    deleteCategory( $mugs, [], $token );

    expect( ProductCategory::query()->find( $cups->id ) )->not->toBeNull()
        ->and( ProductCategory::query()->find( $mugs->id ) )->toBeNull();
} );

it( 'reports an engine refusal during delete and keeps everything in place', function (): void {
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $canvas = ProductCategory::factory()->create( [ 'name' => 'Canvas', 'parent_id' => $prints->id ] );
    $wall   = ProductCategory::factory()->create( [ 'name' => 'Wall art' ] );

    app()->instance( ProductCategoryService::class, new class extends ProductCategoryService {
        public function delete( ProductCategory $category ): void
        {
            throw ProductWriteException::field( 'id', 'refused', 'Refused by the engine.' );
        }
    } );

    deleteCategory( $prints, [ 'children_target' => 'other', 'children_target_id' => $wall->id ] )->assertRedirect();

    expect( queuedToasts() )->toContain( 'Refused by the engine.' )
        ->and( ProductCategory::query()->find( $prints->id ) )->not->toBeNull()
        ->and( $canvas->refresh()->parent_id )->toBe( $prints->id );
} );

it( 'names the row that takes focus after a delete', function ( string $deleted, ?string $focused ): void {
    $art    = ProductCategory::factory()->create( [ 'name' => 'Art', 'position' => 0 ] );
    $mugs   = ProductCategory::factory()->create( [ 'name' => 'Mugs', 'position' => 1 ] );
    $prints = ProductCategory::factory()->create( [ 'name' => 'Prints', 'parent_id' => $art->id, 'position' => 0 ] );
    $ids    = [ 'Art' => $art->id, 'Mugs' => $mugs->id, 'Prints' => $prints->id ];

    if ( 'Lone' === $deleted ) {
        ProductCategory::query()->whereKey( [ $art->id, $mugs->id, $prints->id ] )->delete();
        $ids['Lone'] = ProductCategory::factory()->create( [ 'name' => 'Lone' ] )->id;
    }

    expect( categoryDeletion( ProductCategory::query()->findOrFail( $ids[ $deleted ] ) )['focusAfter'] )
        ->toBe( null === $focused ? null : $ids[ $focused ] );
} )->with( [
    'the sibling before it'         => [ 'Mugs', 'Art' ],
    'its parent, when it is first'  => [ 'Prints', 'Art' ],
    'the sibling after it'          => [ 'Art', 'Mugs' ],
    'nothing when the tree empties' => [ 'Lone', null ],
] );

it( 'refuses a category image the user may not view, keeping the saved one', function (): void {
    DigitalDisks::fakeViewableMedia( [] );

    try {
        $category = ProductCategory::factory()->create( [ 'name' => 'Prints', 'slug' => 'prints', 'image_media_id' => 5 ] );
        $url      = route( 'artisanpack.ecommerce.admin.categories.update', [ 'category' => $category->id ] );

        $this->put( $url, [ 'name' => 'Prints', 'slug' => 'prints', 'image_media_id' => 5 ] )->assertSessionHasNoErrors();
        $this->put( $url, [ 'name' => 'Prints', 'slug' => 'prints', 'image_media_id' => 6 ] )->assertSessionHasErrors( 'image_media_id' );

        expect( $category->refresh()->image_media_id )->toBe( 5 );
    } finally {
        DigitalDisks::fakeViewableMedia( null );
    }
} );
