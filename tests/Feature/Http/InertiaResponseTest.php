<?php

declare( strict_types=1 );

use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'order.viewAny' ] );
} );

it( 'shares the admin props with every page', function (): void {
    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Dashboard' )
            ->where( 'ecommerceAdmin.locale', 'en' )
            ->where( 'ecommerceAdmin.direction', 'ltr' )
            ->where( 'ecommerceAdmin.routes.namePrefix', 'artisanpack.ecommerce.admin.' )
            ->where( 'ecommerceAdmin.routes.base', route( 'artisanpack.ecommerce.admin.dashboard' ) )
            ->where( 'ecommerceAdmin.toasts', [] ) );
} );

it( 'shares right-to-left direction for an RTL locale', function (): void {
    app()->setLocale( 'ar' );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceAdmin.locale', 'ar' )
            ->where( 'ecommerceAdmin.direction', 'rtl' ) );
} );

it( 'hands queued toasts to the next page, once', function (): void {
    $user = makeUser();

    Route::middleware( 'web' )->get( 'queue-toast', static function () {
        Toasts::success( 'Order updated', 'Order #1001 is now completed.' );

        return redirect()->route( 'artisanpack.ecommerce.admin.dashboard' );
    } );

    $this->actingAs( $user )->get( 'queue-toast' )->assertRedirect();

    $this->actingAs( $user )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.toasts', [
            [ 'title' => 'Order updated', 'description' => 'Order #1001 is now completed.', 'color' => 'success' ],
        ] ) );

    $this->actingAs( $user )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.toasts', [] ) );
} );

it( 'lets the sharedProps filter add props', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.sharedProps', static fn ( array $props ): array => $props + [ 'loyalty' => [ 'enabled' => true ] ] );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.loyalty.enabled', true ) );

    removeAllFilters( 'ap.ecommerceAdminInertia.sharedProps' );
} );

it( 'renders the first visit into the admin root view with the locale, direction and translations', function (): void {
    app()->setLocale( 'es' );

    $html = $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->getContent();

    expect( $html )->toContain( '<html lang="es" dir="ltr">' )
        ->toContain( '<body class="ecommerce-admin">' )
        ->toContain( '<script type="application/json" id="ecommerce-admin-translations">' )
        ->toContain( 'EcommerceAdmin\/Dashboard' );

    preg_match( '#<script type="application/json" id="ecommerce-admin-translations">(.*?)</script>#s', $html, $match );

    expect( json_decode( $match[1], true ) )->toHaveKey( 'Orders' )
        ->and( json_decode( $match[1], true )['Orders'] )->toBe( json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/lang/es.json' ), true )['Orders'] );
} );

it( 'uses the configured root view', function (): void {
    View::addLocation( dirname( __DIR__, 2 ) . '/Fixtures/views' );
    config()->set( 'artisanpack.ecommerce-admin-inertia.inertia.root_view', 'host-root' );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertSee( 'data-host-root', false );
} );

it( 'answers Inertia visits with page JSON, not the root view', function (): void {
    $response = $this->actingAs( makeUser() )
        ->withHeaders( [ 'X-Inertia' => 'true', 'X-Inertia-Version' => '' ] )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertHeader( 'X-Inertia', 'true' );

    expect( $response->json( 'component' ) )->toBe( 'EcommerceAdmin/Dashboard' )
        ->and( $response->getContent() )->not->toContain( 'ecommerce-admin-translations' );
} );

it( 'shares the store name and dashboard URL', function (): void {
    config()->set( 'app.name', 'Linen & Clay' );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceAdmin.store.name', 'Linen & Clay' )
            ->where( 'ecommerceAdmin.store.url', route( 'artisanpack.ecommerce.admin.dashboard' ) ) );
} );

it( 'loads the entries the layout.viteEntries filter gives', function (): void {
    $this->withVite();
    Illuminate\Support\Facades\Vite::useHotFile( dirname( __DIR__, 2 ) . '/Fixtures/vite.hot' );
    file_put_contents( dirname( __DIR__, 2 ) . '/Fixtures/vite.hot', 'http://localhost:5173' );

    try {
        addFilter( 'ap.ecommerceAdminInertia.layout.viteEntries', static fn ( array $entries ): array => [ 'resources/css/app.css', ...$entries ] );

        $html = $this->actingAs( makeUser() )->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertOk()->getContent();

        expect( $html )->toContain( 'http://localhost:5173/resources/css/app.css' )
            ->toContain( 'http://localhost:5173/resources/js/ecommerce-admin.tsx' );

        removeAllFilters( 'ap.ecommerceAdminInertia.layout.viteEntries' );
        addFilter( 'ap.ecommerceAdminInertia.layout.viteEntries', static fn (): array => [] );

        $html = $this->actingAs( makeUser() )->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )->assertOk()->getContent();

        expect( $html )->not->toContain( 'ecommerce-admin.tsx' );
    } finally {
        removeAllFilters( 'ap.ecommerceAdminInertia.layout.viteEntries' );
        @unlink( dirname( __DIR__, 2 ) . '/Fixtures/vite.hot' );
    }
} );
