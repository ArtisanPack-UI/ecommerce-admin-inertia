<?php

/**
 * Ecommerce admin (Inertia) service provider.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @author     Jacob Martella <me@jacobmartella.com>
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia;

use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Console\Commands\InstallCommand;
use ArtisanPackUI\EcommerceAdminInertia\Console\Commands\PruneImportsCommand;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\HandleAdminInertiaRequests;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\AddressesTabPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\CustomerPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\OrdersTabPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\PreferencesTabPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NotesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\EditPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\FulfillmentPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\RefundsPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\CategoryPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\CustomerPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\ProductPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\TagPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Pickers\VariantPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ChildrenPanel;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\DigitalPanel;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\VariablePanel;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\CmsMenu;
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigSchemas;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Bootstraps the Inertia admin satellite.
 *
 * Registers the package with the engine's `SatelliteRegistry` first. When the
 * satellite has been uninstalled (`register()` returns false) nothing else is
 * wired: no views, routes, commands or hooks.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class EcommerceAdminInertiaServiceProvider extends ServiceProvider
{
    /**
     * The package version reported to the engine's `SatelliteRegistry`.
     *
     * The Composer package and the `@artisanpack-ui/ecommerce-admin-core`,
     * `-react` and `-vue` npm packages share this version.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const VERSION = '1.0.0';

    /**
     * The Composer package name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PACKAGE_NAME = 'artisanpack-ui/ecommerce-admin-inertia';

    /**
     * The config key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONFIG_KEY = 'artisanpack.ecommerce-admin-inertia';

    /**
     * The view namespace.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const VIEW_NAMESPACE = 'ecommerce-admin-inertia';

    /**
     * The folder under `lang/vendor` a host's translation overrides live in.
     *
     * Shared with ecommerce-admin-livewire, whose strings these are, so one
     * set of overrides serves both admins.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const LANG_NAMESPACE = 'ecommerce-admin';

    /**
     * The built-in order detail panels, as `key => [ column, position, props provider ]`.
     * Satellites register theirs after these (default position 100) and may
     * unregister or replace one by key. Each panel's client component has the
     * same key.
     *
     * @since 1.0.0
     *
     * @var array<string, array{0: string, 1: int, 2: callable-string}>
     */
    public const ORDER_PANELS = [
        'fulfillment' => [ 'main', 10, FulfillmentPanelPresenter::class . '::present' ],
        'refunds'     => [ 'main', 20, RefundsPanelPresenter::class . '::present' ],
        'edits'       => [ 'main', 30, EditPanelPresenter::class . '::present' ],
    ];

    /**
     * The built-in customer detail tabs, as `key => [ label, position, props provider, ability ]`
     * (spec §7.4), at positions 10–50, leaving room for satellites before,
     * between and after them. Labels are translated when the page is built.
     * Each tab's client component has the same key.
     *
     * @since 1.0.0
     *
     * @var array<string, array{0: string, 1: int, 2: callable-string, 3: string|null}>
     */
    public const CUSTOMER_TABS = [
        'orders'        => [ 'Orders', 10, OrdersTabPresenter::class . '::present', 'order.viewAny' ],
        'addresses'     => [ 'Addresses', 20, AddressesTabPresenter::class . '::present', null ],
        'notifications' => [ 'Notification preferences', 30, PreferencesTabPresenter::class . '::present', null ],
        'notes'         => [ 'Notes', 40, NotesPresenter::class . '::present', null ],
        'activity'      => [ 'Activity', 50, CustomerPresenter::class . '::timeline', null ],
    ];

    /**
     * The built-in product-type panels (spec §7.2), as `type => [ panel class,
     * client component ]`; a null class means the type has no panel. Grouped
     * and bundled products share the `children` component.
     *
     * @since 1.0.0
     *
     * @var array<string, array{0: class-string|null, 1: string|null}>
     */
    public const PRODUCT_TYPE_PANELS = [
        'simple'   => [ null, null ],
        'variable' => [ VariablePanel::class, 'variable' ],
        'digital'  => [ DigitalPanel::class, 'digital' ],
        'grouped'  => [ ChildrenPanel::class, 'children' ],
        'bundled'  => [ ChildrenPanel::class, 'children' ],
    ];

    /**
     * Registers the package configuration, the picker sources and config-form
     * schemas, and the translations.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/../config/artisanpack/ecommerce-admin-inertia.php',
            self::CONFIG_KEY,
        );

        $this->app->singleton( PickerSourceRegistry::class, static function (): PickerSourceRegistry {
            $registry = new PickerSourceRegistry();

            $registry->register( 'product', new ProductPickerSource() );
            $registry->register( 'variant', new VariantPickerSource() );
            $registry->register( 'customer', new CustomerPickerSource() );
            $registry->register( 'category', new CategoryPickerSource() );
            $registry->register( 'tag', new TagPickerSource() );

            return $registry;
        } );

        $this->app->singleton( ConfigFormRegistry::class, static function (): ConfigFormRegistry {
            $registry = new ConfigFormRegistry();

            ConfigSchemas::register( $registry );

            return $registry;
        } );

        $this->app->singleton( OrderPanelRegistry::class, static function (): OrderPanelRegistry {
            $registry = new OrderPanelRegistry();

            foreach ( self::ORDER_PANELS as $key => [ $column, $position, $props ] ) {
                $registry->register( $key, $key, $column, $position, $props );
            }

            return $registry;
        } );

        $this->app->singleton( CustomerTabRegistry::class, static function (): CustomerTabRegistry {
            $registry = new CustomerTabRegistry();

            foreach ( self::CUSTOMER_TABS as $key => [ $label, $position, $props, $ability ] ) {
                $registry->register( $key, static fn (): string => __( $label ), $key, $position, $props, $ability );
            }

            return $registry;
        } );

        $this->app->singleton( ProductTypePanelRegistry::class, static function (): ProductTypePanelRegistry {
            $registry = new ProductTypePanelRegistry();

            foreach ( self::PRODUCT_TYPE_PANELS as $type => [ $panel, $component ] ) {
                $registry->register( $type, $panel, $component );
            }

            return $registry;
        } );

        $this->app->singleton( SettingsTabRegistry::class, static fn (): SettingsTabRegistry => new SettingsTabRegistry() );

        $this->registerTranslations();
    }

    /**
     * Registers the satellite and, when it is active, wires the admin.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function boot(): void
    {
        if ( ! $this->registerSatellite() ) {
            return;
        }

        $this->registerPublishing();
        $this->registerViews();
        $this->registerCommands();
        $this->registerRoutes();
        CmsMenu::subscribe();
    }

    /**
     * The descriptor this package registers with the engine (spec §13).
     *
     * The admin owns no tables, columns, migrations, meta namespaces, or
     * product types, so it ships no uninstaller.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public static function satelliteDescriptor(): array
    {
        return [
            'package_name'    => self::PACKAGE_NAME,
            'version'         => self::VERSION,
            'label'           => __( 'Admin (Inertia)' ),
            'migration_paths' => [],
            'config_keys'     => [ self::CONFIG_KEY ],
            'meta_namespaces' => [],
            'tables'          => [],
            'columns'         => [],
            'product_types'   => [],
        ];
    }

    /**
     * Registers the package with the engine's `SatelliteRegistry`.
     *
     * @since 1.0.0
     *
     * @return bool True when the satellite is active.
     */
    protected function registerSatellite(): bool
    {
        return $this->app->make( SatelliteRegistry::class )->register( self::satelliteDescriptor() );
    }

    /**
     * Registers the config, views, and translations publish tags.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerPublishing(): void
    {
        $this->publishes(
            [
                __DIR__ . '/../config/artisanpack/ecommerce-admin-inertia.php' => config_path( 'artisanpack/ecommerce-admin-inertia.php' ),
            ],
            'ecommerce-admin-inertia-config',
        );

        $this->publishes(
            [
                __DIR__ . '/../resources/views' => resource_path( 'views/vendor/' . self::VIEW_NAMESPACE ),
            ],
            'ecommerce-admin-inertia-views',
        );

        $this->publishes(
            [
                __DIR__ . '/../lang' => $this->app->langPath( 'vendor/' . self::LANG_NAMESPACE ),
            ],
            'ecommerce-admin-inertia-lang',
        );
    }

    /**
     * Loads the package views (the root view) under `ecommerce-admin-inertia`.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerViews(): void
    {
        $this->loadViewsFrom( __DIR__ . '/../resources/views', self::VIEW_NAMESPACE );
    }

    /**
     * Loads the JSON translation catalogues.
     *
     * Published catalogues in `lang/vendor/ecommerce-admin` are loaded too so a
     * host can override individual strings.
     *
     * Runs from register(), not boot(): the translator loads a locale's JSON
     * lines once and caches them, so a provider that calls `__()` while it
     * boots ahead of this one would otherwise cache the locale without the
     * admin's catalogue, and every admin string would stay in English.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerTranslations(): void
    {
        $this->loadJsonTranslationsFrom( __DIR__ . '/../lang' );
        $this->loadJsonTranslationsFrom( $this->app->langPath( 'vendor/' . self::LANG_NAMESPACE ) );
    }

    /**
     * Registers the Artisan commands.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerCommands(): void
    {
        if ( ! $this->app->runningInConsole() ) {
            return;
        }

        $this->commands( [
            InstallCommand::class,
            PruneImportsCommand::class,
        ] );
    }

    /**
     * Registers the admin routes and the middleware aliases.
     *
     * Skipped when the routes are cached (the cache already holds them) or
     * when `admin.routes_enabled` is false.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function registerRoutes(): void
    {
        Route::aliasMiddleware( EnsureAdminAccess::ALIAS, EnsureAdminAccess::class );
        Route::aliasMiddleware( ThrottleAdminMutations::ALIAS, ThrottleAdminMutations::class );
        Route::aliasMiddleware( HandleAdminInertiaRequests::ALIAS, HandleAdminInertiaRequests::class );

        if ( $this->app->routesAreCached() ) {
            return;
        }

        if ( ! (bool) config( self::CONFIG_KEY . '.admin.routes_enabled', true ) ) {
            return;
        }

        $this->loadRoutesFrom( __DIR__ . '/../routes/admin.php' );
    }
}
