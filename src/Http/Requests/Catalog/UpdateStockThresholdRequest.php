<?php

/**
 * Request to change a stock row's low-stock threshold.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

/**
 * Changes a stock row's low-stock `threshold`; empty clears it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateStockThresholdRequest extends InventoryItemRequest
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
        return [ 'threshold' => [ 'nullable', 'integer', 'min:0', 'max:1000000' ] ];
    }

    /**
     * The field names in messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ 'threshold' => __( 'low-stock threshold' ) ];
    }
}
