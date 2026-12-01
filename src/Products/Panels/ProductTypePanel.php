<?php

/**
 * Product-type panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Products\Panels;

use ArtisanPackUI\Ecommerce\Models\Product;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The server half of a product form's type panel (spec §7.2), the Inertia
 * counterpart of ecommerce-admin-livewire's `Products\Panels\ProductTypePanel`.
 *
 * The panel's state lives on the client, inside the product form: the page
 * sends {@see self::initialState()} as the form's `panelState`, the panel's
 * client component (registered in `@artisanpack-ui/ecommerce-admin-core`'s
 * `productTypePanels` registry under the panel's component key) edits it,
 * and the form posts it back with the product. The product save validates it
 * with {@see self::rules()} (errors come back under `panelState.*`) and,
 * inside the save's transaction, writes it with {@see self::save()}. A
 * {@see \ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException} from
 * `save()` rolls the whole product back, its fields reported under
 * `panelState.*`.
 *
 * {@see self::props()} adds whatever else the client needs to draw the
 * panel: options, previews, limits.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class ProductTypePanel
{
    /**
     * The panel state for a product, or for a new product (null).
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product, or null when creating.
     *
     * @return array<string, mixed>
     */
    abstract public static function initialState( ?Product $product ): array;

    /**
     * Validation rules for the panel state (keys relative to the state).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    The submitted state.
     * @param  Product|null          $product  The product, or null when creating.
     *
     * @return array<string, mixed>
     */
    abstract public static function rules( array $state, ?Product $product ): array;

    /**
     * Writes the panel state after the product itself is saved.
     *
     * @since 1.0.0
     *
     * @param  Product               $product  The saved product.
     * @param  array<string, mixed>  $state    The validated state.
     *
     * @return void
     */
    abstract public static function save( Product $product, array $state ): void;

    /**
     * Validation attribute names for the panel's fields.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function validationAttributes(): array
    {
        return [];
    }

    /**
     * The panel's tab label.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function label(): string
    {
        return __( 'Type settings' );
    }

    /**
     * Each saved row's stock the page opened with, by id, for a panel that
     * keeps stock of its own (variants). The product form's stock token is
     * signed over these, so a client can't choose the quantity a stock
     * change is measured from.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The panel state.
     *
     * @return array<int, int>
     */
    public static function loadedStock( array $state ): array
    {
        return [];
    }

    /**
     * Whether the submitted state changes stock the panel keeps (a save
     * that does spends the product form's stock token).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The submitted state.
     *
     * @return bool
     */
    public static function changesStock( array $state ): bool
    {
        return false;
    }

    /**
     * Extra props the client component needs.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     * @param  array<string, mixed>  $state    The panel state the page sends.
     *
     * @return array<string, mixed>
     */
    public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
    {
        return [];
    }
}
