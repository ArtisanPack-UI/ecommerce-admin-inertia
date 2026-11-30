<?php

/**
 * Request to create or update a shipping zone.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Shipping;

use ArtisanPackUI\Ecommerce\Models\ShippingZone;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Creates or updates a zone: `name`, `country_codes` (ISO 3166-1 alpha-2),
 * `region_codes` and `postal_patterns` (comma- or line-separated text),
 * `priority` and `is_active`.
 *
 * Updating needs `update` on the zone; creating, or updating one that was
 * deleted meanwhile, needs `create`. Country codes are trimmed, upper-cased
 * and de-duplicated before validation; regions must be ISO 3166-2 codes
 * (with or without the country, like `CA`, `NSW` or `US-CA`) of at most 10
 * characters, postal patterns at most 60.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveShippingZoneRequest extends FormRequest
{
    /**
     * Longest region code and postal pattern.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    public const MAX_LENGTHS = [
        'region_codes'    => 10,
        'postal_patterns' => 60,
    ];

    /**
     * Splits comma- or line-separated text into trimmed, unique entries.
     *
     * @since 1.0.0
     *
     * @param  mixed  $text       Input.
     * @param  bool   $uppercase  Uppercase each entry.
     *
     * @return array<int, string>
     */
    public static function splitList( mixed $text, bool $uppercase ): array
    {
        $values = array_map( 'trim', preg_split( '/[\r\n,]+/', is_string( $text ) ? $text : '' ) ?: [] );
        $values = array_values( array_unique( array_filter( $values, static fn ( string $value ): bool => '' !== $value ) ) );

        return $uppercase ? array_values( array_unique( array_map( 'strtoupper', $values ) ) ) : $values;
    }

    /**
     * The zone being updated, or null for a new one or a deleted one.
     *
     * @since 1.0.0
     *
     * @return ShippingZone|null
     */
    public function zone(): ?ShippingZone
    {
        $id = $this->route( 'zone' );

        return null === $id ? null : ShippingZone::query()->find( (int) $id );
    }

    /**
     * Whether the user may save the zone.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $zone = $this->zone();
        $gate = Gate::forUser( $this->user() );

        return null === $zone ? $gate->allows( 'create', ShippingZone::class ) : $gate->allows( 'update', $zone );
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
            'name'            => [ 'required', 'string', 'max:255' ],
            'country_codes'   => [ 'required', 'array', 'min:1' ],
            'country_codes.*' => [ 'string', 'size:2', Rule::in( Countries::CODES ) ],
            'region_codes'    => [ 'nullable', 'string', 'max:5000' ],
            'postal_patterns' => [ 'nullable', 'string', 'max:5000' ],
            'priority'        => [ 'required', 'integer', 'between:-1000000,1000000' ],
            'is_active'       => [ 'boolean' ],
        ];
    }

    /**
     * Checks each region code and postal pattern.
     *
     * @since 1.0.0
     *
     * @param  Validator  $validator  The validator.
     *
     * @return void
     */
    public function withValidator( Validator $validator ): void
    {
        $validator->after( function ( Validator $validator ): void {
            foreach ( self::MAX_LENGTHS as $field => $max ) {
                foreach ( self::splitList( $this->input( $field ), 'region_codes' === $field ) as $value ) {
                    if ( mb_strlen( $value ) > $max ) {
                        $validator->errors()->add( $field, __( 'Each entry may be at most :max characters.', [ 'max' => $max ] ) );

                        break;
                    }

                    if ( 'region_codes' === $field && 1 !== preg_match( '/^(?:[A-Z]{2}-)?[A-Z0-9]{1,10}$/D', $value ) ) {
                        $validator->errors()->add( 'region_codes', __( 'Use region codes made of letters and digits, like CA, NSW or US-CA.' ) );

                        break;
                    }
                }
            }
        } );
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
            'name'            => __( 'name' ),
            'country_codes'   => __( 'countries' ),
            'country_codes.*' => __( 'country' ),
            'priority'        => __( 'priority' ),
        ];
    }

    /**
     * The zone attributes to write.
     *
     * @since 1.0.0
     *
     * @return array{name: string, country_codes: array<int, string>, region_codes: array<int, string>|null, postal_patterns: array<int, string>|null, priority: int, is_active: bool}
     */
    public function zoneAttributes(): array
    {
        $regions  = self::splitList( $this->input( 'region_codes' ), true );
        $patterns = self::splitList( $this->input( 'postal_patterns' ), false );

        return [
            'name'            => trim( (string) $this->validated( 'name' ) ),
            'country_codes'   => array_values( (array) $this->validated( 'country_codes' ) ),
            'region_codes'    => [] === $regions ? null : $regions,
            'postal_patterns' => [] === $patterns ? null : $patterns,
            'priority'        => (int) $this->validated( 'priority' ),
            'is_active'       => $this->boolean( 'is_active' ),
        ];
    }

    /**
     * Normalizes the country codes before validation.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $codes = $this->input( 'country_codes' );

        if ( is_array( $codes ) ) {
            $this->merge( [
                'country_codes' => array_values( array_unique( array_map(
                    static fn ( mixed $code ): string => strtoupper( trim( (string) $code ) ),
                    array_filter( $codes, static fn ( mixed $code ): bool => is_scalar( $code ) && '' !== trim( (string) $code ) ),
                ) ) ),
            ] );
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
