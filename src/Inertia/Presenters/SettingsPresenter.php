<?php

/**
 * Settings page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\EcommerceSetting;
use ArtisanPackUI\Ecommerce\Models\Satellite;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\Ecommerce\Registries\SettingsRegistry;
use ArtisanPackUI\Ecommerce\Settings\SettingDefinition;
use ArtisanPackUI\Ecommerce\Settings\SettingSecret;
use ArtisanPackUI\Ecommerce\Settings\SettingsRepository;
use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\SettingsForm;
use DateTimeZone;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Builds the settings page's props (ecommerce-admin-livewire's
 * `Settings\Show`, spec §7.9): one tab per engine settings group, the custom
 * tabs from {@see SettingsTabRegistry}, and the read-only Satellites tab.
 *
 * - A **form** tab sends its settings as fields (type, label, hint, options,
 *   whether the value is changed from the configured default, with that
 *   default for the reset confirmation) and the form's values. Payments also
 *   lists each gateway credential as configured or not, never its value.
 * - A **component** tab sends the custom tab's `{ key, component, props }`.
 * - The **satellites** tab sends the registered and recorded satellites.
 *
 * Only the open tab is built.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class SettingsPresenter
{
    /**
     * The key of the built-in satellites tab.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SATELLITES_TAB = 'satellites';

    /**
     * The session key holding a base-currency change waiting to be
     * confirmed, flashed when a save changes it without confirming.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PENDING_BASE_CURRENCY_SESSION = 'ecommerce-admin.settings.pending-base-currency';

    /**
     * The setting types whose control is a group of inputs, labelled by the
     * row's label rather than a `<label for>`.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const GROUP_TYPES = [ 'multiselect', 'map' ];

    /**
     * The page props for one tab.
     *
     * @since 1.0.0
     *
     * @param  array{key: string, label: string, description: string|null, kind: string, component: string|null, position: int}  $tab                  The open tab, from {@see self::tab()}.
     * @param  Authenticatable|null                                                                                                $user                 The current user.
     * @param  string|null                                                                                                         $pendingBaseCurrency  A base currency the last save asked to confirm.
     *
     * @return array<string, mixed>
     */
    public static function present( array $tab, ?Authenticatable $user, ?string $pendingBaseCurrency = null ): array
    {
        $repository   = app( SettingsRepository::class );
        $isForm       = 'form' === $tab['kind'];
        $canUpdate    = Gate::forUser( $user )->allows( 'update', EcommerceSetting::class );
        $baseCurrency = strtoupper( (string) $repository->get( SettingsRepository::BASE_CURRENCY_KEY ) );
        $definitions  = $isForm ? array_values( app( SettingsRegistry::class )->definitions( $tab['key'] ) ) : [];
        $pending      = null !== $pendingBaseCurrency ? strtoupper( $pendingBaseCurrency ) : null;
        $hasBase      = [] !== array_filter( $definitions, static fn ( SettingDefinition $definition ): bool => SettingsRepository::BASE_CURRENCY_KEY === $definition->key );

        return [
            'tabs'               => array_map( static fn ( array $item ): array => [
                'key'     => $item['key'],
                'label'   => $item['label'],
                'kind'    => $item['kind'],
                'url'     => AdminRoutes::url( 'settings.show', [ 'group' => $item['key'] ] ),
                'current' => $item['key'] === $tab['key'],
            ], self::tabs( $user ) ),
            'tab'                => [
                'key'         => $tab['key'],
                'label'       => $tab['label'],
                'description' => $tab['description'],
                'kind'        => $tab['kind'],
            ],
            'canUpdate'          => $canUpdate,
            'fields'             => array_map( static fn ( SettingDefinition $definition ): array => self::field( $definition, $canUpdate ), $definitions ),
            'form'               => $isForm ? SettingsForm::values( $tab['key'] ) : null,
            'timezones'          => [] !== array_filter( $definitions, static fn ( SettingDefinition $definition ): bool => 'timezone' === $definition->type )
                ? array_map( static fn ( string $zone ): array => [ 'value' => $zone, 'label' => $zone ], DateTimeZone::listIdentifiers() )
                : [],
            'secrets'            => $isForm ? array_map( self::secret( ... ), array_values( app( SettingsRegistry::class )->secrets( $tab['key'] ) ) ) : [],
            'gateways'           => $isForm && 'payments' === $tab['key'] ? self::gateways() : null,
            'satellites'         => 'satellites' === $tab['kind'] ? self::satellites() : null,
            'tabContent'         => 'component' === $tab['kind'] ? app( SettingsTabRegistry::class )->present( $tab['key'], $user ) : null,
            'baseCurrency'       => $baseCurrency,
            'baseCurrencyChange' => $hasBase && null !== $pending && $pending !== $baseCurrency ? [ 'from' => $baseCurrency, 'to' => $pending ] : null,
            'urls'               => [
                'update' => $isForm && $canUpdate ? AdminRoutes::url( 'settings.update', [ 'group' => $tab['key'] ] ) : null,
                'reset'  => $isForm && $canUpdate ? AdminRoutes::url( 'settings.reset', [ 'group' => $tab['key'] ] ) : null,
            ],
        ];
    }

    /**
     * Every tab a user may see, in display order: engine groups, custom tabs
     * (which replace a group with the same key), then satellites.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array<int, array{key: string, label: string, description: string|null, kind: string, component: string|null, position: int}>
     */
    public static function tabs( ?Authenticatable $user ): array
    {
        $tabs = [];

        foreach ( app( SettingsRegistry::class )->groups() as $group ) {
            $tabs[ $group->key ] = [
                'key'         => $group->key,
                'label'       => $group->label,
                'description' => $group->description,
                'kind'        => 'form',
                'component'   => null,
                'position'    => $group->position,
            ];
        }

        $registry = app( SettingsTabRegistry::class );

        foreach ( $registry->all() as $custom ) {
            unset( $tabs[ $custom['key'] ] );
        }

        foreach ( $registry->visible( $user ) as $custom ) {
            $tabs[ $custom['key'] ] = [
                'key'         => $custom['key'],
                'label'       => $custom['label'],
                'description' => null,
                'kind'        => 'component',
                'component'   => $custom['component'],
                'position'    => $custom['position'],
            ];
        }

        if ( ! $registry->has( self::SATELLITES_TAB ) ) {
            $tabs[ self::SATELLITES_TAB ] ??= [
                'key'         => self::SATELLITES_TAB,
                'label'       => __( 'Satellites' ),
                'description' => __( 'Packages that extend the store. Uninstall a satellite with php artisan ecommerce:satellite:uninstall.' ),
                'kind'        => 'satellites',
                'component'   => null,
                'position'    => 1000,
            ];
        }

        $tabs = array_values( $tabs );

        usort( $tabs, static fn ( array $a, array $b ): int => [ $a['position'], $a['key'] ] <=> [ $b['position'], $b['key'] ] );

        return $tabs;
    }

    /**
     * One tab the user may see, or null.
     *
     * @since 1.0.0
     *
     * @param  string                $key   The tab key.
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array{key: string, label: string, description: string|null, kind: string, component: string|null, position: int}|null
     */
    public static function tab( string $key, ?Authenticatable $user ): ?array
    {
        foreach ( self::tabs( $user ) as $tab ) {
            if ( $key === $tab['key'] ) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * One setting as a form field.
     *
     * `reset` is set when the value is changed from its configured default
     * and the user may reset it (never the base currency, which changes
     * through the form): the button's accessible name and the
     * confirmation's title and text, which names the configured default.
     *
     * @since 1.0.0
     *
     * @param  SettingDefinition  $definition  The setting.
     * @param  bool               $canUpdate   Whether the user may save.
     *
     * @return array<string, mixed>
     */
    private static function field( SettingDefinition $definition, bool $canUpdate ): array
    {
        $repository = app( SettingsRepository::class );
        $stored     = $repository->isStored( $definition->key );
        $resettable = $stored && $canUpdate && SettingsRepository::BASE_CURRENCY_KEY !== $definition->key;
        $hint       = 'list' === $definition->type ? trim( ( $definition->description ?? '' ) . ' ' . __( 'One per line.' ) ) : $definition->description;
        $default    = $resettable ? SettingsForm::displayValue( $definition, $repository->defaultFor( $definition->key ) ) : null;

        return [
            'key'     => $definition->key,
            'field'   => SettingsForm::field( $definition->key ),
            'type'    => $definition->type,
            'label'   => $definition->label,
            'hint'    => null === $hint || '' === $hint ? null : $hint,
            'group'   => in_array( $definition->type, self::GROUP_TYPES, true ),
            'options' => in_array( $definition->type, [ 'select', 'multiselect' ], true )
                ? ControlOptions::from( array_map(
                    static fn ( $value, $label ): array => [ 'value' => (string) $value, 'label' => (string) $label ],
                    array_keys( $definition->options() ),
                    array_values( $definition->options() ),
                ) )
                : [],
            'stored'  => $stored,
            'reset'   => $resettable ? [
                'label'       => __( 'Reset to default: :setting', [ 'setting' => $definition->label ] ),
                'title'       => __( 'Reset :setting to its default?', [ 'setting' => $definition->label ] ),
                'description' => null !== $default
                    ? __( 'It goes back to :value, the value in your config. This saves immediately.', [ 'value' => $default ] )
                    : __( 'It goes back to the value in your config, which is empty. This saves immediately.' ),
            ] : null,
        ];
    }

    /**
     * A credential's status, never its value.
     *
     * @since 1.0.0
     *
     * @param  SettingSecret  $secret  The credential.
     *
     * @return array{configKey: string, label: string, envName: string|null, configured: bool}
     */
    private static function secret( SettingSecret $secret ): array
    {
        return [
            'configKey'  => $secret->configKey,
            'label'      => $secret->label,
            'envName'    => $secret->envName,
            'configured' => $secret->isConfigured(),
        ];
    }

    /**
     * The registered payment gateways and the line the payments tab shows
     * about them.
     *
     * @since 1.0.0
     *
     * @return array{registered: array<int, array{key: string, label: string}>, message: string}
     */
    private static function gateways(): array
    {
        $registry = app( PaymentGatewayRegistry::class );
        $gateways = array_map(
            static fn ( string $key ): array => [ 'key' => $key, 'label' => (string) ( $registry->meta( $key )['label'] ?? $key ) ],
            $registry->keys(),
        );

        return [
            'registered' => $gateways,
            'message'    => [] === $gateways
                ? __( 'No payment gateway is registered. Enable Stripe above, or install a gateway satellite.' )
                : __( 'Registered gateways: :gateways. Changes to the Stripe switch apply from the next request; restart queue workers to pick them up.', [ 'gateways' => implode( ', ', array_column( $gateways, 'label' ) ) ] ),
        ];
    }

    /**
     * Registered and recorded satellites, by package name.
     *
     * @since 1.0.0
     *
     * @return array<int, array{package: string, label: string, version: string, active: bool, verified: bool}>
     */
    private static function satellites(): array
    {
        $registry = app( SatelliteRegistry::class );
        $rows     = [];

        try {
            $records = Satellite::query()->orderBy( 'package_name' )->get()->keyBy( 'package_name' );
        } catch ( Throwable ) {
            $records = collect();
        }

        foreach ( $registry->all() as $descriptor ) {
            $record                           = $records[ $descriptor->packageName ] ?? null;
            $rows[ $descriptor->packageName ] = [
                'package'  => $descriptor->packageName,
                'label'    => $descriptor->displayName(),
                'version'  => $descriptor->version,
                'active'   => $registry->isActive( $descriptor->packageName ),
                'verified' => null !== $record?->verified_report_hash,
            ];
        }

        foreach ( $records as $package => $record ) {
            $rows[ $package ] ??= [
                'package'  => (string) $package,
                'label'    => (string) ( $record->label ?? $package ),
                'version'  => (string) $record->version,
                'active'   => null === $record->uninstalled_at,
                'verified' => null !== $record->verified_report_hash,
            ];
        }

        ksort( $rows );

        return array_values( $rows );
    }
}
