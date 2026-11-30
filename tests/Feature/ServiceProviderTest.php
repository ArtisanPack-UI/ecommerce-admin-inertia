<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceAdminInertia\EcommerceAdminInertiaServiceProvider;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\HandleAdminInertiaRequests;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

it( 'boots alongside the engine', function (): void {
    expect( $this->app->getProvider( EcommerceAdminInertiaServiceProvider::class ) )
        ->toBeInstanceOf( EcommerceAdminInertiaServiceProvider::class );
} );

it( 'merges the config under the artisanpack key, with the Livewire admin\'s keys', function (): void {
    expect( config( 'artisanpack.ecommerce-admin-inertia.admin.route_prefix' ) )->toBe( 'ecommerce-admin' )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.admin.route_name_prefix' ) )->toBe( 'artisanpack.ecommerce.admin.' )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.admin.middleware' ) )->toBe( [ 'web', 'auth' ] )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.admin.routes_enabled' ) )->toBeTrue()
        ->and( config( 'artisanpack.ecommerce-admin-inertia.admin.auto_register_cms_nav' ) )->toBeTrue()
        ->and( config( 'artisanpack.ecommerce-admin-inertia.inertia' ) )->toBe( [ 'stack' => 'react', 'root_view' => 'ecommerce-admin-inertia::app', 'entry' => 'resources/js/ecommerce-admin.tsx' ] )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.tables.per_page' ) )->toBe( 25 )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.tables.per_page_values' ) )->toBe( [ 10, 25, 50, 100 ] )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.spotlight' ) )->toBe( [ 'enabled' => true, 'shortcut' => 'meta.k', 'limit' => 5 ] )
        ->and( config( 'artisanpack.ecommerce-admin-inertia.realtime.enabled' ) )->toBeFalse()
        ->and( config( 'artisanpack.ecommerce-admin-inertia.imports' ) )->toBe( [ 'disk' => 'local', 'max_rows' => 5000, 'queue' => null ] );
} );

it( 'registers itself with the satellite registry', function (): void {
    $registry = $this->app->make( SatelliteRegistry::class );

    expect( $registry->has( 'artisanpack-ui/ecommerce-admin-inertia' ) )->toBeTrue()
        ->and( $registry->isActive( 'artisanpack-ui/ecommerce-admin-inertia' ) )->toBeTrue();

    $descriptor = $registry->get( 'artisanpack-ui/ecommerce-admin-inertia' );

    expect( $descriptor->version )->toBe( EcommerceAdminInertiaServiceProvider::VERSION )
        ->and( $descriptor->configKeys )->toBe( [ 'artisanpack.ecommerce-admin-inertia' ] )
        ->and( $descriptor->tables )->toBe( [] )
        ->and( $descriptor->migrationPaths )->toBe( [] );
} );

it( 'reports version 1.0.0', function (): void {
    expect( EcommerceAdminInertiaServiceProvider::VERSION )->toBe( '1.0.0' );
} );

it( 'registers the view namespace', function (): void {
    expect( $this->app['view']->getFinder()->getHints() )->toHaveKey( 'ecommerce-admin-inertia' )
        ->and( view()->exists( 'ecommerce-admin-inertia::app' ) )->toBeTrue();
} );

it( 'registers the publish tags', function ( string $tag ): void {
    expect( ServiceProvider::pathsToPublish( EcommerceAdminInertiaServiceProvider::class, $tag ) )->not->toBeEmpty();
} )->with( [ 'ecommerce-admin-inertia-config', 'ecommerce-admin-inertia-views', 'ecommerce-admin-inertia-lang' ] );

it( 'publishes translations to the folder the Livewire admin uses', function (): void {
    expect( array_values( ServiceProvider::pathsToPublish( EcommerceAdminInertiaServiceProvider::class, 'ecommerce-admin-inertia-lang' ) ) )
        ->toBe( [ $this->app->langPath( 'vendor/ecommerce-admin' ) ] );
} );

it( 'registers the install command', function (): void {
    expect( Artisan::all() )->toHaveKey( 'ecommerce-admin-inertia:install' );
} );

it( 'registers the middleware aliases the Livewire admin uses', function (): void {
    $aliases = app( 'router' )->getMiddleware();

    expect( $aliases[ EnsureAdminAccess::ALIAS ] ?? null )->toBe( EnsureAdminAccess::class )
        ->and( $aliases[ ThrottleAdminMutations::ALIAS ] ?? null )->toBe( ThrottleAdminMutations::class )
        ->and( $aliases[ HandleAdminInertiaRequests::ALIAS ] ?? null )->toBe( HandleAdminInertiaRequests::class )
        ->and( EnsureAdminAccess::ALIAS )->toBe( 'ecommerce-admin.access' )
        ->and( ThrottleAdminMutations::ALIAS )->toBe( 'ecommerce-admin.throttle' );
} );

it( 'registers the dashboard route with the admin middleware stack', function (): void {
    $route = Route::getRoutes()->getByName( 'artisanpack.ecommerce.admin.dashboard' );

    expect( $route )->not->toBeNull()
        ->and( $route->uri() )->toBe( 'ecommerce-admin' )
        ->and( $route->gatherMiddleware() )->toBe( [ 'web', 'auth', EnsureAdminAccess::class, ThrottleAdminMutations::class, HandleAdminInertiaRequests::class ] );
} );

it( 'registers its catalogues before any provider boots, so an early __() cannot cache a locale without them', function (): void {
    $translator = new Illuminate\Translation\Translator(
        new Illuminate\Translation\FileLoader( new Illuminate\Filesystem\Filesystem(), $this->app->langPath() ),
        'es',
    );
    $this->app->instance( 'translator', $translator );

    ( new EcommerceAdminInertiaServiceProvider( $this->app ) )->register();

    expect( $translator->get( 'View all low-stock items' ) )->toBe( json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/lang/es.json' ), true )['View all low-stock items'] )
        ->not->toBe( 'View all low-stock items' );
} );

it( 'ships the same translation keys in every locale', function (): void {
    $english = array_keys( json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/lang/en.json' ), true ) );
    sort( $english );

    foreach ( glob( dirname( __DIR__, 2 ) . '/lang/*.json' ) as $file ) {
        $keys = array_keys( json_decode( (string) file_get_contents( $file ), true ) );
        sort( $keys );

        expect( $keys )->toBe( $english, basename( $file ) . ' has different keys from en.json' );
    }
} );
