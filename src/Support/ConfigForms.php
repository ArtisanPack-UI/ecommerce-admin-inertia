<?php

/**
 * Config forms.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use IntlCalendar;

/**
 * Renders and validates the settings of a registry entry (a promotion
 * condition or action, a shipping method, a kanban trigger or widget) from
 * its {@see ConfigFormRegistry} schema.
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `ConfigForm`
 * component and `WithConfigForms` concern. The screen that edits the entry
 * sends {@see self::present()} in its props and, when the form is saved,
 * passes the request data through {@see self::validate()}, which checks the
 * schema's rules and the engine's declared schema and returns the config cast
 * to the types the engine reads. Repeater rows are added and removed on the
 * client, from each repeater's `emptyRow` and `maxRows`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ConfigForms
{
    /**
     * Field types that span both columns of the field grid.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const WIDE_TYPES = [ 'boolean', 'tag', 'repeater', 'template', 'textarea', 'json', 'product', 'category', 'product-tag' ];

    /**
     * The picker source behind each picker field type.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const PICKER_TYPES = [
        'product'     => 'product',
        'category'    => 'category',
        'product-tag' => 'tag',
    ];

    /**
     * The config form prop (typed as `ConfigFormProps` in `-core`).
     *
     * `mode` is `form` (fields from a schema), `empty` (the entry has no
     * settings) or `json` (no schema: edit the settings as a JSON object).
     *
     * @since 1.0.0
     *
     * @param  string                $registry  The registry name, such as `promotion-action`.
     * @param  string                $entry     The entry key, such as `percent-off-cart`.
     * @param  array<string, mixed>  $config    The current settings.
     * @param  string                $model     The form field the settings post under.
     *
     * @return array<string, mixed>
     */
    public static function present( string $registry, string $entry, array $config, string $model = 'config' ): array
    {
        $forms  = app( ConfigFormRegistry::class );
        $schema = $forms->schema( $registry, $entry );
        $base   = [
            'registry' => $registry,
            'entry'    => $entry,
            'model'    => $model,
        ];

        if ( null === $schema ) {
            return $base + [
                'mode'   => 'json',
                'fields' => [],
                'values' => (string) json_encode( (object) $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            ];
        }

        if ( [] === $schema ) {
            return $base + [ 'mode' => 'empty', 'fields' => [], 'values' => (object) [] ];
        }

        $values = $forms->formValues( $registry, $entry, $config );

        return $base + [
            'mode'     => 'form',
            'fields'   => array_map( static fn ( array $field ): array => self::field( $field, $model, $values[ $field['name'] ] ?? null ), $schema ),
            'values'   => $values,
            'weekdays' => self::weekdays(),
            'maxRows'  => ConfigFormRegistry::MAX_ROWS,
        ];
    }

    /**
     * Validates posted settings and returns them cast to their types.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $data      The request data.
     * @param  string                $registry  The registry name.
     * @param  string                $entry     The entry key.
     * @param  string                $property  The key the settings are under in `$data`.
     *
     * @throws ValidationException When a field is invalid.
     *
     * @return array<string, mixed>
     */
    public static function validate( array $data, string $registry, string $entry, string $property = 'config' ): array
    {
        $forms = app( ConfigFormRegistry::class );
        $rules = $forms->rules( $registry, $entry, $property );

        if ( [] !== $rules ) {
            Validator::make( $data, $rules, [], $forms->attributes( $registry, $entry, $property ) )->validate();
        }

        $value  = data_get( $data, $property );
        $schema = $forms->schema( $registry, $entry );

        if ( null === $schema ) {
            return is_string( $value ) ? (array) json_decode( $value, true ) : [];
        }

        $config = ConfigFormRegistry::cast( $schema, (array) $value );
        $forms->validateDeclared( $registry, $entry, $config, $property );

        return $config;
    }

    /**
     * The days of the week, starting on the locale's first day.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: int, name: string, short: string}>
     */
    public static function weekdays(): array
    {
        $days = [
            1 => [ 'id' => 1, 'name' => __( 'Monday' ), 'short' => __( 'Mon' ) ],
            2 => [ 'id' => 2, 'name' => __( 'Tuesday' ), 'short' => __( 'Tue' ) ],
            3 => [ 'id' => 3, 'name' => __( 'Wednesday' ), 'short' => __( 'Wed' ) ],
            4 => [ 'id' => 4, 'name' => __( 'Thursday' ), 'short' => __( 'Thu' ) ],
            5 => [ 'id' => 5, 'name' => __( 'Friday' ), 'short' => __( 'Fri' ) ],
            6 => [ 'id' => 6, 'name' => __( 'Saturday' ), 'short' => __( 'Sat' ) ],
            7 => [ 'id' => 7, 'name' => __( 'Sunday' ), 'short' => __( 'Sun' ) ],
        ];

        $first = self::firstDayOfWeek();

        return [ ...array_values( array_slice( $days, $first - 1 ) ), ...array_values( array_slice( $days, 0, $first - 1 ) ) ];
    }

    /**
     * A field's props: its definition without the server-only rules, the
     * input id, whether it spans both columns, and for a picker its source
     * and first options; for a repeater its columns and an empty row.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $field  The normalized field.
     * @param  string                $path   The field's input path.
     * @param  mixed                 $value  The field's current value.
     *
     * @return array<string, mixed>
     */
    private static function field( array $field, string $path, mixed $value ): array
    {
        $path   = $path . '.' . $field['name'];
        $picker = self::PICKER_TYPES[ $field['type'] ] ?? null;

        if ( 'product' === $field['type'] && 'variant' === $field['source'] ) {
            $picker = 'variant';
        }

        $rules = array_filter( (array) ( $field['rules'] ?? [] ), 'is_string' );

        return [
            'name'      => $field['name'],
            'type'      => $field['type'],
            'label'     => $field['label'],
            'hint'      => $field['hint'],
            'id'        => 'config-' . preg_replace( '/[^A-Za-z0-9_-]+/', '-', $path ),
            'path'      => $path,
            'required'  => in_array( 'required', $rules, true ),
            'options'   => ControlOptions::from( (array) $field['options'] ),
            'multiple'  => (bool) $field['multiple'],
            'source'    => $field['source'],
            // A text field named `secret` (a signing secret) is sensitive
            // too, so it renders as a password input (L-S12).
            'sensitive' => (bool) ( $field['sensitive'] ?? false ) || ( 'secret' === $field['name'] && 'text' === $field['type'] ),
            'wide'      => in_array( $field['type'], self::WIDE_TYPES, true ),
            'picker'    => null === $picker ? null : Pickers::field( $picker, array_values( array_filter( (array) $value, static fn ( mixed $id ): bool => is_int( $id ) || is_string( $id ) ) ) ),
            'fields'    => array_map( static fn ( array $column ): array => self::field( $column, $path . '.*', null ), (array) $field['fields'] ),
            'emptyRow'  => 'repeater' === $field['type'] ? ConfigFormRegistry::emptyRow( $field ) : null,
        ];
    }

    /**
     * The locale's first day of the week, 1 (Monday) to 7 (Sunday).
     *
     * @since 1.0.0
     *
     * @return int
     */
    private static function firstDayOfWeek(): int
    {
        $calendar = IntlCalendar::createInstance( null, str_replace( '-', '_', app()->getLocale() ) );
        $first    = null === $calendar ? IntlCalendar::DOW_MONDAY : $calendar->getFirstDayOfWeek();

        return IntlCalendar::DOW_SUNDAY === $first ? 7 : $first - 1;
    }
}
