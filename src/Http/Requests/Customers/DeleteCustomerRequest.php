<?php

/**
 * Delete customer request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

/**
 * Deletes and anonymizes a customer: `confirmation` (the customer's email,
 * typed back) and the one-time `token`. Needs `delete` on the customer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DeleteCustomerRequest extends CustomerRequest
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
            'confirmation' => [ 'required', 'string', 'max:255' ],
            'token'        => [ 'required', 'string' ],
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
        return [ 'confirmation' => __( 'email' ) ];
    }

    /**
     * Whether the typed email matches the customer's, ignoring case and
     * surrounding spaces.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function confirmationMatches(): bool
    {
        $typed = mb_strtolower( trim( (string) $this->validated( 'confirmation' ) ) );

        return '' !== $typed && $typed === mb_strtolower( trim( (string) $this->customer()->email ) );
    }

    /**
     * Needs `delete` on the customer.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'delete';
    }
}
