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

if ( ! function_exists( 'queuedToasts' ) ) {
    /**
     * The toasts the last request queued for the next page, as JSON.
     *
     * @since 1.0.0
     *
     * @return string
     */
    function queuedToasts(): string
    {
        return (string) json_encode( session( ArtisanPackUI\EcommerceAdminInertia\Support\Toasts::SESSION_KEY, [] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    }
}

if ( ! function_exists( 'pageProps' ) ) {
    /**
     * An Inertia response's page props, with every lazy prop resolved.
     *
     * @since 1.0.0
     *
     * @param  Illuminate\Testing\TestResponse  $response  The response.
     *
     * @return array<string, mixed>
     */
    function pageProps( Illuminate\Testing\TestResponse $response ): array
    {
        $page = $response->viewData( 'page' );

        return (array) json_decode( (string) json_encode( $page['props'] ?? [] ), true );
    }
}

if ( ! function_exists( 'orderPage' ) ) {
    /**
     * The order page's props, for the signed-in user.
     *
     * @since 1.0.0
     *
     * @param  ArtisanPackUI\Ecommerce\Models\Order  $order  The order.
     * @param  array<string, mixed>                  $query  Query parameters.
     *
     * @return array<string, mixed>
     */
    function orderPage( ArtisanPackUI\Ecommerce\Models\Order $order, array $query = [] ): array
    {
        return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] + $query ) )->assertOk() );
    }
}
