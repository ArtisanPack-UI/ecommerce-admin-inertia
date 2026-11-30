<?php

/**
 * Address presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * Postal addresses for display and editing.
 *
 * {@see self::present()} is ecommerce-admin-livewire's `Address` component:
 * the name set apart, the lines in the country's order and the country's
 * localized name, and the phone. {@see self::form()} is its `AddressForm`:
 * the fields, the localized country list, and the region and postal-code
 * labels per country, so the client relabels them as the country changes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class AddressPresenter
{
    /**
     * Countries that write the postal code before the city.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const POSTAL_CODE_FIRST = [
        'AT', 'BE', 'CH', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'IS',
        'IT', 'LI', 'LT', 'LU', 'LV', 'MC', 'NL', 'NO', 'PL', 'PT', 'SE', 'SI', 'SK',
    ];

    /**
     * Countries that put the city, region and postal code on their own lines.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const SEPARATE_LOCALITY_LINES = [ 'GB', 'IE', 'IM', 'JE', 'GG' ];

    /**
     * The fields of an address form, in order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const FIELDS = [
        'first_name',
        'last_name',
        'company',
        'phone',
        'address1',
        'address2',
        'city',
        'region',
        'postal_code',
        'country_code',
    ];

    /**
     * An address for display (typed as `AddressProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  mixed  $address    An array, an engine `Address`, or a model.
     * @param  bool   $showPhone  Whether to include the phone.
     *
     * @return array{name: string|null, lines: array<int, string>, phone: string|null, empty: bool}
     */
    public static function present( mixed $address, bool $showPhone = true ): array
    {
        $fields = self::fields( $address );

        if ( [] === $fields ) {
            return [ 'name' => null, 'lines' => [], 'phone' => null, 'empty' => true ];
        }

        $name  = trim( ( $fields['first_name'] ?? '' ) . ' ' . ( $fields['last_name'] ?? '' ) );
        $name  = '' === $name ? null : $name;
        $lines = array_values( array_filter( [
            $fields['company'] ?? '',
            $fields['address1'] ?? '',
            $fields['address2'] ?? '',
            ...self::localityLines( $fields ),
            isset( $fields['country_code'] ) ? Countries::name( (string) $fields['country_code'] ) : '',
        ], static fn ( mixed $line ): bool => is_string( $line ) && '' !== trim( $line ) ) );

        return [
            'name'  => $name,
            'lines' => $lines,
            'phone' => $showPhone && ! empty( $fields['phone'] ) ? (string) $fields['phone'] : null,
            'empty' => null === $name && [] === $lines,
        ];
    }

    /**
     * An address form (typed as `AddressFormProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  bool  $withName  Whether to include the name, company and phone fields.
     *
     * @return array<string, mixed>
     */
    public static function form( bool $withName = true ): array
    {
        $fields = [
            'first_name'  => [ 'label' => __( 'First name' ), 'autocomplete' => 'given-name', 'required' => false, 'wide' => false ],
            'last_name'   => [ 'label' => __( 'Last name' ), 'autocomplete' => 'family-name', 'required' => false, 'wide' => false ],
            'company'     => [ 'label' => __( 'Company' ), 'autocomplete' => 'organization', 'required' => false, 'wide' => true ],
            'address1'    => [ 'label' => __( 'Address' ), 'autocomplete' => 'address-line1', 'required' => true, 'wide' => true ],
            'address2'    => [ 'label' => __( 'Apartment, suite, etc.' ), 'autocomplete' => 'address-line2', 'required' => false, 'wide' => true ],
            'city'        => [ 'label' => __( 'City' ), 'autocomplete' => 'address-level2', 'required' => true, 'wide' => false ],
            'region'      => [ 'label' => __( 'State / region' ), 'autocomplete' => 'address-level1', 'required' => false, 'wide' => false ],
            'postal_code' => [ 'label' => __( 'Postal code' ), 'autocomplete' => 'postal-code', 'required' => false, 'wide' => false ],
            'phone'       => [ 'label' => __( 'Phone' ), 'autocomplete' => 'tel', 'required' => false, 'wide' => false ],
        ];

        if ( ! $withName ) {
            unset( $fields['first_name'], $fields['last_name'], $fields['company'], $fields['phone'] );
        }

        $list = [];

        foreach ( $fields as $name => $field ) {
            $list[] = [ 'name' => $name, ...$field ];
        }

        return [
            'fields'         => $list,
            'countryLabel'   => __( 'Country' ),
            'countries'      => Countries::options(),
            'localityLabels' => self::localityLabels(),
        ];
    }

    /**
     * The region and postal-code labels by country, `*` for the rest.
     *
     * @since 1.0.0
     *
     * @return array<string, array{region: string, postal_code: string}>
     */
    public static function localityLabels(): array
    {
        return [
            'US' => [ 'region' => __( 'State' ), 'postal_code' => __( 'ZIP code' ) ],
            'CA' => [ 'region' => __( 'Province' ), 'postal_code' => __( 'Postal code' ) ],
            'AU' => [ 'region' => __( 'State' ), 'postal_code' => __( 'Postcode' ) ],
            'GB' => [ 'region' => __( 'County' ), 'postal_code' => __( 'Postcode' ) ],
            'IE' => [ 'region' => __( 'County' ), 'postal_code' => __( 'Eircode' ) ],
            '*'  => [ 'region' => __( 'State / region' ), 'postal_code' => __( 'Postal code' ) ],
        ];
    }

    /**
     * The city, region and postal code lines in the country's order.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $fields  The address fields.
     *
     * @return array<int, string>
     */
    private static function localityLines( array $fields ): array
    {
        $country = strtoupper( $fields['country_code'] ?? '' );
        $city    = $fields['city'] ?? '';
        $region  = ( $fields['region'] ?? '' ) ?: ( $fields['region_code'] ?? '' );
        $postal  = $fields['postal_code'] ?? '';

        if ( in_array( $country, self::SEPARATE_LOCALITY_LINES, true ) ) {
            return [ $city, $region, $postal ];
        }

        if ( in_array( $country, self::POSTAL_CODE_FIRST, true ) ) {
            return [ trim( $postal . ' ' . $city ), $region ];
        }

        return [ trim( implode( ' ', array_filter( [
            implode( ', ', array_filter( [ $city, $region ] ) ),
            $postal,
        ] ) ) ) ];
    }

    /**
     * The scalar fields of an address in any of its forms, trimmed.
     *
     * @since 1.0.0
     *
     * @param  mixed  $address  The address.
     *
     * @return array<string, string>
     */
    private static function fields( mixed $address ): array
    {
        $fields = match ( true ) {
            $address instanceof Arrayable                                 => $address->toArray(),
            is_object( $address ) && method_exists( $address, 'toArray' ) => (array) $address->toArray(),
            $address instanceof JsonSerializable                          => (array) $address->jsonSerialize(),
            is_array( $address )                                          => $address,
            default                                                       => [],
        };

        return array_map(
            static fn ( mixed $value ): string => is_scalar( $value ) ? trim( (string) $value ) : '',
            array_filter( $fields, static fn ( mixed $value ): bool => is_scalar( $value ) ),
        );
    }
}
