<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Registries\AdminMenuRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminNav;

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.nav.items' );
    removeAllFilters( 'ap.ecommerceAdminInertia.nav.sections' );
} );

it( 'defines every section and entry from spec §5.4 in order', function (): void {
    $bySection = collect( AdminNav::items() )
        ->groupBy( 'section' )
        ->map( static fn ( $items ): array => $items->pluck( 'key' )->all() )
        ->all();

    expect( $bySection )->toBe( [
        'top'           => [ 'dashboard' ],
        'orders'        => [ 'orders', 'reviews' ],
        'catalog'       => [ 'products', 'categories', 'tags', 'inventory', 'digital-files', 'license-keys' ],
        'customers'     => [ 'customers' ],
        'marketing'     => [ 'promotions' ],
        'reports'       => [ 'reports' ],
        'configuration' => [ 'shipping', 'tax', 'notifications', 'webhooks', 'order-statuses', 'kanban-boards', 'settings' ],
    ] );
} );

it( 'gives every entry the AdminMenuRegistry shape, named under the route-name prefix', function (): void {
    foreach ( AdminNav::items() as $item ) {
        expect( $item )->toHaveKeys( [ 'key', 'label', 'icon', 'route', 'position', 'permission', 'badge', 'section', 'parameters' ] )
            ->and( $item['route'] )->toStartWith( 'artisanpack.ecommerce.admin.' );
    }
} );

it( 'names its routes under a configured route-name prefix', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.admin.route_name_prefix', 'shop.admin.' );
    AdminNav::flush();

    expect( collect( AdminNav::items() )->firstWhere( 'key', 'orders' )['route'] )->toBe( 'shop.admin.orders.index' );
} );

it( 'denies access to guests and to users with no ecommerce abilities', function (): void {
    expect( AdminNav::canAccess( null ) )->toBeFalse()
        ->and( AdminNav::canAccess( makeUser() ) )->toBeFalse();
} );

it( 'grants access when any entry permission is held', function (): void {
    grantAbilities( [ 'webhookSubscription.viewAny' ] );

    expect( AdminNav::canAccess( makeUser() ) )->toBeTrue();
} );

it( 'hides entries whose screen has not shipped yet', function (): void {
    grantAbilities( [ 'order.viewAny' ] );

    addFilter( 'ap.ecommerceAdminInertia.nav.items', static fn ( array $items ): array => [
        ...$items,
        [ 'key' => 'loyalty', 'section' => 'marketing', 'label' => 'Loyalty', 'route' => 'artisanpack.ecommerce.admin.loyalty.index', 'permission' => 'order.viewAny' ],
    ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->not->toContain( 'loyalty' );

    fakeAdminRoutes( [ 'loyalty.index' ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->toContain( 'loyalty' );
} );

it( 'shows inventory to holders of inventory.viewAny, not product.viewAny', function (): void {
    fakeAdminRoutes( [ 'inventory.index' ] );
    grantAbilities( [ 'product.viewAny' ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->not->toContain( 'inventory' );

    grantAbilities( [ 'inventory.viewAny' ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->toContain( 'inventory' );
} );

it( 'lets satellites add entries through the nav.items filter', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    fakeAdminRoutes( [ 'orders.index', 'subscriptions.index' ] );

    addFilter( 'ap.ecommerceAdminInertia.nav.items', static fn ( array $items ): array => [
        ...$items,
        [ 'key' => 'subscriptions', 'section' => 'orders', 'label' => 'Subscriptions', 'icon' => 'o-arrow-path', 'route' => 'artisanpack.ecommerce.admin.subscriptions.index', 'position' => 30, 'permission' => 'order.viewAny' ],
        [ 'label' => 'Broken entry without a key' ],
    ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->toBe( [ 'dashboard', 'orders', 'subscriptions' ] );
} );

it( 'lets the nav.sections filter rename a section', function (): void {
    addFilter( 'ap.ecommerceAdminInertia.nav.sections', static function ( array $sections ): array {
        $sections['marketing']['label'] = 'Growth';

        return $sections;
    } );

    expect( AdminNav::sections()['marketing']['label'] )->toBe( 'Growth' );
} );

it( 'drops empty sections', function (): void {
    grantAbilities( [ 'review.viewAny' ] );
    fakeAdminRoutes( [ 'reviews.index', 'products.index' ] );

    expect( array_keys( AdminNav::grouped( makeUser() ) ) )->toBe( [ 'top', 'orders' ] );
} );

it( 'merges entries from the engine AdminMenuRegistry', function (): void {
    grantAbilities( [ 'customer.viewAny' ] );
    fakeAdminRoutes( [ 'loyalty.index' ] );

    app( AdminMenuRegistry::class )->register( 'loyalty', [
        'section'    => 'customers',
        'label'      => 'Loyalty',
        'icon'       => 'o-gift',
        'route'      => 'artisanpack.ecommerce.admin.loyalty.index',
        'position'   => 20,
        'permission' => 'customer.viewAny',
    ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->toContain( 'loyalty' );
} );

it( 'drops entries with a malformed permission instead of failing', function (): void {
    grantAbilities( [ 'order.viewAny' ] );
    fakeAdminRoutes( [ 'orders.index', 'subscriptions.index', 'loyalty.index' ] );
    Illuminate\Support\Facades\Log::spy();

    addFilter( 'ap.ecommerceAdminInertia.nav.items', static fn ( array $items ): array => [
        ...$items,
        [ 'key' => 'subscriptions', 'section' => 'orders', 'label' => 'Subscriptions', 'route' => 'artisanpack.ecommerce.admin.subscriptions.index', 'permission' => 'ecommerce.order.viewAny' ],
        [ 'key' => 'loyalty', 'section' => 'customers', 'label' => 'Loyalty', 'route' => 'artisanpack.ecommerce.admin.loyalty.index', 'permission' => 'loyalty.manage.all' ],
    ] );

    expect( collect( AdminNav::visibleItems( makeUser() ) )->pluck( 'key' )->all() )->toBe( [ 'dashboard', 'orders', 'subscriptions' ] )
        ->and( AdminNav::canAccess( makeUser() ) )->toBeTrue();

    Illuminate\Support\Facades\Log::shouldHaveReceived( 'warning' )->withArgs( static fn ( string $message ): bool => str_contains( $message, '"loyalty"' ) );
} );

it( 'links registry entries that give a URL instead of a route name', function (): void {
    grantAbilities( [ 'customer.viewAny' ] );

    app( AdminMenuRegistry::class )->register( 'docs', [
        'label'      => 'Docs',
        'route'      => 'https://example.test/docs',
        'permission' => 'customer.viewAny',
    ] );

    $docs = collect( AdminNav::visibleItems( makeUser() ) )->firstWhere( 'key', 'docs' );

    expect( $docs )->not->toBeNull()
        ->and( AdminNav::url( $docs ) )->toBe( 'https://example.test/docs' );
} );
