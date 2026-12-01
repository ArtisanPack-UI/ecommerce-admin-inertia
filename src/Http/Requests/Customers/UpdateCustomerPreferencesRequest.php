<?php

/**
 * Update customer notification preferences request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

/**
 * The preferences switches: `preferences[channel][category]` booleans. A
 * switch left out counts as off; transactional switches are ignored. Needs
 * `update` on the customer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateCustomerPreferencesRequest extends CustomerRequest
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
        return [
            'preferences'     => [ 'nullable', 'array' ],
            'preferences.*'   => [ 'array' ],
            'preferences.*.*' => [ 'boolean' ],
        ];
    }
}
