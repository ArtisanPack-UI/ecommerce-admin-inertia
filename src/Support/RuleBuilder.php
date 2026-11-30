<?php

/**
 * Rule builder.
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
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ordered lists of rules — promotion conditions and actions, or kanban
 * routing conditions on their own — edited on the client (spec §7.5, §8.4).
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `WithRuleBuilder`
 * concern and `<x-artisanpack-ec-rule-builder>` component. The rows live in
 * the page's form state: the client adds, removes and reorders them from
 * {@see self::present()}'s props (each list's options carry the empty
 * settings form of their type), and posts them back as
 * `rules[{list}][{index}] = { type, config }`. Nothing the client sends is
 * trusted: {@see self::validate()} requires every declared list, refuses
 * malformed rows, ignores unknown lists, caps each list at
 * {@see self::MAX_RULES} rows, checks every type is still registered,
 * validates each row's settings against its schema (a type without one
 * posts a JSON object string of at most {@see self::MAX_CONFIG_JSON}
 * characters), and runs the engine's own schema check on the cast settings.
 *
 * Each list is fed by an engine registry, so satellite-registered entries
 * appear automatically. A list is `{ registry, label, add, empty,
 * description? }`, where `registry` is a {@see ConfigFormRegistry::REGISTRIES}
 * name. Lists keyed `conditions` and `actions` make the summary describe a
 * promotion; without `actions` it describes a condition set.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class RuleBuilder
{
    /**
     * The most rows one list accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_RULES = 20;

    /**
     * The longest JSON settings string a type without a schema may post,
     * as the shipping method form allows.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CONFIG_JSON = 20000;

    /**
     * The rule builder prop (typed as `RuleBuilderProps` in `-core`).
     *
     * Each row's settings form posts under `config`; the client prefixes the
     * field paths and ids with the row's place (`rules.actions.0.`), since
     * rows move on the client.
     *
     * @since 1.0.0
     *
     * @param  array<string, array<string, mixed>>                                                   $lists   The list definitions.
     * @param  array<string, iterable<int, array{type?: mixed, config?: mixed}|mixed>>               $stored  List key => stored rows.
     *
     * @return array{lists: array<int, array<string, mixed>>, summary: string, maxRules: int}
     */
    public static function present( array $lists, array $stored ): array
    {
        $rows    = self::rows( $stored, $lists );
        $present = [];

        foreach ( $lists as $list => $definition ) {
            $registry = (string) $definition['registry'];
            $labels   = self::typeLabels( $registry );

            $present[] = [
                'key'         => (string) $list,
                'registry'    => $registry,
                'label'       => (string) $definition['label'],
                'description' => isset( $definition['description'] ) ? (string) $definition['description'] : null,
                'add'         => (string) $definition['add'],
                'empty'       => (string) $definition['empty'],
                'options'     => array_map(
                    static fn ( string $key, string $label ): array => [
                        'value' => $key,
                        'label' => $label,
                        'form'  => ConfigForms::present( $registry, $key, [] ),
                    ],
                    array_keys( $labels ),
                    array_values( $labels ),
                ),
                'rows'        => array_map(
                    static fn ( array $row ): array => [
                        'type'        => $row['type'],
                        'label'       => $labels[ $row['type'] ] ?? __( 'Unavailable (:type)', [ 'type' => $row['type'] ] ),
                        'available'   => isset( $labels[ $row['type'] ] ),
                        'description' => RuleSummary::describe( $registry, $row['type'], $row['config'] ),
                        'form'        => ConfigForms::present( $registry, $row['type'], $row['config'] ),
                    ],
                    $rows[ $list ],
                ),
            ];
        }

        return [
            'lists'    => $present,
            'summary'  => self::summary( $lists, $rows ),
            'maxRules' => self::MAX_RULES,
        ];
    }

    /**
     * The plain-language summary of a set of rows.
     *
     * @since 1.0.0
     *
     * @param  array<string, array<string, mixed>>                                            $lists  The list definitions.
     * @param  array<string, array<int, array{type: string, config: array<string, mixed>}>>  $rows   List key => rows ({@see self::rows()}).
     *
     * @return string
     */
    public static function summary( array $lists, array $rows ): string
    {
        return array_key_exists( 'actions', $lists )
            ? RuleSummary::promotion( $rows['conditions'] ?? [], $rows['actions'] ?? [] )
            : RuleSummary::conditions( $rows['conditions'] ?? [] );
    }

    /**
     * What the summary preview answers for unsaved rows: the summary and
     * each row's description, by list.
     *
     * @since 1.0.0
     *
     * @param  array<string, array<string, mixed>>  $lists  The list definitions.
     * @param  mixed                                $input  The posted `rules`.
     *
     * @return array{summary: string, descriptions: array<string, array<int, string>>}
     */
    public static function preview( array $lists, mixed $input ): array
    {
        $rows         = self::rows( is_array( $input ) ? $input : [], $lists );
        $descriptions = [];

        foreach ( $lists as $list => $definition ) {
            $descriptions[ $list ] = array_map(
                static fn ( array $row ): string => RuleSummary::describe( (string) $definition['registry'], $row['type'], $row['config'] ),
                $rows[ $list ],
            );
        }

        return [ 'summary' => self::summary( $lists, $rows ), 'descriptions' => $descriptions ];
    }

    /**
     * The rows of the declared lists, as `{ type, config }`, unvalidated.
     *
     * Rows that are not `{ type, config }` and lists the builder does not
     * declare are dropped, and each list is cut at {@see self::MAX_RULES}.
     * A JSON-mode config (a string) is decoded.
     *
     * @since 1.0.0
     *
     * @param  array<mixed>                         $input  List key => rows.
     * @param  array<string, array<string, mixed>>  $lists  The list definitions.
     *
     * @return array<string, array<int, array{type: string, config: array<string, mixed>}>>
     */
    public static function rows( array $input, array $lists ): array
    {
        $rows = [];

        foreach ( array_keys( $lists ) as $list ) {
            $rows[ $list ] = [];

            foreach ( array_slice( self::wellFormed( $input[ $list ] ?? [] ), 0, self::MAX_RULES ) as $row ) {
                $config = $row['config'] ?? [];

                $rows[ $list ][] = [
                    'type'   => $row['type'],
                    'config' => is_array( $config ) ? $config : (array) json_decode( (string) $config, true ),
                ];
            }
        }

        return $rows;
    }

    /**
     * Validates posted rows and returns the rules to store, in the order sent.
     *
     * Every declared list must be posted, as a list of at most
     * {@see self::MAX_RULES} `{ type, config }` rows; a missing list or a
     * malformed row is an error, never a silent drop, since saving replaces
     * the stored rules with what was posted. The row count is checked
     * before any per-row rule is built. Errors are keyed
     * `{prefix}.{list}`, `{prefix}.{list}.{index}.type`,
     * `{prefix}.{list}.{index}.config` and
     * `{prefix}.{list}.{index}.config.{field}`, by the posted index.
     *
     * @since 1.0.0
     *
     * @param  mixed                                $input   The posted rules: list key => rows.
     * @param  array<string, array<string, mixed>>  $lists   The list definitions.
     * @param  string                               $prefix  The request key the rules post under.
     *
     * @throws ValidationException When a list or row is invalid.
     *
     * @return array<string, array<int, array{type: string, config: array<string, mixed>}>>
     */
    public static function validate( mixed $input, array $lists, string $prefix = 'rules' ): array
    {
        $data = self::wellShaped( $input, $lists, $prefix );

        $forms      = app( ConfigFormRegistry::class );
        $rules      = [];
        $messages   = [];
        $attributes = [];

        foreach ( $lists as $list => $definition ) {
            $registry = (string) $definition['registry'];
            $keys     = array_keys( self::typeLabels( $registry ) );
            $path     = $prefix . '.' . $list;

            foreach ( $data[ $list ] as $index => $row ) {
                $rowPath = $path . '.' . $index;

                $rules[ $rowPath . '.type' ]           = [ 'required', 'string', Rule::in( $keys ) ];
                $messages[ $rowPath . '.type.in' ]     = __( 'This is no longer available. Remove it.' );
                $attributes[ $rowPath . '.type' ]      = __( 'type' );

                if ( in_array( $row['type'], $keys, true ) ) {
                    $rules += $forms->rules( $registry, $row['type'], $rowPath . '.config' );
                    $attributes += $forms->attributes( $registry, $row['type'], $rowPath . '.config' );

                    // A type without a schema posts its settings as a JSON
                    // object string; the registry's rule requires that, and
                    // this caps its length.
                    if ( null === $forms->schema( $registry, $row['type'] ) ) {
                        $rules[ $rowPath . '.config' ][] = 'max:' . self::MAX_CONFIG_JSON;
                    }
                }
            }
        }

        Validator::make( [ $prefix => $data ], $rules, $messages, $attributes )->validate();

        $result = [];
        $errors = [];

        foreach ( $lists as $list => $definition ) {
            $registry        = (string) $definition['registry'];
            $result[ $list ] = [];

            foreach ( $data[ $list ] as $index => $row ) {
                $schema = $forms->schema( $registry, $row['type'] );
                $config = null === $schema
                    ? self::decodeJsonConfig( $row['config'], $prefix . '.' . $list . '.' . $index . '.config' )
                    : ConfigFormRegistry::cast( $schema, (array) $row['config'] );

                // The engine's own schema check, since these rows are
                // written without going through an engine service.
                try {
                    $forms->validateDeclared( $registry, $row['type'], $config, $prefix . '.' . $list . '.' . $index . '.config' );
                } catch ( ValidationException $exception ) {
                    $errors += $exception->errors();
                }

                $result[ $list ][] = [ 'type' => $row['type'], 'config' => $config ];
            }
        }

        if ( [] !== $errors ) {
            throw ValidationException::withMessages( $errors );
        }

        return $result;
    }

    /**
     * Registered entries of a registry: key => label, by label.
     *
     * @since 1.0.0
     *
     * @param  string  $registry  A {@see ConfigFormRegistry::REGISTRIES} name.
     *
     * @return array<string, string>
     */
    public static function typeLabels( string $registry ): array
    {
        $class = ConfigFormRegistry::REGISTRIES[ $registry ] ?? null;

        if ( null === $class ) {
            return [];
        }

        $engine = app( $class );
        $labels = [];

        foreach ( $engine->keys() as $key ) {
            try {
                $labels[ (string) $key ] = (string) $engine->get( $key )->label();
            } catch ( Throwable $exception ) {
                report( $exception );
            }
        }

        asort( $labels, SORT_NATURAL | SORT_FLAG_CASE );

        return $labels;
    }

    /**
     * Decodes a schema-less row's JSON settings, which validation has
     * already required to be a JSON object; anything else is refused
     * rather than stored as `{}`.
     *
     * @since 1.0.0
     *
     * @param  mixed   $config  The posted settings.
     * @param  string  $path    The error key.
     *
     * @throws ValidationException When the settings are not a JSON object.
     *
     * @return array<string, mixed>
     */
    private static function decodeJsonConfig( mixed $config, string $path ): array
    {
        $decoded = is_string( $config ) ? json_decode( $config, true ) : null;

        if ( ! is_array( $decoded ) || ( [] !== $decoded && array_is_list( $decoded ) ) ) {
            throw ValidationException::withMessages( [ $path => __( 'The settings must be a JSON object.' ) ] );
        }

        return $decoded;
    }

    /**
     * Checks the posted lists' shape and returns them, keyed as posted.
     *
     * First every declared list must be present, a list, and no longer than
     * {@see self::MAX_RULES} (cheap, before anything per row); then each
     * row must be an object with a string `type` and an object (or, for a
     * type without a schema, a JSON string) `config`.
     *
     * @since 1.0.0
     *
     * @param  mixed                                $input   The posted rules: list key => rows.
     * @param  array<string, array<string, mixed>>  $lists   The list definitions.
     * @param  string                               $prefix  The request key the rules post under.
     *
     * @throws ValidationException When a list or row is malformed.
     *
     * @return array<string, array<int, array{type: string, config: array<string, mixed>|string}>>
     */
    private static function wellShaped( mixed $input, array $lists, string $prefix ): array
    {
        $listRules = [ $prefix => [ 'present', 'array' ] ];
        $messages  = [];

        foreach ( array_keys( $lists ) as $list ) {
            $path = $prefix . '.' . $list;

            $listRules[ $path ]         = [ 'present', 'array', 'list', 'max:' . self::MAX_RULES ];
            $messages[ $path . '.max' ] = __( 'A list can have at most :count rows.', [ 'count' => self::MAX_RULES ] );
        }

        Validator::make( [ $prefix => $input ], $listRules, $messages )->validate();

        $rowRules   = [];
        $attributes = [];
        $data       = [];

        foreach ( array_keys( $lists ) as $list ) {
            $data[ $list ] = [];

            foreach ( $input[ $list ] as $index => $row ) {
                $rowPath = $prefix . '.' . $list . '.' . $index;

                $rowRules[ $rowPath ]             = [ 'array' ];
                $rowRules[ $rowPath . '.type' ]   = [ 'required', 'string' ];
                $attributes[ $rowPath . '.type' ] = __( 'type' );

                if ( ! is_array( $row ) ) {
                    continue;
                }

                // A JSON string is the config of a type without a schema;
                // anything else must be an object.
                $config = $row['config'] ?? [];

                if ( ! is_string( $config ) ) {
                    $rowRules[ $rowPath . '.config' ] = [ 'array' ];
                }

                $data[ $list ][ $index ] = [ 'type' => $row['type'] ?? null, 'config' => $config ];
            }
        }

        Validator::make( [ $prefix => $input ], $rowRules, [], $attributes )->validate();

        return $data;
    }

    /**
     * The `{ type, config }` rows of one list, re-indexed; anything else is
     * dropped. `config` is an object, or a JSON string for a type without a
     * schema.
     *
     * @since 1.0.0
     *
     * @param  mixed  $rows  The posted rows.
     *
     * @return array<int, array{type: string, config: array<string, mixed>|string}>
     */
    private static function wellFormed( mixed $rows ): array
    {
        if ( ! is_array( $rows ) ) {
            return [];
        }

        $clean = [];

        foreach ( $rows as $row ) {
            if ( ! is_array( $row ) || ! is_string( $row['type'] ?? null ) ) {
                continue;
            }

            $config = $row['config'] ?? [];

            if ( ! is_array( $config ) && ! is_string( $config ) ) {
                continue;
            }

            $clean[] = [ 'type' => $row['type'], 'config' => $config ];
        }

        return $clean;
    }
}
