<?php

/**
 * Request to allow or stop backorders of a stock row.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

/**
 * Sets whether a stock row allows backorders (`allow_backorder`). The
 * switch sends the state it shows, so a repeated request changes nothing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateStockBackorderRequest extends InventoryItemRequest
{
    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [ 'allow_backorder' => [ 'required', 'boolean' ] ];
    }
}
