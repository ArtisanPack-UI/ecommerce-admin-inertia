<?php

/**
 * Product type warning presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\Product;

/**
 * The warning a product page shows when the product's type comes from a
 * plugin that is no longer installed: the product is read-only and can't be
 * bought until it is reinstalled (ecommerce-admin-livewire's
 * `ProductTypeWarning`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ProductTypeWarningPresenter
{
    /**
     * The warning (typed as `ProductTypeWarningProps` in `-core`), or null
     * when the product's type is installed.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array{type: string, title: string, description: string}|null
     */
    public static function present( Product $product ): ?array
    {
        if ( ! $product->typeIsMissing() ) {
            return null;
        }

        $type = (string) $product->getAttribute( 'type' );

        return [
            'type'        => $type,
            'title'       => __( 'This product is read-only' ),
            'description' => __( 'Its type, “:type”, is provided by a plugin that is no longer installed, so it can’t be edited or bought until you reinstall it. Existing orders and stock aren’t affected.', [ 'type' => $type ] ),
        ];
    }
}
