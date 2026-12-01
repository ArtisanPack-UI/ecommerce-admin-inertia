<?php

/**
 * Check product import request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products;

use ArtisanPackUI\EcommerceAdminInertia\Support\ProductCsv;
use Illuminate\Validation\Rule;

/**
 * Validates a product import's column mapping before the dry run
 * (`POST products/import/{import}/check`): `mapping` lists a column (or `''`
 * to skip) per file header, in file order.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CheckProductImportRequest extends ProductImportRequest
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
            'mapping'   => [ 'array' ],
            'mapping.*' => [ 'nullable', 'string', Rule::in( [ '', ...array_keys( ProductCsv::columns() ) ] ) ],
        ];
    }

    /**
     * The messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [ 'mapping.*.in' => __( 'Choose a column from the list.' ) ];
    }
}
