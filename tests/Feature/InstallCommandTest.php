<?php

declare( strict_types=1 );

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;

beforeEach( function (): void {
    File::delete( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) );
    File::deleteDirectory( resource_path( 'views/vendor/ecommerce-admin-inertia' ) );
} );

afterEach( function (): void {
    File::delete( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) );
    File::deleteDirectory( resource_path( 'views/vendor/ecommerce-admin-inertia' ) );
} );

it( 'sets the admin up for React', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'npm install @artisanpack-ui/ecommerce-admin-react @artisanpack-ui/ecommerce-admin-core @inertiajs/react react react-dom' )
        ->expectsOutputToContain( 'resources/js/ecommerce-admin.tsx' )
        ->expectsOutputToContain( "import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';" )
        ->expectsOutputToContain( 'loadTranslations();' )
        ->expectsOutputToContain( 'createRoot(el).render(<App {...props} />);' )
        ->expectsOutputToContain( 'isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name)' )
        ->assertSuccessful();

    $config = File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) );

    expect( $config )->toContain( "'stack'     => 'react'," )
        ->toContain( "'entry'     => 'resources/js/ecommerce-admin.tsx'," )
        ->and( File::exists( resource_path( 'views/vendor/ecommerce-admin-inertia/app.blade.php' ) ) )->toBeTrue();
} );

it( 'sets the admin up for Vue', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'Vue' ] )
        ->expectsOutputToContain( 'npm install @artisanpack-ui/ecommerce-admin-vue @artisanpack-ui/ecommerce-admin-core @inertiajs/vue3 vue' )
        ->expectsOutputToContain( 'npm install --save-dev @vitejs/plugin-vue' )
        ->expectsOutputToContain( 'resources/js/ecommerce-admin.ts' )
        ->expectsOutputToContain( "import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-vue';" )
        ->expectsOutputToContain( 'loadTranslations();' )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )
        ->toContain( "'stack'     => 'vue'," )
        ->toContain( "'entry'     => 'resources/js/ecommerce-admin.ts'," );
} );

it( 'asks for the stack when none is given', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install' )
        ->expectsChoice( 'Which front end will the admin use?', 'vue', [ 'react', 'vue' ] )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )->toContain( "'stack'     => 'vue'," );
} );

it( 'defaults to React without a prompt when not interactive', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--no-interaction' => true ] )->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )->toContain( "'stack'     => 'react'," );
} );

it( 'refuses an unknown stack', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'svelte' ] )
        ->expectsOutputToContain( 'Choose a stack: react or vue.' )
        ->assertFailed();

    expect( File::exists( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )->toBeFalse();
} );

it( 'warns instead of overwriting a published config that names another stack', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'vue' ] )->assertSuccessful();

    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'Set inertia.stack to react' )
        ->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )->toContain( "'stack'     => 'vue'," );

    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react', '--force' => true ] )->assertSuccessful();

    expect( File::get( config_path( 'artisanpack/ecommerce-admin-inertia.php' ) ) )->toContain( "'stack'     => 'react'," );
} );

it( 'warns when nothing grants admin access', function (): void {
    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'No ecommerce.admin gate is defined' )
        ->assertSuccessful();
} );

it( 'confirms a defined ecommerce.admin gate', function (): void {
    Gate::define( 'ecommerce.admin', static fn (): bool => true );

    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'The ecommerce.admin gate is defined.' )
        ->doesntExpectOutputToContain( 'No ecommerce.admin gate is defined' )
        ->assertSuccessful();
} );

it( 'points to the shop-manager role when cms-framework is installed', function (): void {
    ArtisanPackUI\EcommerceAdminInertia\Support\CmsFramework::fake( true );

    $this->artisan( 'ecommerce-admin-inertia:install', [ '--stack' => 'react' ] )
        ->expectsOutputToContain( 'Assign the shop-manager role' )
        ->doesntExpectOutputToContain( 'No ecommerce.admin gate is defined' )
        ->assertSuccessful();
} );
