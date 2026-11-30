<?php

/**
 * Pest configuration and shared test helpers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\User;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests boot the package, the engine, and Inertia in Testbench.
| Unit tests run without a Laravel application.
|
*/

pest()->extend( Tests\TestCase::class )
    ->use( RefreshDatabase::class )
    ->in( 'Feature' );

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
*/

if ( ! function_exists( 'makeUser' ) ) {
    /**
     * Creates a user.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $attributes  Attribute overrides.
     *
     * @return User
     */
    function makeUser( array $attributes = [] ): User
    {
        static $sequence = 0;
        $sequence++;

        return User::query()->create( $attributes + [
            'name'     => 'User ' . $sequence,
            'email'    => 'user' . $sequence . '-' . uniqid() . '@example.test',
            'password' => 'secret',
        ] );
    }
}

if ( ! function_exists( 'grantAbilities' ) ) {
    /**
     * Grants engine abilities (`{resource}.{action}`) to every user.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $abilities  The abilities.
     *
     * @return void
     */
    function grantAbilities( array $abilities ): void
    {
        foreach ( $abilities as $ability ) {
            Gate::define( 'ecommerce.' . $ability, static fn (): bool => true );
        }
    }
}

if ( ! function_exists( 'grantAdmin' ) ) {
    /**
     * Grants the `ecommerce.admin` gate to the given users only.
     *
     * @since 1.0.0
     *
     * @param  User  ...$users  The users.
     *
     * @return void
     */
    function grantAdmin( User ...$users ): void
    {
        $ids = array_map( static fn ( User $user ): int => (int) $user->getKey(), $users );

        Gate::define( 'ecommerce.admin', static fn ( $user ): bool => in_array( (int) $user->getKey(), $ids, true ) );
    }
}

if ( ! function_exists( 'fakeAdminRoutes' ) ) {
    /**
     * Registers stand-in admin routes for screens not ported yet, so nav
     * entries, KPI links and palette results that need them resolve.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $names  Route names after the prefix.
     *
     * @return void
     */
    function fakeAdminRoutes( array $names ): void
    {
        foreach ( $names as $name ) {
            Illuminate\Support\Facades\Route::get( 'fake-admin/' . str_replace( '.', '/', $name ) . '/{report?}', static fn (): string => $name )
                ->name( ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes::name( $name ) );
        }

        Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();
    }
}
