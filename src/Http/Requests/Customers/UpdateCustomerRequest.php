<?php

/**
 * Update customer request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

/**
 * The Contact card's form: `first_name`, `last_name`, `phone` (trimmed) and
 * `accepts_marketing`. Needs `update` on the customer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateCustomerRequest extends CustomerRequest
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
            'first_name'        => [ 'nullable', 'string', 'max:120' ],
            'last_name'         => [ 'nullable', 'string', 'max:120' ],
            'phone'             => [ 'nullable', 'string', 'max:50', 'regex:/^[0-9+().\\-\\s\\/x]*$/i' ],
            'accepts_marketing' => [ 'boolean' ],
        ];
    }

    /**
     * The validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [ 'phone.regex' => __( 'Use only digits, spaces, and + ( ) . - / x in the phone number.' ) ];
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
        return [
            'first_name'        => __( 'first name' ),
            'last_name'         => __( 'last name' ),
            'phone'             => __( 'phone' ),
            'accepts_marketing' => __( 'marketing consent' ),
        ];
    }

    /**
     * Trims the text fields.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->trimInputs( [ 'first_name', 'last_name', 'phone' ] );
    }
}
