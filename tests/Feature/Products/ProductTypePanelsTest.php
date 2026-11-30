<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\ProductTypes\SimpleProductType;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ChildrenPanel;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\DigitalPanel;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\VariablePanel;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\Products\SubscriptionProductPanel;
use Tests\Fixtures\User;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    config()->set( 'auth.providers.users.model', User::class );
    config()->set( 'artisanpack.ecommerce.base_currency', 'USD' );
    config()->set( 'artisanpack.ecommerce.currency.rates', [ 'USD' => [ 'EUR' => 92_500_000 ] ] );
    config()->set( 'artisanpack.ecommerce.currency.enabled', [ 'EUR' ] );
    config()->set( 'artisanpack.ecommerce.features.scout', false );
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create', 'product.update', 'inventory.adjust' ] );
    ProductMedia::fake( false );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    ProductMedia::fake( null );
} );

/**
 * Registers a satellite product type the engine knows nothing else about.
 */
function registerSubscriptionProductType(): void
{
    $registry = app( ProductTypeRegistry::class );

    if ( ! $registry->has( 'subscription' ) ) {
        $registry->register( 'subscription', new class extends SimpleProductType {
            public function key(): string
            {
                return 'subscription';
            }

            public function label(): string
            {
                return 'Subscription';
            }
        } );
    }
}

/**
 * Panel attributes for a T-shirt: sizes × colours.
 *
 * @param  array<int, string>  $sizes
 * @param  array<int, string>  $colours
 *
 * @return array<int, array<string, mixed>>
 */
function panelTeeAttributes( array $sizes = [ 'S', 'M', 'L', 'XL' ], array $colours = [ 'Red', 'Blue', 'Green' ] ): array
{
    $values = static fn ( string $prefix, array $labels ): array => array_map(
        static fn ( string $label, int $i ): array => [ 'uid' => "{$prefix}{$i}", 'id' => null, 'value' => null, 'label' => $label, 'swatch' => '' ],
        $labels,
        array_keys( $labels ),
    );

    return [
        [ 'uid' => 'size', 'id' => null, 'key' => '', 'label' => 'Size', 'is_variation' => true, 'values' => $values( 's', $sizes ) ],
        [ 'uid' => 'colour', 'id' => null, 'key' => '', 'label' => 'Colour', 'is_variation' => true, 'values' => $values( 'c', $colours ) ],
    ];
}

/**
 * One new variant row per combination of the attributes' values, as the
 * client's generator makes them (the first attribute varies slowest).
 *
 * @param  array<int, array<string, mixed>>  $attributes
 *
 * @return array<int, array<string, mixed>>
 */
function panelTeeVariants( array $attributes ): array
{
    $combinations = [ [] ];

    foreach ( $attributes as $attribute ) {
        $next = [];

        foreach ( $combinations as $combination ) {
            foreach ( $attribute['values'] as $value ) {
                $next[] = $combination + [ $attribute['uid'] => [ $value['uid'], $value['label'] ] ];
            }
        }

        $combinations = $next;
    }

    return array_map( static fn ( array $combination ): array => [
        'id'             => null,
        'name'           => implode( ' / ', array_column( $combination, 1 ) ),
        'sku'            => '',
        'options'        => array_map( static fn ( array $pair ): string => $pair[0], $combination ),
        'prices'         => [ 'USD' => null, 'EUR' => null ],
        'stock'          => 0,
        'stock_loaded'   => null,
        'image_media_id' => null,
        'image_url'      => '',
    ], $combinations );
}

it( 'registers the core panels with their client components', function (): void {
    $registry = app( ProductTypePanelRegistry::class );

    expect( $registry->has( 'simple' ) )->toBeTrue()
        ->and( $registry->panelClass( 'simple' ) )->toBeNull()
        ->and( $registry->component( 'simple' ) )->toBeNull()
        ->and( $registry->panelClass( 'variable' ) )->toBe( VariablePanel::class )
        ->and( $registry->panelClass( 'digital' ) )->toBe( DigitalPanel::class )
        ->and( $registry->panelClass( 'grouped' ) )->toBe( ChildrenPanel::class )
        ->and( $registry->panelClass( 'bundled' ) )->toBe( ChildrenPanel::class )
        ->and( $registry->component( 'bundled' ) )->toBe( 'children' )
        ->and( $registry->component( 'variable' ) )->toBe( 'variable' )
        ->and( $registry->has( 'subscription' ) )->toBeFalse();
} );

it( 'refuses a panel that does not extend ProductTypePanel, or an empty type', function (): void {
    $registry = app( ProductTypePanelRegistry::class );

    expect( fn () => $registry->register( 'broken', stdClass::class ) )->toThrow( InvalidArgumentException::class, 'must extend ' . ProductTypePanel::class )
        ->and( fn () => $registry->register( ' ', null ) )->toThrow( InvalidArgumentException::class );

    $registry->register( 'subscription', SubscriptionProductPanel::class );

    expect( $registry->component( 'subscription' ) )->toBe( 'subscription' );

    $registry->forget( 'subscription' );

    expect( $registry->has( 'subscription' ) )->toBeFalse();
} );

it( 'sends no panel for a type without a registered one, so the form shows its notice', function (): void {
    registerSubscriptionProductType();
    $product = Product::factory()->create( [ 'type' => 'subscription' ] );

    $props = productFormPage( $product );

    expect( $props['panels'] )->toBe( [] )
        ->and( $props['panelTypes'] )->not->toContain( 'subscription' )
        ->and( $props['readOnly'] )->toBeFalse();
} );

it( 'sends, validates, and saves a satellite\'s panel with the product', function (): void {
    registerSubscriptionProductType();
    app( ProductTypePanelRegistry::class )->register( 'subscription', SubscriptionProductPanel::class );

    $panel = productFormPage()['panels']['subscription'];

    expect( $panel )->toBe( [
        'type'      => 'subscription',
        'component' => 'subscription',
        'label'     => 'Subscription',
        'state'     => [ 'interval' => 'month' ],
        'props'     => [ 'intervals' => [ 'week', 'month', 'year' ] ],
    ] );

    saveProductForm( null, [ 'name' => 'Coffee Club', 'type' => 'subscription', 'panelState' => [ 'interval' => 'fortnight' ] ] )
        ->assertSessionHasErrors( 'panelState.interval' );

    expect( Product::query()->count() )->toBe( 0 );

    saveProductForm( null, [ 'name' => 'Coffee Club', 'type' => 'subscription', 'panelState' => [ 'interval' => 'week' ] ] )
        ->assertSessionHasNoErrors();

    $product = Product::query()->sole();

    expect( $product->meta['interval'] )->toBe( 'week' )
        ->and( productFormPage( $product )['tabLabels']['panel'] )->toBe( 'Subscription' );
} );

it( 'sends the variable panel\'s state and props, and is denied without the ability', function (): void {
    $product = Product::factory()->variable()->create();

    $panel = productFormPage( $product )['panels']['variable'];

    expect( $panel['state'] )->toBe( [ 'attributes' => [], 'variants' => [], 'stock_reason' => '' ] )
        ->and( $panel['props'] )->toMatchArray( [
            'currencies'     => [ 'USD', 'EUR' ],
            'baseCurrency'   => 'USD',
            'maxVariants'    => VariablePanel::MAX_VARIANTS,
            'confirmAbove'   => 50,
            'canAdjustStock' => true,
            'mediaLibrary'   => false,
        ] );

    Gate::define( 'ecommerce.product.view', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $product->id ] ) )->assertForbidden();
} );

it( 'accepts colour and image swatches but not CSS', function ( string $swatch, bool $valid ): void {
    $attributes                           = panelTeeAttributes( [ 'S' ], [ 'Red' ] );
    $attributes[1]['values'][0]['swatch'] = $swatch;

    $response = saveProductForm( null, [ 'name' => 'Tee', 'type' => 'variable', 'panelState' => [ 'attributes' => $attributes, 'variants' => [], 'stock_reason' => '' ] ] );

    $valid
        ? $response->assertSessionDoesntHaveErrors( 'panelState.attributes.1.values.0.swatch' )
        : $response->assertSessionHasErrors( 'panelState.attributes.1.values.0.swatch' );
} )->with( [
    'hex'       => [ '#ff0000', true ],
    'name'      => [ 'red', true ],
    'image ref' => [ 'swatches/red.png', true ],
    'css'       => [ 'red;background:url(x)', false ],
] );

it( 'refuses more variants than the engine allows', function (): void {
    $variants = array_fill( 0, VariablePanel::MAX_VARIANTS + 1, panelTeeVariants( panelTeeAttributes( [ 'S' ], [ 'Red' ] ) )[0] );

    saveProductForm( null, [ 'name' => 'Tee', 'type' => 'variable', 'panelState' => [ 'attributes' => [], 'variants' => $variants, 'stock_reason' => '' ] ] )
        ->assertSessionHasErrors( 'panelState.variants' );
} );

it( 'creates a variable product with attributes, variants, prices, and stock', function (): void {
    $attributes = panelTeeAttributes( [ 'S', 'XXL' ], [ 'Red' ] );
    $variants   = panelTeeVariants( $attributes );

    $variants[0]['sku']           = 'TEE-S-RED';
    $variants[0]['prices']['USD'] = 2000;
    $variants[0]['stock']         = 5;
    $variants[1]['sku']           = 'TEE-XXL-RED';
    $variants[1]['prices']['USD'] = 2400;
    $variants[1]['prices']['EUR'] = 2200;

    saveProductForm( null, [ 'name' => 'Tee', 'type' => 'variable', 'panelState' => [ 'attributes' => $attributes, 'variants' => $variants, 'stock_reason' => '' ] ] )
        ->assertSessionHasNoErrors();

    $product = Product::query()->sole();
    $xxl     = ProductVariant::query()->where( 'sku', 'TEE-XXL-RED' )->sole();

    expect( $product->type )->toBe( 'variable' )
        ->and( ProductAttribute::query()->where( 'product_id', $product->id )->orderBy( 'position' )->pluck( 'key' )->all() )->toBe( [ 'size', 'colour' ] )
        ->and( $product->variants()->orderBy( 'position' )->pluck( 'name' )->all() )->toBe( [ 'S / Red', 'XXL / Red' ] )
        ->and( $xxl->optionValues()->count() )->toBe( 2 )
        ->and( $xxl->prices()->orderBy( 'currency' )->pluck( 'price_amount', 'currency' )->all() )->toBe( [ 'EUR' => 2200, 'USD' => 2400 ] )
        ->and( app( ProductService::class )->inventoryItemFor( ProductVariant::query()->where( 'sku', 'TEE-S-RED' )->sole() )->quantity_on_hand )->toBe( 5 );
} );

it( 'loads, edits, reorders, and deletes variants of a saved product', function (): void {
    $product = app( ProductService::class )->create( [
        'type'       => 'variable',
        'name'       => 'Tee',
        'attributes' => [ [ 'label' => 'Size', 'values' => [ [ 'label' => 'S' ], [ 'label' => 'M' ], [ 'label' => 'XXL' ] ] ] ],
    ] );
    app( ProductService::class )->generateVariants( $product, [ 'prices' => [ [ 'currency' => 'USD', 'price_amount' => 1500 ] ], 'inventory' => [ 'quantity_on_hand' => 4 ] ] );

    $props = productFormPage( $product->refresh() );
    $state = $props['panels']['variable']['state'];

    expect( $props['tabLabels']['panel'] )->toBe( 'Variants' )
        ->and( $state['variants'] )->toHaveCount( 3 )
        ->and( $state['variants'][2]['name'] )->toBe( 'XXL' )
        ->and( $state['variants'][2]['prices']['USD'] )->toBe( 1500 )
        ->and( $state['variants'][2]['stock'] )->toBe( 4 );

    $state['variants'][2]['prices']['USD'] = 1800;
    $state['variants']                     = [ $state['variants'][2], $state['variants'][0] ];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $product->variants()->orderBy( 'position' )->pluck( 'name' )->all() )->toBe( [ 'XXL', 'S' ] )
        ->and( ProductVariant::query()->where( 'name', 'XXL' )->sole()->prices()->value( 'price_amount' ) )->toBe( 1800 )
        ->and( ProductVariant::query()->count() )->toBe( 2 );
} );

it( 'clears one currency of a variant and keeps its scheduled prices', function (): void {
    $service = app( ProductService::class );
    $product = $service->create( [ 'type' => 'variable', 'name' => 'Tee' ] );
    $variant = $service->createVariant( $product, [ 'sku' => 'TEE-1' ] );

    $service->upsertPrice( $variant, [ 'currency' => 'USD', 'price_amount' => 1500 ] );
    $service->upsertPrice( $variant, [ 'currency' => 'EUR', 'price_amount' => 1400 ] );
    $service->upsertPrice( $variant, [ 'currency' => 'EUR', 'price_amount' => 1000, 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeeks( 2 ) ] );

    $state                                 = VariablePanel::initialState( $product->refresh() );
    $state['variants'][0]['prices']['EUR'] = '';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    $prices = $variant->prices()->orderBy( 'currency' )->orderBy( 'price_amount' )->get();

    expect( $prices->map( static fn ( $price ): array => [ $price->currency, $price->price_amount, null !== $price->starts_at ] )->all() )
        ->toBe( [ [ 'EUR', 1000, true ], [ 'USD', 1500, false ] ] );
} );

it( 'requires a reason when a saved variant\'s stock changes', function (): void {
    $product = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Tee' ] );
    $variant = app( ProductService::class )->createVariant( $product, [ 'sku' => 'TEE-1', 'inventory' => [ 'quantity_on_hand' => 4 ] ] );

    $state                         = VariablePanel::initialState( $product );
    $state['variants'][0]['stock'] = 1;

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.stock_reason' );

    $state['stock_reason'] = 'Recount';

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $variant )->quantity_on_hand )->toBe( 1 );
} );

it( 'validates variant rows and maps engine refusals to the variant', function (): void {
    Product::factory()->create( [ 'sku' => 'TAKEN' ] );

    $attributes = panelTeeAttributes( [ 'S' ], [ 'Red' ] );
    $variants   = panelTeeVariants( $attributes );

    $duplicate                  = [ ...$variants, array_merge( $variants[0], [ 'options' => [] ] ) ];
    $duplicate[0]['sku']        = 'SAME';
    $duplicate[1]['sku']        = 'same';

    saveProductForm( null, [ 'name' => 'Tee', 'type' => 'variable', 'panelState' => [ 'attributes' => $attributes, 'variants' => $duplicate, 'stock_reason' => '' ] ] )
        ->assertSessionHasErrors( 'panelState.variants' );

    $variants[0]['sku'] = 'TAKEN';

    saveProductForm( null, [ 'name' => 'Tee', 'type' => 'variable', 'panelState' => [ 'attributes' => $attributes, 'variants' => $variants, 'stock_reason' => '' ] ] )
        ->assertSessionHasErrors( 'panelState.variants.0.sku' );

    expect( Product::query()->where( 'name', 'Tee' )->exists() )->toBeFalse();
} );

it( 'lets a removed variant\'s combination and SKU be added back in the same save', function (): void {
    $product = app( ProductService::class )->create( [
        'type'       => 'variable',
        'name'       => 'Tee',
        'attributes' => [ [ 'label' => 'Size', 'values' => [ [ 'label' => 'S' ], [ 'label' => 'M' ] ] ] ],
    ] );
    app( ProductService::class )->generateVariants( $product );
    ProductVariant::query()->where( 'name', 'M' )->update( [ 'sku' => 'TEE-M' ] );

    $state   = VariablePanel::initialState( $product->refresh() );
    $removed = $state['variants'][1];

    $state['variants'][1] = [ ...$removed, 'id' => null, 'stock_loaded' => null ];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $product->variants()->pluck( 'sku', 'name' )->all() )->toBe( [ 'S' => null, 'M' => 'TEE-M' ] )
        ->and( ProductVariant::query()->whereKey( $removed['id'] )->exists() )->toBeFalse();
} );

it( 'leaves another product\'s variants alone when their ids are sent', function (): void {
    $other   = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Cap' ] );
    $foreign = app( ProductService::class )->createVariant( $other, [ 'sku' => 'CAP-1', 'name' => 'Cap' ] );
    $product = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Tee' ] );

    $state             = VariablePanel::initialState( $product );
    $state['variants'] = [ [ 'id' => $foreign->id, 'name' => 'Hijacked', 'sku' => 'TEE-1', 'options' => [], 'prices' => [ 'USD' => null, 'EUR' => null ], 'stock' => 0, 'stock_loaded' => 0, 'image_media_id' => null, 'image_url' => '' ] ];

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( $foreign->refresh()->name )->toBe( 'Cap' )
        ->and( $foreign->product_id )->toBe( $other->id )
        ->and( $product->variants()->pluck( 'sku' )->all() )->toBe( [ 'TEE-1' ] );
} );

it( 'does not change variant stock without inventory.adjust', function (): void {
    $product = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Tee' ] );
    $variant = app( ProductService::class )->createVariant( $product, [ 'sku' => 'TEE-1', 'inventory' => [ 'quantity_on_hand' => 4 ] ] );

    Gate::define( 'ecommerce.inventory.adjust', static fn (): bool => false );

    $state                         = VariablePanel::initialState( $product );
    $state['variants'][0]['stock'] = 40;
    $state['variants'][0]['name']  = 'Renamed';

    expect( productFormPage( $product )['panels']['variable']['props']['canAdjustStock'] )->toBeFalse();

    saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

    expect( app( ProductService::class )->inventoryItemFor( $variant )->quantity_on_hand )->toBe( 4 )
        ->and( $variant->refresh()->name )->toBe( 'Renamed' );
} );

it( 'refuses a variant image the user may not view, keeping a saved one', function (): void {
    DigitalDisks::fakeViewableMedia( [] );

    try {
        $product = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Tee' ] );
        app( ProductService::class )->createVariant( $product, [ 'sku' => 'TEE-1', 'image_media_id' => 5 ] );

        $state = VariablePanel::initialState( $product );

        saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasNoErrors();

        $state['variants'][0]['image_media_id'] = 6;

        saveProductForm( $product, [ 'panelState' => $state ] )->assertSessionHasErrors( 'panelState.variants.0.image_media_id' );
    } finally {
        DigitalDisks::fakeViewableMedia( null );
    }
} );

it( 'previews saved variant images by variant id', function (): void {
    $product = app( ProductService::class )->create( [ 'type' => 'variable', 'name' => 'Tee' ] );
    $variant = app( ProductService::class )->createVariant( $product, [ 'sku' => 'TEE-1', 'meta' => [ 'image_url' => 'https://e.test/tee.jpg' ] ] );

    expect( productFormPage( $product )['panels']['variable']['props']['previews'] )->toBe( [ (string) $variant->id => 'https://e.test/tee.jpg' ] );
} );
