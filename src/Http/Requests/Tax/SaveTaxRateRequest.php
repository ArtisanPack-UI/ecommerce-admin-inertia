<?php

/**
 * Request to create or update a tax rate.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax;

use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\Ecommerce\Support\TaxRateMath;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use ArtisanPackUI\EcommerceAdminInertia\Support\TaxRateCsv;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Creates a rate or updates one (`{rate}`): `tax_class_key`,
 * `country_code`, `region_code`, `postal_pattern`, `rate_ubps` (the percent
 * in the engine's units, so no float is involved), `label`, `is_compound`,
 * `is_shipping_taxable`, `priority` and `is_active`.
 *
 * Creating needs `create`; updating needs `update` on the rate. Updating a
 * rate deleted meanwhile needs the bare `taxRate.update` ability, and the
 * controller then says it was deleted rather than recreating it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveTaxRateRequest extends FormRequest
{
    /**
     * The rate being updated, or null for a new one or a deleted one.
     *
     * @since 1.0.0
     *
     * @return TaxRate|null
     */
    public function rate(): ?TaxRate
    {
        $id = $this->route( 'rate' );

        return null === $id ? null : TaxRate::query()->find( (int) $id );
    }

    /**
     * Whether the user may save the rate.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        if ( null === $this->route( 'rate' ) ) {
            return $gate->allows( 'create', TaxRate::class );
        }

        $rate = $this->rate();

        return null === $rate ? Authorization::allows( $this->user(), 'taxRate.update' ) : $gate->allows( 'update', $rate );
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
            'tax_class_key'       => [ 'required', 'string', Rule::exists( TaxClass::class, 'key' ) ],
            'country_code'        => [ 'required', 'string', Rule::in( Countries::CODES ) ],
            'region_code'         => [ 'nullable', 'string', 'max:10' ],
            'postal_pattern'      => [ 'nullable', 'string', 'max:60' ],
            'rate_ubps'           => [ 'required', 'integer', 'min:0', 'max:' . TaxRateMath::UNITS_PER_WHOLE ],
            'label'               => [ 'required', 'string', 'max:120' ],
            'is_compound'         => [ 'boolean' ],
            'is_shipping_taxable' => [ 'boolean' ],
            'priority'            => [ 'required', 'integer', 'between:-' . TaxRateCsv::MAX_PRIORITY . ',' . TaxRateCsv::MAX_PRIORITY ],
            'is_active'           => [ 'boolean' ],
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
        return [
            'rate_ubps.max'        => __( 'A tax rate cannot exceed 100%.' ),
            'country_code.in'      => __( 'Choose a country.' ),
            'tax_class_key.exists' => __( 'Choose a tax class.' ),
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
            'tax_class_key'       => __( 'tax class' ),
            'country_code'        => __( 'country' ),
            'region_code'         => __( 'region' ),
            'postal_pattern'      => __( 'postal pattern' ),
            'rate_ubps'           => __( 'rate' ),
            'label'               => __( 'label' ),
            'is_compound'         => __( 'compound' ),
            'is_shipping_taxable' => __( 'shipping taxable' ),
            'priority'            => __( 'priority' ),
            'is_active'           => __( 'active' ),
        ];
    }

    /**
     * The rate attributes to write.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rateAttributes(): array
    {
        $region = (string) $this->validated( 'region_code' );
        $postal = trim( (string) $this->validated( 'postal_pattern' ) );

        return [
            'tax_class_key'       => (string) $this->validated( 'tax_class_key' ),
            'country_code'        => (string) $this->validated( 'country_code' ),
            'region_code'         => '' === $region ? null : $region,
            'postal_pattern'      => '' === $postal ? null : $postal,
            'rate_ubps'           => (int) $this->validated( 'rate_ubps' ),
            'label'               => trim( (string) $this->validated( 'label' ) ),
            'is_compound'         => $this->boolean( 'is_compound' ),
            'is_shipping_taxable' => $this->boolean( 'is_shipping_taxable' ),
            'priority'            => (int) $this->validated( 'priority' ),
            'is_active'           => $this->boolean( 'is_active' ),
        ];
    }

    /**
     * Upper-cases and trims the country and region codes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        foreach ( [ 'country_code', 'region_code' ] as $field ) {
            $value = $this->input( $field );

            if ( is_string( $value ) ) {
                $this->merge( [ $field => strtoupper( trim( $value ) ) ] );
            }
        }
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
