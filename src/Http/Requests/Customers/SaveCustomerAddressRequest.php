<?php

/**
 * Save customer address request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Customers;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use Illuminate\Validation\Rule;

/**
 * A new or edited saved address: `label`, `is_default_shipping`,
 * `is_default_billing` and the {@see AddressPresenter::FIELDS}, trimmed.
 * Needs `update` on the customer.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveCustomerAddressRequest extends CustomerRequest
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
            'label'               => [ 'nullable', 'string', 'max:120' ],
            'is_default_shipping' => [ 'boolean' ],
            'is_default_billing'  => [ 'boolean' ],
            'first_name'          => [ 'nullable', 'string', 'max:120' ],
            'last_name'           => [ 'nullable', 'string', 'max:120' ],
            'company'             => [ 'nullable', 'string', 'max:120' ],
            'phone'               => [ 'nullable', 'string', 'max:50' ],
            'address1'            => [ 'required', 'string', 'max:255' ],
            'address2'            => [ 'nullable', 'string', 'max:255' ],
            'city'                => [ 'required', 'string', 'max:120' ],
            'region'              => [ 'nullable', 'string', 'max:120' ],
            'postal_code'         => [ 'nullable', 'string', 'max:20' ],
            'country_code'        => [ 'required', 'string', Rule::in( array_column( Countries::options(), 'id' ) ) ],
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
        return [
            'label'        => __( 'label' ),
            'first_name'   => __( 'first name' ),
            'last_name'    => __( 'last name' ),
            'company'      => __( 'company' ),
            'phone'        => __( 'phone' ),
            'address1'     => __( 'address' ),
            'address2'     => __( 'apartment, suite, etc.' ),
            'city'         => __( 'city' ),
            'region'       => __( 'state / region' ),
            'postal_code'  => __( 'postal code' ),
            'country_code' => __( 'country' ),
        ];
    }

    /**
     * The address as service attributes: blanks become null and the
     * country is upper-cased.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function addressAttributes(): array
    {
        $validated  = $this->validated();
        $attributes = [];

        foreach ( [ 'label', ...AddressPresenter::FIELDS ] as $field ) {
            $value = trim( (string) ( $validated[ $field ] ?? '' ) );

            $attributes[ $field ] = '' === $value ? null : ( 'country_code' === $field ? strtoupper( $value ) : $value );
        }

        $attributes['is_default_shipping'] = (bool) ( $validated['is_default_shipping'] ?? false );
        $attributes['is_default_billing']  = (bool) ( $validated['is_default_billing'] ?? false );

        return $attributes;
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
        $this->trimInputs( [ 'label', ...AddressPresenter::FIELDS ] );
    }
}
