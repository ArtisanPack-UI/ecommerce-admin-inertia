<?php

/**
 * Make default address request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

use Illuminate\Validation\Rule;

/**
 * Makes a saved address the default for `kind` (`shipping` or `billing`).
 * Needs `update` on the customer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class MakeDefaultAddressRequest extends CustomerRequest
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
        return [ 'kind' => [ 'required', 'string', Rule::in( [ 'shipping', 'billing' ] ) ] ];
    }
}
