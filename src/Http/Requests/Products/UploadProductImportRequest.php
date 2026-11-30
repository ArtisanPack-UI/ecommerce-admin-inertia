<?php

/**
 * Upload product import request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products\ProductImportPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;

/**
 * Validates a product import's CSV upload (`POST products/import`, a
 * multipart Inertia post): a `.csv` or `.txt` file of at most
 * {@see ProductImportPresenter::MAX_UPLOAD_KB} kilobytes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UploadProductImportRequest extends ProductImportRequest
{
    /**
     * The rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'csv' => [ 'required', 'file', 'mimes:' . implode( ',', Csv::MIMES ), 'max:' . ProductImportPresenter::MAX_UPLOAD_KB ],
        ];
    }

    /**
     * The attribute names.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ 'csv' => __( 'CSV file' ) ];
    }
}
