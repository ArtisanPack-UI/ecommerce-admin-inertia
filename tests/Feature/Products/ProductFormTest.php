<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\Ecommerce\Services\ProductTagService;
use ArtisanPackUI\EcommerceAdminInertia\Products\ProductForm;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\User;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    config()->set( 'auth.providers.users.model', User::class );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.currency.rates', [ 'USD' => [ 'EUR' => 92_500_000 ] ] );
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'EUR' ] );
    config()->set( 'artisanpack.ecommerce.features.scout', false );
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create', 'product.update', 'product.delete', 'inventory.adjust' ] );
    ProductMedia::fake( false );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    ProductMedia::fake( null );
} );

it( 'renders a new product\'s form with a row per enabled currency and every tab', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.products.create' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Products/Form' )
            ->where( 'title', 'New product' )
            ->where( 'product', null )
            ->where( 'form.prices.0.currency', 'USD' )
            ->where( 'form.prices.1.currency', 'EUR' )
            ->where( 'form.type', 'simple' )
            ->where( 'tabLabels.pricing', 'Pricing' )
            ->where( 'urls.save', route( 'artisanpack.ecommerce.admin.products.store' ) )
            ->where( 'timeline', null )
            ->etc() );

    $props = productFormPage();

    expect( array_keys( $props['panels'] ) )->toBe( [ 'variable', 'digital', 'grouped', 'bundled' ] )
        ->and( $props['panels']['grouped']['component'] )->toBe( 'children' )
        ->and( $props['panels']['variable']['label'] )->toBe( 'Variants' )
        ->and( $props['panelTypes'] )->toContain( 'simple', 'variable' )
        ->and( $props['stockTypes'] )->toContain( 'simple' )->not->toContain( 'digital' )
        ->and( array_column( $props['options']['types'], 'value' ) )->toContain( 'simple', 'variable', 'digital' );
} );

it( 'is denied without product.create, and without product.view when editing', function (): void {
    $product = formProduct();

    Gate::define( 'ecommerce.product.create', static fn (): bool => false );
    $this->get( route( 'artisanpack.ecommerce.admin.products.create' ) )->assertForbidden();
    $this->post( route( 'artisanpack.ecommerce.admin.products.store' ), [ 'name' => 'Nope' ] )->assertForbidden();

    Gate::define( 'ecommerce.product.view', static fn (): bool => false );
    $this->get( route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $product->id ] ) )->assertForbidden();
} );

it( 'answers 404 for a missing product only to users who may list products', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => 999 ] ) )->assertNotFound();
    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => 999 ] ), [] )->assertNotFound();

    Gate::define( 'ecommerce.product.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => 999 ] ) )->assertForbidden();
    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => 999 ] ), [] )->assertForbidden();
} );

it( 'creates a simple product with prices in two currencies, a sale, stock, taxonomy, and images', function (): void {
    $category = ProductCategory::factory()->create( [ 'name' => 'Shirts' ] );
    TaxClass::query()->firstOrCreate( [ 'key' => 'reduced' ], [ 'label' => 'Reduced' ] );

    $values = productFormPage()['form'];

    $values['prices'][] = ProductForm::priceRow( 'USD', null, true );

    $response = saveProductForm( null, [
        'name'                       => 'Linen Shirt',
        'slug'                       => 'linen-shirt',
        'status'                     => 'active',
        'description'                => '<p>Soft linen.</p><script>alert(1)</script>',
        'prices.0.price_amount'      => 4500,
        'prices.0.compare_at_amount' => 5000,
        'prices.0.cost_amount'       => 1800,
        'prices.1.price_amount'      => 4200,
        'prices.2'                   => [ 'currency' => 'USD', 'price_amount' => 3900, 'compare_at_amount' => null, 'cost_amount' => null, 'starts_at' => '2026-11-01T00:00', 'ends_at' => '2026-11-08T00:00', 'scheduled' => true ],
        'sku'                        => 'SHIRT-1',
        'quantity'                   => 25,
        'lowStockThreshold'          => 5,
        'weight'                     => '0.4',
        'weightUnit'                 => 'kg',
        'taxClassKey'                => 'reduced',
        'categoryIds'                => [ $category->id ],
        'tagNames'                   => [ 'Summer', 'Linen' ],
        'featuredImageUrl'           => 'https://example.test/shirt.jpg',
        'gallery'                    => [ [ 'uid' => 'n1', 'id' => null, 'media_id' => null, 'image_url' => 'https://example.test/back.jpg', 'alt_text' => 'Back of the shirt' ] ],
    ] )->assertSessionHasNoErrors();

    $product = Product::query()->where( 'slug', 'linen-shirt' )->sole();

    $response->assertRedirect( route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $product->id ] ) );

    expect( queuedToasts() )->toContain( 'Product created.' )
        ->and( $product->type )->toBe( 'simple' )
        ->and( $product->status )->toBe( 'active' )
        ->and( $product->description )->toContain( 'Soft linen.' )->not->toContain( '<script>' )
        ->and( $product->sku )->toBe( 'SHIRT-1' )
        ->and( $product->weight )->toBe( 0.4 )
        ->and( $product->tax_class_key )->toBe( 'reduced' )
        ->and( $product->meta['featured_image_url'] )->toBe( 'https://example.test/shirt.jpg' )
        ->and( $product->prices()->count() )->toBe( 3 )
        ->and( $product->prices()->where( 'currency', 'EUR' )->value( 'price_amount' ) )->toBe( 4200 )
        ->and( $product->prices()->whereNotNull( 'starts_at' )->value( 'price_amount' ) )->toBe( 3900 )
        ->and( $product->categories->pluck( 'name' )->all() )->toBe( [ 'Shirts' ] )
        ->and( $product->tags->pluck( 'name' )->sort()->values()->all() )->toBe( [ 'Linen', 'Summer' ] )
        ->and( ProductImage::query()->sole()->alt_text )->toBe( 'Back of the shirt' )
        ->and( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 25 );
} );

it( 'loads an existing product into the form', function (): void {
    $product = formProduct();
    $product->tags()->attach( ProductTag::factory()->create( [ 'name' => 'Sale' ] )->id );

    $props = productFormPage( $product );

    expect( $props['title'] )->toBe( 'Edit Blue Mug' )
        ->and( $props['form'] )->toMatchArray( [ 'name' => 'Blue Mug', 'slug' => 'blue-mug', 'quantity' => 10, 'quantityLoaded' => 10, 'tagNames' => [ 'Sale' ] ] )
        ->and( $props['form']['prices'][0]['price_amount'] )->toBe( 1250 )
        ->and( $props['form']['prices'][1]['price_amount'] )->toBeNull()
        ->and( $props['readOnly'] )->toBeFalse()
        ->and( $props['canWrite'] )->toBeTrue()
        ->and( $props['timeline']['entries'] ?? null )->toBeArray()
        ->and( $props['urls']['save'] )->toBe( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ) )
        ->and( $props['panels'] )->toBe( [] );
} );

it( 'adjusts stock on an existing product only with a reason', function (): void {
    $product = formProduct();

    saveProductForm( $product, [ 'quantity' => 7 ] )->assertSessionHasErrors( 'stockReason' );

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 10 );

    saveProductForm( $product, [ 'quantity' => 7, 'stockReason' => 'Three broke in the stockroom' ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 7 )
        ->and( queuedToasts() )->toContain( 'Product saved.' );
} );

it( 'applies the stock change as a delta from what the page opened with', function (): void {
    $product = formProduct();
    $values  = productFormPage( $product )['form'];

    // A sale lands while the form is open.
    app( ProductService::class )->update( $product->refresh(), [ 'stock_adjustment' => [ 'delta' => -2, 'reason' => 'Sold' ] ] );

    $values['quantity']    = 15;
    $values['stockReason'] = 'Restock';

    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), $values )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 13 );
} );

it( 'applies a stock change once when the same save is sent twice', function (): void {
    $product = formProduct();
    $values  = productFormPage( $product )['form'];

    $values['quantity']    = 15;
    $values['stockReason'] = 'Restock';

    $url = route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] );

    $this->put( $url, $values )->assertSessionHasNoErrors();
    $this->put( $url, $values )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 15 )
        ->and( queuedToasts() )->toContain( 'That action was already submitted.' );
} );

it( 'refuses a stock change measured from a forged starting quantity', function (): void {
    $product = formProduct();
    $values  = productFormPage( $product )['form'];

    $values['quantity']       = 10;
    $values['quantityLoaded'] = 1010;
    $values['stockReason']    = 'Recount';

    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), $values );

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 10 )
        ->and( queuedToasts() )->toContain( 'This action has expired.' )
        ->and( queuedToasts() )->not->toContain( 'Product saved.' );
} );

it( 'saves other fields repeatedly without a stock token when stock is unchanged', function (): void {
    $product = formProduct();
    $values  = [ ...productFormPage( $product )['form'], 'stockToken' => null, 'name' => 'Green Mug' ];
    $url     = route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] );

    $this->put( $url, $values )->assertSessionHasNoErrors();
    $this->put( $url, $values )->assertSessionHasNoErrors();

    expect( $product->refresh()->name )->toBe( 'Green Mug' );
} );

it( 'lets a stock save be retried after the engine refuses it', function (): void {
    $product = formProduct();
    $values  = productFormPage( $product )['form'];
    $url     = route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] );

    $this->put( $url, [ ...$values, 'quantity' => 12, 'stockReason' => 'Restock', 'taxClassKey' => 'luxury' ] )->assertSessionHasErrors( 'taxClassKey' );
    $this->put( $url, [ ...$values, 'quantity' => 12, 'stockReason' => 'Restock' ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product )->quantity_on_hand )->toBe( 12 );
} );

it( 'validates every tab, putting each error on its field', function ( array $set, string $field, string $tab ): void {
    saveProductForm( null, [ 'name' => 'Shirt', ...$set ] )->assertSessionHasErrors( $field );

    expect( ProductForm::tabFor( $field ) )->toBe( $tab )
        ->and( Product::query()->count() )->toBe( 0 );
} )->with( [
    'missing name'        => [ [ 'name' => '' ], 'name', 'general' ],
    'bad slug'            => [ [ 'slug' => 'Not A Slug!' ], 'slug', 'general' ],
    'unknown type'        => [ [ 'type' => 'nope' ], 'type', 'general' ],
    'negative price'      => [ [ 'prices.0.price_amount' => -5 ], 'prices.0.price_amount', 'pricing' ],
    'sale without start'  => [ [ 'prices' => [ [ 'currency' => 'USD', 'price_amount' => 100, 'compare_at_amount' => null, 'cost_amount' => null, 'starts_at' => '', 'ends_at' => '', 'scheduled' => true ] ] ], 'prices.0.starts_at', 'pricing' ],
    'negative threshold'  => [ [ 'lowStockThreshold' => -1 ], 'lowStockThreshold', 'inventory' ],
    'weight without unit' => [ [ 'weight' => 1 ], 'weightUnit', 'shipping' ],
    'unknown tax class'   => [ [ 'taxClassKey' => 'luxury' ], 'taxClassKey', 'tax' ],
    'unknown category'    => [ [ 'categoryIds' => [ 999 ] ], 'categoryIds.0', 'organization' ],
    'bad image URL'       => [ [ 'featuredImageUrl' => 'javascript:alert(1)' ], 'featuredImageUrl', 'media' ],
] );

it( 'requires the compare-at price to be higher than the price', function ( ?int $compareAt, bool $valid ): void {
    $response = saveProductForm( null, [ 'name' => 'Shirt', 'prices.0.price_amount' => 1_000, 'prices.0.compare_at_amount' => $compareAt ] );

    if ( $valid ) {
        $response->assertSessionHasNoErrors();

        expect( Product::query()->count() )->toBe( 1 );

        return;
    }

    $response->assertSessionHasErrors( [ 'prices.0.compare_at_amount' => 'The compare-at price must be higher than the price.' ] );

    expect( Product::query()->count() )->toBe( 0 );
} )->with( [
    'lower'  => [ 900, false ],
    'equal'  => [ 1_000, false ],
    'higher' => [ 1_200, true ],
    'empty'  => [ null, true ],
] );

it( 'puts engine refusals on the matching field, with an error toast', function (): void {
    formProduct();

    saveProductForm( null, [ 'name' => 'Another Mug', 'sku' => 'MUG-1' ] )->assertSessionHasErrors( 'sku' );

    expect( Product::query()->count() )->toBe( 1 )
        ->and( queuedToasts() )->toContain( 'The product was not saved.' );
} );

it( 'refuses to save without product.update', function (): void {
    $product = formProduct();
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    $props = productFormPage( $product );

    expect( $props['readOnly'] )->toBeTrue()->and( $props['canWrite'] )->toBeFalse();

    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), [ ...$props['form'], 'name' => 'Hacked' ] )->assertForbidden();

    expect( $product->refresh()->name )->toBe( 'Blue Mug' );
} );

it( 'renders a missing-type product read-only with the warning', function (): void {
    $product = Product::factory()->create( [ 'type' => 'subscription', 'name' => 'Monthly Box' ] );

    $props = productFormPage( $product );

    expect( $props['readOnly'] )->toBeTrue()
        ->and( $props['typeWarning']['title'] )->toBe( 'This product is read-only' )
        ->and( $props['panelTypes'] )->not->toContain( 'subscription' )
        ->and( $props['panels'] )->toBe( [] );

    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), $props['form'] )->assertForbidden();
} );

it( 'replaces gallery images and keeps their order', function (): void {
    $product = formProduct( [ 'images' => [ [ 'image_url' => 'https://e.test/1.jpg' ], [ 'image_url' => 'https://e.test/2.jpg' ] ] ] );
    $gallery = productFormPage( $product )['form']['gallery'];

    saveProductForm( $product, [ 'gallery' => [
        $gallery[1],
        [ 'uid' => 'n1', 'id' => null, 'media_id' => null, 'image_url' => 'https://e.test/3.jpg', 'alt_text' => '' ],
    ] ] )->assertSessionHasNoErrors();

    expect( $product->images()->pluck( 'image_url' )->all() )->toBe( [ 'https://e.test/2.jpg', 'https://e.test/3.jpg' ] );
} );

it( 'takes images from the media library', function (): void {
    ProductMedia::fake( true );
    DigitalDisks::fakeViewableMedia( [ 41, 42, 43 ] );

    try {
        $product = formProduct();

        expect( productFormPage( $product )['mediaLibrary'] )->toBeTrue();

        saveProductForm( $product, [
            'featuredMediaId' => 41,
            'gallery'         => [
                [ 'uid' => 'n1', 'id' => null, 'media_id' => 42, 'image_url' => '', 'alt_text' => 'Side' ],
                [ 'uid' => 'n2', 'id' => null, 'media_id' => 43, 'image_url' => '', 'alt_text' => '' ],
            ],
        ] )->assertSessionHasNoErrors();

        expect( $product->refresh()->featured_image_media_id )->toBe( 41 )
            ->and( $product->images()->pluck( 'media_id' )->all() )->toBe( [ 42, 43 ] )
            ->and( $product->images()->first()->alt_text )->toBe( 'Side' );
    } finally {
        DigitalDisks::fakeViewableMedia( null );
    }
} );

it( 'gives types without stock (digital) no stock row', function (): void {
    saveProductForm( null, [ 'name' => 'Ebook', 'type' => 'digital', 'panelState' => [ 'files' => [] ] ] )->assertSessionHasNoErrors();

    expect( Product::query()->sole()->type )->toBe( 'digital' )
        ->and( InventoryItem::query()->count() )->toBe( 0 );
} );

it( 'reports a missing stock reason together with the other errors', function (): void {
    $product = formProduct();

    saveProductForm( $product, [ 'name' => '', 'quantity' => 3 ] )->assertSessionHasErrors( [ 'name', 'stockReason' ] );
} );

it( 'keeps end-only and scheduled prices through an edit', function (): void {
    $product = formProduct( [ 'prices' => [
        [ 'currency' => 'USD', 'price_amount' => 1250 ],
        [ 'currency' => 'USD', 'price_amount' => 999, 'ends_at' => '2030-01-01 00:00:00' ],
    ] ] );

    saveProductForm( $product, [ 'name' => 'Renamed Mug' ] )->assertSessionHasNoErrors();

    expect( $product->prices()->count() )->toBe( 2 )
        ->and( $product->prices()->whereNotNull( 'ends_at' )->value( 'price_amount' ) )->toBe( 999 );
} );

it( 'puts engine price errors on the row they came from', function (): void {
    $scheduled = static fn ( int $amount ): array => [ 'currency' => 'USD', 'price_amount' => $amount, 'compare_at_amount' => null, 'cost_amount' => null, 'starts_at' => '', 'ends_at' => '2030-01-01T00:00', 'scheduled' => true ];

    saveProductForm( null, [ 'name' => 'Shirt', 'prices.0.price_amount' => 100, 'prices.2' => $scheduled( 90 ), 'prices.3' => $scheduled( 80 ) ] )
        ->assertSessionHasErrors( 'prices.3.currency' )
        ->assertSessionDoesntHaveErrors( 'prices.1.currency' );
} );

it( 'ignores another product\'s gallery ids', function (): void {
    $other   = formProduct( [ 'name' => 'Other', 'sku' => 'OTHER', 'images' => [ [ 'image_url' => 'https://e.test/other.jpg' ] ] ] );
    $product = formProduct();
    $foreign = $other->images()->first();

    saveProductForm( $product, [ 'gallery' => [ [ 'uid' => 'x', 'id' => $foreign->id, 'media_id' => null, 'image_url' => 'https://e.test/mine.jpg', 'alt_text' => '' ] ] ] )
        ->assertSessionHasNoErrors();

    expect( $foreign->refresh()->image_url )->toBe( 'https://e.test/other.jpg' )
        ->and( $product->images()->pluck( 'image_url' )->all() )->toBe( [ 'https://e.test/mine.jpg' ] );
} );

it( 'does not change stock without inventory.adjust', function (): void {
    $product = formProduct();

    Gate::define( 'ecommerce.inventory.adjust', static fn (): bool => false );

    expect( productFormPage( $product )['canAdjustStock'] )->toBeFalse();

    saveProductForm( $product, [ 'quantity' => 99, 'allowBackorder' => true, 'lowStockThreshold' => 3 ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product ) )
        ->quantity_on_hand->toBe( 10 )
        ->allow_backorder->toBeFalse()
        ->low_stock_threshold->toBeNull();
} );

it( 'gives a new product no opening stock without inventory.adjust', function (): void {
    Gate::define( 'ecommerce.inventory.adjust', static fn (): bool => false );

    saveProductForm( null, [ 'name' => 'Mug', 'quantity' => 25 ] )->assertSessionHasNoErrors();

    expect( InventoryItem::query()->sum( 'quantity_on_hand' ) )->toBe( 0 );
} );

it( 'does not ask for a stock reason while inventory tracking is off', function (): void {
    $product = formProduct();

    saveProductForm( $product, [ 'quantity' => 3, 'trackInventory' => false ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $product ) )
        ->quantity_on_hand->toBe( 10 )
        ->track_inventory->toBeFalse();
} );

it( 'creates new tags only for a user who may create them, as on the Tags screen', function (): void {
    $product = formProduct();
    app( ProductTagService::class )->findOrCreate( 'Summer' );

    Gate::define( 'ecommerce.product.create', static fn (): bool => false );

    saveProductForm( $product, [ 'tagNames' => [ 'summer' ] ] )->assertSessionHasNoErrors();
    saveProductForm( $product, [ 'tagNames' => [ 'Summer', 'Winter' ] ] )->assertSessionHasErrors( 'tagNames' );

    expect( ProductTag::query()->where( 'slug', 'winter' )->exists() )->toBeFalse()
        ->and( $product->refresh()->tags->pluck( 'slug' )->all() )->toBe( [ 'summer' ] );
} );

it( 'refuses media items the user may not view, but keeps ones already on the product', function (): void {
    DigitalDisks::fakeViewableMedia( [] );

    try {
        $product = formProduct( [ 'featured_image_media_id' => 5 ] );

        saveProductForm( $product )->assertSessionHasNoErrors();

        saveProductForm( $product, [
            'featuredMediaId' => 6,
            'gallery'         => [ [ 'uid' => 'x', 'id' => null, 'media_id' => 7, 'image_url' => '', 'alt_text' => 'Side' ] ],
        ] )->assertSessionHasErrors( [ 'featuredMediaId', 'gallery.0.media_id' ] );

        expect( $product->refresh()->featured_image_media_id )->toBe( 5 );
    } finally {
        DigitalDisks::fakeViewableMedia( null );
    }
} );

it( 'links products both ways in the order given and lists them back', function (): void {
    $product = formProduct();
    $first   = formProduct( [ 'name' => 'Saucer', 'sku' => 'SAUCER' ] );
    $second  = formProduct( [ 'name' => 'Spoon', 'sku' => 'SPOON' ] );

    saveProductForm( $product, [ 'relations.cross_sell' => [ $second->id, $first->id ] ] )->assertSessionHasNoErrors();

    $lists = collect( productFormPage( $product )['relationLists'] )->keyBy( 'type' );

    expect( $product->productRelations()->where( 'type', 'cross_sell' )->orderBy( 'position' )->pluck( 'related_product_id' )->all() )->toBe( [ $second->id, $first->id ] )
        ->and( array_column( $lists['cross_sell']['products'], 'name' ) )->toBe( [ 'Spoon', 'Saucer' ] )
        ->and( $lists['cross_sell']['label'] )->toBe( 'Cross-sells' );
} );

it( 'refuses unknown relation types, duplicates and self links', function ( array $relations, string $field ): void {
    $product = formProduct();
    $other   = formProduct( [ 'name' => 'Saucer', 'sku' => 'SAUCER' ] );

    $relations = array_map( static fn ( array $ids ): array => array_map( static fn ( string $id ): int => 'self' === $id ? $product->id : $other->id, $ids ), $relations );

    saveProductForm( $product, [ 'relations' => $relations ] )->assertSessionHasErrors( $field );
} )->with( [
    'unknown type' => [ [ 'nope' => [ 'other' ] ], 'relations' ],
    'duplicate'    => [ [ 'related' => [ 'other', 'other' ] ], 'relations.related.0' ],
    'itself'       => [ [ 'related' => [ 'self' ] ], 'relations.related.0' ],
] );

it( 'saves and loads the featured flag and catalog position', function (): void {
    $product = app( ProductService::class )->create( [ 'type' => 'simple', 'name' => 'Mug' ] );

    expect( productFormPage( $product )['form'] )->toMatchArray( [ 'isFeatured' => false, 'catalogPosition' => 0 ] );

    saveProductForm( $product, [ 'isFeatured' => true, 'catalogPosition' => '7' ] )->assertSessionHasNoErrors();

    expect( $product->refresh() )->is_featured->toBeTrue()->position->toBe( 7 )
        ->and( productFormPage( $product )['form'] )->toMatchArray( [ 'isFeatured' => true, 'catalogPosition' => 7 ] );
} );

it( 'rejects an out-of-range catalog position on the organization tab', function ( mixed $position ): void {
    $product = app( ProductService::class )->create( [ 'type' => 'simple', 'name' => 'Mug' ] );

    saveProductForm( $product, [ 'catalogPosition' => $position ] )->assertSessionHasErrors( 'catalogPosition' );

    expect( ProductForm::tabFor( 'catalogPosition' ) )->toBe( 'organization' );
} )->with( [ 'negative' => [ -1 ], 'too big' => [ 4294967296 ], 'not a number' => [ 'first' ] ] );

it( 'caps each linked-products list', function (): void {
    $product = formProduct();
    $ids     = Product::factory()->count( ProductForm::MAX_RELATIONS + 1 )->create()->pluck( 'id' )->map( static fn ( $id ): int => (int) $id )->all();

    saveProductForm( $product, [ 'relations.related' => $ids ] )->assertSessionHasErrors( 'relations.related' );
} );

it( 'saves relations on a new product, and leaves a product out of its own picker', function (): void {
    $cups = formProduct( [ 'name' => 'Cups', 'sku' => 'CUPS' ] );

    saveProductForm( null, [ 'name' => 'Milk Frother', 'relations.related' => [ $cups->id ] ] )->assertSessionHasNoErrors();

    $frother = Product::query()->where( 'name', 'Milk Frother' )->sole();

    expect( $frother->productRelations()->where( 'type', 'related' )->pluck( 'related_product_id' )->all() )->toBe( [ $cups->id ] )
        ->and( array_column( productFormPage( $frother )['productPicker']['options'], 'value' ) )->not->toContain( $frother->id )->toContain( $cups->id );
} );

it( 'refuses a relations change from a user who can only view the product', function (): void {
    $product = formProduct();
    $other   = formProduct( [ 'name' => 'Grinder', 'sku' => 'GRINDER' ] );

    app( ProductService::class )->syncProductRelations( $product, 'upsell', [ $other->id ] );
    Gate::define( 'ecommerce.product.update', static fn (): bool => false );

    $props = productFormPage( $product );

    expect( $props['canWrite'] )->toBeFalse()
        ->and( collect( $props['relationLists'] )->firstWhere( 'type', 'upsell' )['products'][0]['name'] )->toBe( 'Grinder' );

    $this->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), [ ...$props['form'], 'relations' => [ 'upsell' => [] ] ] )->assertForbidden();

    expect( $product->productRelations()->count() )->toBe( 1 );
} );

it( 'puts every validated field on its tab', function ( string $field, string $tab ): void {
    expect( ProductForm::tabFor( $field ) )->toBe( $tab );
} )->with( [
    'name'             => [ 'name', 'general' ],
    'published at'     => [ 'publishedAt', 'general' ],
    'scheduled start'  => [ 'prices.1.starts_at', 'pricing' ],
    'stock reason'     => [ 'stockReason', 'inventory' ],
    'dimension unit'   => [ 'dimUnit', 'shipping' ],
    'tax class'        => [ 'taxClassKey', 'tax' ],
    'tags'             => [ 'tagNames', 'organization' ],
    'linked product'   => [ 'relations.0.related_id', 'linked' ],
    'gallery alt text' => [ 'gallery.2.alt_text', 'media' ],
    'type panel'       => [ 'panelState.variants.0.sku', 'panel' ],
] );

it( 'sends a product service error to the field and tab it belongs to', function ( string $serviceField, string $formField, string $tab ): void {
    $mapped = ProductForm::formField( $serviceField );

    expect( $mapped )->toBe( $formField )
        ->and( ProductForm::tabFor( $mapped ) )->toBe( $tab );
} )->with( [
    'short description' => [ 'short_description', 'shortDescription', 'general' ],
    'publish date'      => [ 'published_at', 'publishedAt', 'general' ],
    'barcode'           => [ 'barcode', 'barcode', 'inventory' ],
    'stock quantity'    => [ 'inventory.quantity', 'quantity', 'inventory' ],
    'backorders'        => [ 'inventory.allow_backorder', 'allowBackorder', 'inventory' ],
    'weight'            => [ 'weight', 'weight', 'shipping' ],
    'dimension unit'    => [ 'dim_unit', 'dimUnit', 'shipping' ],
    'taxable'           => [ 'is_taxable', 'isTaxable', 'tax' ],
    'featured media'    => [ 'featured_image_media_id', 'featuredMediaId', 'media' ],
    'gallery image'     => [ 'images.1.alt_text', 'gallery.1.alt_text', 'media' ],
    'unknown field'     => [ 'something_new', 'name', 'general' ],
] );

it( 'lists the tabs with errors in tab order', function (): void {
    expect( ProductForm::errorTabs( [ 'prices.0.price_amount', 'name', 'panelState.files', 'prices.1.cost_amount' ] ) )->toBe( [ 'general', 'pricing', 'panel' ] );
} );

it( 'says when a saved product was last saved', function (): void {
    $this->freezeTime();
    $product = formProduct();
    $product->forceFill( [ 'updated_at' => now()->subHours( 3 ) ] )->saveQuietly();

    expect( productFormPage( $product )['product']['savedAt'] )->toBe( 'Saved 3 hours ago' );
} );

it( 'translates its strings', function (): void {
    app( 'translator' )->addLines( [ '*.New product' => 'Nuevo producto', '*.Pricing' => 'Precios' ], 'es', '*' );
    app()->setLocale( 'es' );

    $props = productFormPage();

    expect( $props['title'] )->toBe( 'Nuevo producto' )->and( $props['tabLabels']['pricing'] )->toBe( 'Precios' );
} );
