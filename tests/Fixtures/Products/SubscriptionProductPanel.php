<?php

/**
 * A satellite's product-type panel, for tests.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace Tests\Fixtures\Products;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * A subscription type's panel: how often it bills.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SubscriptionProductPanel extends ProductTypePanel
{
    /**
     * @since 1.0.0
     *
     * @return string
     */
    public static function label(): string
    {
        return 'Subscription';
    }

    /**
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product.
     *
     * @return array<string, mixed>
     */
    public static function initialState( ?Product $product ): array
    {
        return [ 'interval' => (string) ( $product?->meta['interval'] ?? 'month' ) ];
    }

    /**
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    The state.
     * @param  Product|null          $product  The product.
     *
     * @return array<string, mixed>
     */
    public static function rules( array $state, ?Product $product ): array
    {
        return [ 'interval' => [ 'required', 'in:week,month,year' ] ];
    }

    /**
     * @since 1.0.0
     *
     * @param  Product               $product  The product.
     * @param  array<string, mixed>  $state    The state.
     *
     * @return void
     */
    public static function save( Product $product, array $state ): void
    {
        $product->forceFill( [ 'meta' => [ 'interval' => $state['interval'] ] + (array) $product->meta ] )->save();
    }

    /**
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product.
     * @param  Authenticatable|null  $user     The user.
     * @param  array<string, mixed>  $state    The state.
     *
     * @return array<string, mixed>
     */
    public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
    {
        return [ 'intervals' => [ 'week', 'month', 'year' ] ];
    }
}
