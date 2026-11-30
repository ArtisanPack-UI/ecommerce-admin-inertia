<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\PickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\VariantPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use Illuminate\Support\Facades\DB;

/**
 * The labels a picker search returns.
 *
 * @param  mixed                 $test   The test case.
 * @param  string                $type   The source type.
 * @param  array<string, mixed>  $query  The query string.
 *
 * @return array<int, string>
 */
function pickerLabels( $test, string $type, array $query = [] ): array
{
    return collect( $test->getJson( route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => $type, ...$query ] ) )->assertOk()->json( 'options' ) )->pluck( 'label' )->all();
}

beforeEach( function (): void {
    $this->actingAs( makeUser() );
} );

it( 'registers the five built-in sources', function (): void {
    expect( array_keys( app( PickerSourceRegistry::class )->all() ) )->toBe( [ 'product', 'variant', 'customer', 'category', 'tag' ] );
} );

it( 'searches products by name and SKU, in the design system\'s option shape', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug', 'sku' => 'MUG-BLUE' ] );
    Product::factory()->create( [ 'name' => 'Red Shirt', 'sku' => 'SHIRT-RED' ] );

    expect( pickerLabels( $this, 'product', [ 'search' => 'mug' ] ) )->toBe( [ 'Blue Mug' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => 'product', 'search' => 'shirt-red' ] ) )
        ->assertExactJson( [ 'options' => [ [ 'value' => Product::query()->where( 'sku', 'SHIRT-RED' )->value( 'id' ), 'label' => 'Red Shirt', 'description' => 'SKU: SHIRT-RED' ] ] ] );

    expect( $mug->exists )->toBeTrue();
} );

it( 'keeps selected options first, alongside the results', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug' ] );
    Product::factory()->create( [ 'name' => 'Red Shirt' ] );

    expect( pickerLabels( $this, 'product', [ 'search' => 'shirt', 'selected' => [ $mug->getKey() ] ] ) )->toBe( [ 'Blue Mug', 'Red Shirt' ] );
} );

it( 'leaves out the ids the page excludes', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug' ] );
    Product::factory()->create( [ 'name' => 'Red Shirt' ] );

    expect( pickerLabels( $this, 'product', [ 'exclude' => [ $mug->getKey() ] ] ) )->toBe( [ 'Red Shirt' ] );
} );

it( 'labels at most PickerSource::MAX_IDS selected ids, however many the client sends', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug' ] );

    DB::enableQueryLog();

    $labels    = collect( Pickers::options( 'product', 'zzz-no-match', [ $mug->getKey(), ...range( 1000000, 1001000 ) ], [], auth()->user() ) )->pluck( 'label' )->all();
    $findQuery = collect( DB::getQueryLog() )->first( static fn ( array $query ): bool => str_contains( $query['query'], ' in (' ) && str_contains( $query['query'], ( new Product() )->getTable() ) );

    expect( $labels )->toBe( [ 'Blue Mug' ] )
        ->and( count( $findQuery['bindings'] ) )->toBeLessThanOrEqual( PickerSource::MAX_IDS + 1 );
} );

it( 'caps the ids an Eloquent picker source looks up', function (): void {
    $products = Product::factory()->count( 3 )->create();
    $ids      = [ ...range( 1000000, 1000000 + PickerSource::MAX_IDS - 1 ), ...$products->modelKeys() ];

    expect( app( PickerSourceRegistry::class )->get( 'product' )->find( $ids ) )->toBe( [] )
        ->and( app( PickerSourceRegistry::class )->get( 'product' )->find( $products->modelKeys() ) )->toHaveCount( 3 );
} );

it( 'treats LIKE wildcards literally and caps the search term', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    Product::factory()->create( [ 'name' => '100% Cotton Tee' ] );
    Product::factory()->create( [ 'name' => 'Plain Tee' ] );

    expect( pickerLabels( $this, 'product', [ 'search' => '%' ] ) )->toBe( [ '100% Cotton Tee' ] )
        ->and( pickerLabels( $this, 'product', [ 'search' => str_repeat( 'x', 100 ) . 'Plain' ] ) )->toBe( [] );
} );

it( 'searches customers by name and email', function (): void {
    grantAbilities( [ 'customer.viewAny' ] );
    Customer::factory()->create( [ 'first_name' => 'Grace', 'last_name' => 'Hopper', 'email' => 'grace@example.test' ] );
    Customer::factory()->create( [ 'first_name' => 'Alan', 'last_name' => 'Turing', 'email' => 'alan@example.test' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => 'customer', 'search' => 'grace@' ] ) )
        ->assertExactJson( [ 'options' => [ [ 'value' => Customer::query()->where( 'email', 'grace@example.test' )->value( 'id' ), 'label' => 'Grace Hopper', 'description' => 'grace@example.test' ] ] ] );
} );

it( 'labels variants with their product', function (): void {
    $product = Product::factory()->create( [ 'name' => 'T-shirt' ] );
    ProductVariant::factory()->create( [ 'product_id' => $product->getKey(), 'name' => 'Large', 'sku' => 'TS-L' ] );

    expect( ( new VariantPickerSource() )->search( 'large', 10 )[0] )->toMatchArray( [ 'name' => 'T-shirt — Large', 'description' => 'SKU: TS-L' ] )
        ->and( ( new VariantPickerSource() )->search( 't-shirt', 10 ) )->toHaveCount( 1 );
} );

it( 'searches categories and tags', function (): void {
    $parent = ProductCategory::factory()->create( [ 'name' => 'Prints' ] );
    $child  = ProductCategory::factory()->create( [ 'name' => 'Posters', 'parent_id' => $parent->id ] );
    $tag    = ProductTag::factory()->create( [ 'name' => 'Sale' ] );

    expect( app( PickerSourceRegistry::class )->get( 'category' )->search( 'post', 10 ) )
        ->toBe( [ [ 'id' => $child->id, 'name' => 'Posters', 'description' => 'In Prints' ] ] )
        ->and( app( PickerSourceRegistry::class )->get( 'tag' )->find( [ $tag->id ] ) )
        ->toBe( [ [ 'id' => $tag->id, 'name' => 'Sale', 'description' => null ] ] );
} );

it( 'refuses a search without the source ability', function (): void {
    grantAbilities( [ 'customer.viewAny' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => 'product', 'search' => 'mug' ] ) )->assertForbidden();
} );

it( 'refuses an unknown picker type', function (): void {
    grantAbilities( [ 'product.viewAny' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => 'secret-type' ] ) )->assertForbidden();
} );

it( 'builds a picker\'s props with its first options, or none for a user who may not search it', function (): void {
    grantAbilities( [ 'customer.viewAny' ] );
    $mug = Product::factory()->create( [ 'name' => 'Blue Mug' ] );

    expect( Pickers::field( 'product', [ $mug->id ] ) )->toBe( [
        'type'      => 'product',
        'available' => true,
        'searchUrl' => route( 'artisanpack.ecommerce.admin.pickers.search', [ 'type' => 'product' ] ),
        'options'   => [],
    ] );

    grantAbilities( [ 'product.viewAny' ] );

    expect( Pickers::field( 'product', [ $mug->id ] )['options'][0] )->toMatchArray( [ 'value' => $mug->id, 'label' => 'Blue Mug' ] )
        ->and( Pickers::field( 'loyalty-tier' ) )->toMatchArray( [ 'available' => false, 'searchUrl' => null, 'options' => [] ] );
} );

it( 'lets a satellite register its own source', function (): void {
    grantAbilities( [ 'product.viewAny' ] );

    app( PickerSourceRegistry::class )->register( 'tier', new class implements PickerSource {
        public function ability(): string
        {
            return 'product.viewAny';
        }

        public function search( string $term, int $limit ): array
        {
            return [ [ 'id' => 'gold', 'name' => 'Gold', 'description' => null ] ];
        }

        public function find( array $ids ): array
        {
            return [];
        }
    } );

    expect( pickerLabels( $this, 'tier' ) )->toBe( [ 'Gold' ] );
} );
