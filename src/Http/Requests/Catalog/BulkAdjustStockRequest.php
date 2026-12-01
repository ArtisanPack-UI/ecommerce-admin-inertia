<?php

/**
 * Request to check or apply a bulk stock adjustment.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\EcommerceAdminInertia\Inventory\BulkStockAdjustment;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use Illuminate\Validation\Rule;

/**
 * A bulk stock adjustment (`inventory.adjust`): the CSV `file`, the
 * default `mode` and `reason`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class BulkAdjustStockRequest extends CatalogRequest
{
    /**
     * Whether the user may adjust stock.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->viewsScreen( 'inventory' ) && $this->allows( 'inventory.adjust' );
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file'   => [ 'required', 'file', 'mimes:' . implode( ',', Csv::MIMES ), 'max:' . BulkStockAdjustment::MAX_UPLOAD_KB ],
            'mode'   => [ 'required', Rule::in( StockLevels::MODES ) ],
            'reason' => [ 'required', 'string', 'max:255' ],
        ];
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
            'file'   => __( 'CSV file' ),
            'mode'   => __( 'adjustment type' ),
            'reason' => __( 'reason' ),
        ];
    }
}
