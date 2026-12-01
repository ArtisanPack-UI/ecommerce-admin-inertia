<?php

/**
 * Helpers the product tests share.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Services\ProductService;

if ( ! function_exists( 'formProduct' ) ) {
    /**
     * A product created through the engine with a USD price and stock.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $data  Overrides.
     *
     * @return Product
     */
    function formProduct( array $data = [] ): Product
    {
        return app( ProductService::class )->create( $data + [
            'type'      => 'simple',
            'name'      => 'Blue Mug',
            'sku'       => 'MUG-1',
            'status'    => 'active',
            'prices'    => [ [ 'currency' => 'USD', 'price_amount' => 1250 ] ],
            'inventory' => [ 'quantity_on_hand' => 10 ],
        ] );
    }
}

if ( ! function_exists( 'productFormPage' ) ) {
    /**
     * The product form's props: a new product's, or a product's.
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product, or null for the new-product form.
     *
     * @return array<string, mixed>
     */
    function productFormPage( ?Product $product = null ): array
    {
        $url = null === $product
            ? route( 'artisanpack.ecommerce.admin.products.create' )
            : route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $product->id ] );

        return pageProps( test()->get( $url )->assertOk() );
    }
}

if ( ! function_exists( 'saveProductForm' ) ) {
    /**
     * Saves the form: its starting values with some fields changed.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null to create one.
     * @param  array<string, mixed>  $changes  Dot-notation field => value.
     *
     * @return Illuminate\Testing\TestResponse
     */
    function saveProductForm( ?Product $product, array $changes = [] ): Illuminate\Testing\TestResponse
    {
        $values = productFormPage( $product )['form'];

        foreach ( $changes as $field => $value ) {
            data_set( $values, $field, $value );
        }

        return null === $product
            ? test()->post( route( 'artisanpack.ecommerce.admin.products.store' ), $values )
            : test()->put( route( 'artisanpack.ecommerce.admin.products.update', [ 'product' => $product->id ] ), $values );
    }
}
