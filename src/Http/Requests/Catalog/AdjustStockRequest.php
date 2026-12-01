<?php

/**
 * Request to adjust a stock row.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\EcommerceAdminInertia\Inventory\BulkStockAdjustment;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use Illuminate\Validation\Rule;

/**
 * Adjusts a stock row: `mode` (`delta` adds or removes units, `set` sets
 * the count), `quantity`, a `reason` for the stock history, and the
 * dialog's `token`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class AdjustStockRequest extends InventoryItemRequest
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
        $max = BulkStockAdjustment::MAX_ADJUST;

        return [
            'mode'     => [ 'required', Rule::in( StockLevels::MODES ) ],
            'quantity' => [ 'required', 'integer', 'between:-' . $max . ',' . $max, 'set' === $this->input( 'mode' ) ? 'min:0' : 'not_in:0' ],
            'reason'   => [ 'required', 'string', 'max:255' ],
            'token'    => [ 'required', 'string' ],
        ];
    }

    /**
     * The custom messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [ 'quantity.not_in' => __( 'Enter a number of units other than 0.' ) ];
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
        return [
            'mode'     => __( 'adjustment type' ),
            'quantity' => __( 'quantity' ),
            'reason'   => __( 'reason' ),
        ];
    }
}
