<?php

/**
 * Base test case.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace Tests;

use ArtisanPackUI\Core\CoreServiceProvider;
use ArtisanPackUI\Ecommerce\Providers\EcommerceServiceProvider;
use ArtisanPackUI\EcommerceAdminInertia\EcommerceAdminInertiaServiceProvider;
use ArtisanPackUI\EcommerceAdminInertia\Support\CmsFramework;
use ArtisanPackUI\EcommerceAdminInertia\Support\Translations;
use ArtisanPackUI\Hooks\Providers\HooksServiceProvider;
use ArtisanPackUI\Security\SecurityServiceProvider;
use Inertia\ServiceProvider as InertiaServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Laravel\Scout\ScoutServiceProvider;
use Orchestra\Testbench\TestCase as BaseTestCase;
use Rebing\GraphQL\GraphQLServiceProvider;

/**
 * Boots the engine, Inertia and the admin in Testbench.
 *
 * Vite is replaced with a stub (no manifest is built here), and Inertia's
 * page-file check is off: the pages live in ecommerce-admin-react and
 * ecommerce-admin-vue.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class TestCase extends BaseTestCase
{
    /**
     * Sets up the test.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    /**
     * Resets static state between tests.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void
    {
        CmsFramework::fake( null );
        Translations::flush();

        parent::tearDown();
    }

    /**
     * The package providers.
     *
     * @since 1.0.0
     *
     * @param  mixed  $app  The application.
     *
     * @return array<int, class-string>
     */
    protected function getPackageProviders( $app ): array
    {
        // rebing/graphql-laravel is optional in the engine, so it's only
        // registered when it is installed.
        $graphQl = class_exists( GraphQLServiceProvider::class )
            ? [ GraphQLServiceProvider::class ]
            : [];

        return [
            CoreServiceProvider::class,
            HooksServiceProvider::class,
            SecurityServiceProvider::class,
            SanctumServiceProvider::class,
            ScoutServiceProvider::class,
            ...$graphQl,
            EcommerceServiceProvider::class,
            InertiaServiceProvider::class,
            EcommerceAdminInertiaServiceProvider::class,
        ];
    }

    /**
     * Loads the users table.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom( __DIR__ . '/Fixtures/migrations' );
    }

    /**
     * Configures the environment.
     *
     * @since 1.0.0
     *
     * @param  mixed  $app  The application.
     *
     * @return void
     */
    protected function defineEnvironment( $app ): void
    {
        $app['config']->set( 'app.key', 'base64:' . base64_encode( random_bytes( 32 ) ) );

        $app['config']->set( 'database.default', 'testbench' );
        $app['config']->set( 'database.connections.testbench', [
            'driver'                  => 'sqlite',
            'database'                => ':memory:',
            'prefix'                  => '',
            'foreign_key_constraints' => true,
        ] );

        $app['config']->set( 'inertia.testing.ensure_pages_exist', false );
    }
}
