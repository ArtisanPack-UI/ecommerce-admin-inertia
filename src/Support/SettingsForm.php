<?php

/**
 * Settings form values.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\Ecommerce\Settings\SettingDefinition;
use ArtisanPackUI\Ecommerce\Settings\SettingsRepository;
use Illuminate\Support\Facades\Log;

/**
 * Turns a settings group's stored values into the settings form's shape
 * and back, as ecommerce-admin-livewire's `Settings\Show` did.
 *
 * The form is keyed by {@see self::field()} (the setting key with `__` for
 * dots, so a key doesn't nest); settings whose keys map to the same field
 * are left off the form (see {@see self::definitions()}), and holds a string for most types, a bool
 * for `boolean`, a list of strings for `multiselect`, one entry per line
 * for `list`, and `{ _uid, key, value }` rows for `map`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class SettingsForm
{
    /**
     * The form field name for a setting key.
     *
     * @since 1.0.0
     *
     * @param  string  $key  The setting key.
     *
     * @return string
     */
    public static function field( string $key ): string
    {
        return str_replace( '.', '__', $key );
    }

    /**
     * The group's settings that have a form field of their own. Two keys that
     * map to one field (`tax.label` and `tax__label`) would overwrite each
     * other on save, so both are left off the form and a warning is logged.
     *
     * @since 1.0.0
     *
     * @param  string  $group  The group key.
     *
     * @return array<string, SettingDefinition>
     */
    public static function definitions( string $group ): array
    {
        $definitions = app( SettingsRegistry::class )->definitions( $group );
        $fields      = array_count_values( array_map( static fn ( $key ): string => self::field( (string) $key ), array_keys( $definitions ) ) );

        foreach ( array_keys( $definitions ) as $key ) {
            if ( $fields[ self::field( (string) $key ) ] > 1 ) {
                Log::warning( sprintf( 'Setting "%s" shares the form field "%s" with another setting in group "%s"; neither is shown on the settings form.', $key, self::field( (string) $key ), $group ) );

                unset( $definitions[ $key ] );
            }
        }

        return $definitions;
    }

    /**
     * A group's current values in form shape.
     *
     * @since 1.0.0
     *
     * @param  string  $group  The group key.
     *
     * @return array<string, mixed>
     */
    public static function values( string $group ): array
    {
        $repository = app( SettingsRepository::class );
        $form       = [];

        foreach ( self::definitions( $group ) as $key => $definition ) {
            $form[ self::field( $key ) ] = self::formValue( $definition, $repository->get( $key ) );
        }

        return $form;
    }

    /**
     * One value in form shape.
     *
     * @since 1.0.0
     *
     * @param  SettingDefinition  $definition  The setting.
     * @param  mixed              $value       The stored or configured value.
     *
     * @return mixed
     */
    public static function formValue( SettingDefinition $definition, mixed $value ): mixed
    {
        return match ( $definition->type ) {
            'boolean'     => (bool) $value,
            'multiselect' => array_values( array_map( 'strval', (array) ( $value ?? [] ) ) ),
            'list'        => implode( "\n", array_map( 'strval', (array) ( $value ?? [] ) ) ),
            'map'         => array_map(
                static fn ( $mapKey, $mapValue ): array => [ RowKeys::KEY => RowKeys::make(), 'key' => (string) $mapKey, 'value' => is_scalar( $mapValue ) ? (string) $mapValue : '' ],
                array_keys( (array) ( $value ?? [] ) ),
                array_values( (array) ( $value ?? [] ) ),
            ),
            default       => null === $value ? '' : ( is_scalar( $value ) ? (string) $value : '' ),
        };
    }

    /**
     * The submitted form in the shape the repository stores. Fields the
     * form left out are left alone; keys outside the group are ignored.
     *
     * @since 1.0.0
     *
     * @param  string                $group  The group key.
     * @param  array<string, mixed>  $form   The submitted form.
     *
     * @return array<string, mixed>
     */
    public static function submitted( string $group, array $form ): array
    {
        $values = [];

        foreach ( self::definitions( $group ) as $key => $definition ) {
            $field = self::field( $key );

            if ( ! array_key_exists( $field, $form ) ) {
                continue;
            }

            $value = $form[ $field ];

            $values[ $key ] = match ( $definition->type ) {
                'list'        => array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', is_scalar( $value ) ? (string) $value : '' ) ?: [] ), static fn ( string $line ): bool => '' !== $line ) ),
                'map'         => self::mapValue( is_array( $value ) ? $value : [] ),
                'multiselect' => array_values( array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) ),
                'boolean'     => filter_var( $value, FILTER_VALIDATE_BOOLEAN ),
                default       => is_string( $value ) && '' === trim( $value ) ? null : $value,
            };
        }

        return $values;
    }

    /**
     * A setting value as staff read it, for the reset confirmation: On or
     * Off, an option's label, a comma-separated list, or null when empty.
     *
     * @since 1.0.0
     *
     * @param  SettingDefinition  $definition  The setting.
     * @param  mixed              $value       The value.
     *
     * @return string|null
     */
    public static function displayValue( SettingDefinition $definition, mixed $value ): ?string
    {
        if ( 'boolean' === $definition->type ) {
            return $value ? __( 'On' ) : __( 'Off' );
        }

        $options = in_array( $definition->type, [ 'select', 'multiselect' ], true ) ? $definition->options() : [];
        $items   = [];

        foreach ( 'map' === $definition->type ? (array) ( $value ?? [] ) : [] as $mapKey => $mapValue ) {
            $items[] = $mapKey . ': ' . ( is_scalar( $mapValue ) ? (string) $mapValue : '' );
        }

        if ( 'map' !== $definition->type ) {
            foreach ( is_array( $value ) ? $value : [ $value ] as $item ) {
                if ( null === $item || ! is_scalar( $item ) || '' === (string) $item ) {
                    continue;
                }

                $items[] = (string) ( $options[ (string) $item ] ?? $item );
            }
        }

        return [] === $items ? null : implode( ', ', $items );
    }

    /**
     * Key/value rows as a map, skipping rows without a key.
     *
     * @since 1.0.0
     *
     * @param  array<int|string, mixed>  $rows  Form rows.
     *
     * @return array<string, string>
     */
    private static function mapValue( array $rows ): array
    {
        $map = [];

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) ) {
                continue;
            }

            $mapKey = trim( is_scalar( $row['key'] ?? null ) ? (string) $row['key'] : '' );

            if ( '' !== $mapKey ) {
                $map[ $mapKey ] = is_scalar( $row['value'] ?? null ) ? (string) $row['value'] : '';
            }
        }

        return $map;
    }
}
