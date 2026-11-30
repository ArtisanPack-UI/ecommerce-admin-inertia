<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Registries\AdminMenuRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NavigationPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\InventoryQuery;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    fakeAdminRoutes( [ 'orders.index', 'reviews.index', 'products.index', 'inventory.index', 'customers.index' ] );
} );

/**
 * The navigation the dashboard's shared props carry, keyed by entry.
 *
 * @return array<string, array<string, mixed>>
 */
function sharedNavItems( $test, $user ): array
{
    $sections = [];

    $test->actingAs( $user )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertOk()
        ->assertInertia( function ( Assert $page ) use ( &$sections ): void {
            $sections = $page->toArray()['props']['ecommerceAdmin']['nav']['sections'];
        } );

    return collect( $sections )->flatMap( static fn ( array $section ): array => $section['items'] )->keyBy( 'key' )->all();
}

it( 'shares the entries the user may see, grouped by section', function (): void {
    grantAbilities( [ 'order.viewAny', 'product.viewAny' ] );

    $this->actingAs( makeUser() )
        ->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceAdmin.nav.url', '/ecommerce-admin/nav' )
            ->where( 'ecommerceAdmin.nav.sections.0.key', 'top' )
            ->where( 'ecommerceAdmin.nav.sections.0.label', null )
            ->where( 'ecommerceAdmin.nav.sections.1.label', 'Orders' )
            ->where( 'ecommerceAdmin.nav.sections.2.label', 'Catalog' )
            ->has( 'ecommerceAdmin.nav.sections', 3 ) );

    expect( array_keys( sharedNavItems( $this, makeUser() ) ) )->toBe( [ 'dashboard', 'orders', 'products' ] );
} );

it( 'shows a reviewer-only user just reviews', function (): void {
    grantAbilities( [ 'review.viewAny' ] );

    expect( array_keys( sharedNavItems( $this, makeUser() ) ) )->toBe( [ 'dashboard', 'reviews' ] );
} );

it( 'shares the badge counts with an accessible name and tone', function (): void {
    grantAbilities( [ 'order.viewAny', 'review.viewAny', 'inventory.viewAny' ] );

    InventoryItem::factory()->count( 7 )->create( [ 'quantity_on_hand' => 2, 'low_stock_threshold' => 5 ] );
    InventoryItem::factory()->create( [ 'quantity_on_hand' => 20, 'low_stock_threshold' => 5 ] );
    InventoryItem::factory()->untracked()->create( [ 'quantity_on_hand' => 0, 'low_stock_threshold' => 5 ] );
    ProductReview::factory()->count( 2 )->create();
    ProductReview::factory()->approved()->create();
    Order::factory()->count( 3 )->create( [ 'system_status' => 'processing', 'fulfillment_status' => 'unfulfilled' ] );
    Order::factory()->create( [ 'system_status' => 'processing', 'fulfillment_status' => 'fulfilled' ] );
    Order::factory()->create( [ 'system_status' => 'pending', 'fulfillment_status' => 'unfulfilled' ] );

    $items = sharedNavItems( $this, makeUser() );

    expect( $items['inventory'] )->toMatchArray( [ 'badgeCount' => 7, 'badgeLabel' => '7 low-stock items', 'badgeTone' => 'warning', 'accessibleName' => 'Inventory (7 low-stock items)' ] )
        ->and( $items['reviews'] )->toMatchArray( [ 'badgeCount' => 2, 'badgeTone' => 'neutral', 'accessibleName' => 'Reviews (2 reviews awaiting moderation)' ] )
        ->and( $items['orders'] )->toMatchArray( [ 'badgeCount' => 3, 'badgeTone' => 'primary', 'accessibleName' => 'Orders (3 orders awaiting fulfillment)' ] )
        ->and( $items['dashboard'] )->toMatchArray( [ 'badgeCount' => null, 'badgeLabel' => null, 'badgeTone' => null, 'accessibleName' => 'Dashboard' ] );
} );

it( 'counts low stock the same way as the inventory low-stock filter', function (): void {
    InventoryItem::factory()->create( [ 'quantity_on_hand' => 0, 'low_stock_threshold' => 5 ] );
    InventoryItem::factory()->create( [ 'quantity_on_hand' => 3, 'low_stock_threshold' => 5 ] );

    $filtered = ( new InventoryQuery() )->build( '', [ 'stock' => 'low' ] )->count();

    expect( NavBadges::count( NavBadges::LOW_STOCK ) )->toBe( 1 )
        ->and( $filtered )->toBe( 1 );
} );

it( 'marks the current page as the one active entry', function (): void {
    grantAbilities( [ 'order.viewAny' ] );

    $active = array_keys( array_filter( sharedNavItems( $this, makeUser() ), static fn ( array $item ): bool => $item['active'] ) );

    expect( $active )->toBe( [ 'dashboard' ] );
} );

it( 'maps core Heroicon names to Lucide icons and passes others through', function (): void {
    grantAbilities( [ 'order.viewAny', 'customer.viewAny' ] );

    app( AdminMenuRegistry::class )->register( 'loyalty', [
        'section'    => 'customers',
        'label'      => 'Loyalty',
        'icon'       => 'gift',
        'route'      => 'https://example.test/loyalty',
        'permission' => 'customer.viewAny',
        'badge'      => static fn (): int => 3,
    ] );

    $items = sharedNavItems( $this, makeUser() );

    expect( $items['dashboard']['icon'] )->toBe( 'house' )
        ->and( $items['orders']['icon'] )->toBe( 'shopping-bag' )
        ->and( $items['loyalty'] )->toMatchArray( [ 'icon' => 'gift', 'url' => 'https://example.test/loyalty', 'badgeCount' => 3, 'accessibleName' => 'Loyalty (3 items)', 'badgeTone' => 'neutral' ] )
        ->and( AdminSpotlight::icon( 'o-view-columns' ) )->toBe( 'columns-3' )
        ->and( NavBadges::tone( null ) )->toBe( 'neutral' );
} );

it( 'caches each badge count, and the nav route answers with fresh ones', function (): void {
    grantAbilities( [ 'review.viewAny' ] );
    ProductReview::factory()->create();
    $user = makeUser();

    expect( sharedNavItems( $this, $user )['reviews']['badgeCount'] )->toBe( 1 );

    ProductReview::factory()->create();

    expect( sharedNavItems( $this, $user )['reviews']['badgeCount'] )->toBe( 1 );

    $reviews = collect( $this->actingAs( $user )->getJson( route( 'artisanpack.ecommerce.admin.nav' ) )->assertOk()->json( 'sections' ) )
        ->flatMap( static fn ( array $section ): array => $section['items'] )
        ->firstWhere( 'key', 'reviews' );

    expect( $reviews )->toMatchArray( [ 'badgeCount' => 2, 'accessibleName' => 'Reviews (2 reviews awaiting moderation)' ] );
} );

it( 'marks the active entry of the page the nav route is asked about', function (): void {
    grantAbilities( [ 'order.viewAny', 'review.viewAny' ] );

    $active = static fn ( array $sections ): array => collect( $sections )
        ->flatMap( static fn ( array $section ): array => $section['items'] )
        ->filter( static fn ( array $item ): bool => $item['active'] )
        ->pluck( 'key' )
        ->all();

    $this->actingAs( makeUser() );

    expect( $active( $this->getJson( route( 'artisanpack.ecommerce.admin.nav', [ 'url' => route( 'artisanpack.ecommerce.admin.reviews.index' ) ] ) )->json( 'sections' ) ) )->toBe( [ 'reviews' ] )
        ->and( $active( $this->getJson( route( 'artisanpack.ecommerce.admin.nav', [ 'url' => '/ecommerce-admin' ] ) )->json( 'sections' ) ) )->toBe( [ 'dashboard' ] )
        ->and( $active( $this->getJson( route( 'artisanpack.ecommerce.admin.nav', [ 'url' => 'https://elsewhere.example/ecommerce-admin' ] ) )->json( 'sections' ) ) )->toBe( [] )
        ->and( $active( $this->getJson( route( 'artisanpack.ecommerce.admin.nav', [ 'url' => '/nowhere' ] ) )->json( 'sections' ) ) )->toBe( [] );
} );

it( 'treats a detail page as its section\'s index entry', function (): void {
    fakeAdminRoutes( [ 'orders.show' ] );

    expect( NavigationPresenter::activeKey( route( 'artisanpack.ecommerce.admin.orders.show', [ 'report' => 5 ] ) ) )->toBe( 'orders' );
} );

it( 'refuses the nav route to a user who can open no admin screen', function (): void {
    $this->actingAs( makeUser() )->getJson( route( 'artisanpack.ecommerce.admin.nav' ) )->assertForbidden();
} );
