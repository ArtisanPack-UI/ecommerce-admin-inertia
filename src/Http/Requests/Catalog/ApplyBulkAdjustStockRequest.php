<?php

/**
 * Request to apply a bulk stock adjustment.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

/**
 * Applies a checked bulk stock adjustment: the same `file`, `mode` and
 * `reason`, with the check's `token`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ApplyBulkAdjustStockRequest extends BulkAdjustStockRequest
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
        return parent::rules() + [ 'token' => [ 'required', 'string' ] ];
    }
}
