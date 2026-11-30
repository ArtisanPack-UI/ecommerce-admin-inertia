<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\ActionsProvider;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\SpotlightProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    fakeAdminRoutes( [ 'orders.show', 'products.index', 'products.create', 'products.edit', 'customers.show', 'promotions.create', 'promotions.edit', 'categories.index' ] );

    $this->user = makeUser();
    $this->actingAs( $this->user );
} );

afterEach( function (): void {
    removeAllFilters( AdminSpotlight::PROVIDERS_FILTER );
} );

/**
 * The palette's result groups for a search, through the admin's spotlight
 * route. A user the admin middleware turns away gets none.
 *
 * @return array<int, array{id: string, label: string|null, items: array<int, array<string, mixed>>}>
 */
function spotlightGroups( string $search ): array
{
    $response = test()->getJson( route( 'artisanpack.ecommerce.admin.spotlight', [ 'search' => $search ] ) );

    if ( 403 === $response->status() ) {
        return [];
    }

    return $response->assertOk()->json();
}

/**
 * The palette results for a search, every group's items in order.
 *
 * @return array<int, array<string, mixed>>
 */
function spotlightResults( string $search ): array
{
    return array_merge( [], ...array_column( spotlightGroups( $search ), 'items' ) );
}

it( 'finds orders by number and email and links to the order', function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view' ] );
    $order = Order::factory()->create( [ 'order_number' => '50123', 'email' => 'ada@example.test' ] );
    Order::factory()->create( [ 'order_number' => '70000', 'email' => 'grace@example.test' ] );

    $byNumber = spotlightResults( '#50123' );
    $byEmail  = spotlightResults( 'ada@' );

    expect( array_column( $byNumber, 'name' ) )->toContain( 'Order #50123' )->not->toContain( 'Order #70000' )
        ->and( $byNumber[0]['link'] )->toBe( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ) )
        ->and( $byNumber[0]['description'] )->toContain( 'ada@example.test' )
        ->and( $byNumber[0]['icon'] )->toBe( 'shopping-bag' )
        ->and( array_column( $byEmail, 'name' ) )->toBe( [ 'Order #50123' ] );
} );

it( 'offers refund and note actions when the search is exactly an order number', function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'order.refund', 'order.update' ] );
    $order = Order::factory()->create( [ 'order_number' => '50123' ] );
    Order::factory()->create( [ 'order_number' => '501234' ] );

    $names = array_column( spotlightResults( '50123' ), 'link', 'name' );

    expect( $names )->toHaveKey( 'Refund order #50123' )
        ->and( $names['Refund order #50123'] )->toBe( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id, 'action' => 'refund' ] ) )
        ->and( $names['Add note to #50123'] )->toBe( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $order->id ] ) . '#order-notes' )
        ->and( $names )->not->toHaveKey( 'Refund order #501234' )
        ->and( array_key_first( $names ) )->toBe( 'Order #50123' );

    expect( array_column( spotlightResults( '501' ), 'name' ) )->not->toContain( 'Refund order #50123' );
} );

it( 'hides contextual order actions the user may not take', function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view' ] );
    Gate::define( 'ecommerce.order.refund', static fn (): bool => false );
    Order::factory()->create( [ 'order_number' => '50123' ] );

    expect( array_column( spotlightResults( '50123' ), 'name' ) )->toBe( [ 'Order #50123' ] );
} );

it( 'searches products, customers, promotions, and coupons', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view', 'customer.viewAny', 'customer.view', 'promotion.viewAny', 'promotion.view', 'coupon.viewAny', 'coupon.view' ] );
    $mug       = Product::factory()->create( [ 'name' => 'Linen Mug', 'sku' => 'MUG-LIN' ] );
    $customer  = Customer::factory()->create( [ 'first_name' => 'Linus', 'last_name' => 'Pauling', 'email' => 'linus@example.test' ] );
    $promotion = Promotion::factory()->create( [ 'name' => 'Linen week' ] );
    Coupon::query()->create( [ 'promotion_id' => $promotion->id, 'code' => 'LINEN10' ] );

    $results = array_column( spotlightResults( 'lin' ), 'link', 'name' );

    expect( $results )->toMatchArray( [
        'Linen Mug'     => route( 'artisanpack.ecommerce.admin.products.edit', [ 'product' => $mug->id ] ),
        'Linus Pauling' => route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $customer->id ] ),
        'Linen week'    => route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id ] ),
        'LINEN10'       => route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id, 'tab' => 'coupons' ] ),
    ] );

    expect( array_column( spotlightResults( 'MUG-LIN' ), 'name' ) )->toContain( 'Linen Mug' )
        ->and( array_column( spotlightResults( 'linus pauling' ), 'name' ) )->toContain( 'Linus Pauling' );
} );

it( 'gates each entity type by its viewAny ability', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );
    Product::factory()->create( [ 'name' => 'Linen Mug' ] );
    Customer::factory()->create( [ 'first_name' => 'Linus' ] );
    Order::factory()->create( [ 'order_number' => 'LIN-1' ] );

    $names = array_column( spotlightResults( 'lin' ), 'name' );

    expect( $names )->toContain( 'Linen Mug' )
        ->not->toContain( 'Linus' )
        ->not->toContain( 'Order #LIN-1' );
} );

it( 'caps the results per type at the configured limit', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );
    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.limit', 2 );
    Product::factory()->count( 4 )->sequence( fn ( $sequence ) => [ 'name' => 'Mug ' . $sequence->index ] )->create();

    expect( spotlightResults( 'mug' ) )->toHaveCount( 2 );

    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.limit', 999 );

    expect( AdminSpotlight::limit() )->toBe( AdminSpotlight::MAX_LIMIT );
} );

it( 'runs one query per provider', function (): void {
    grantAbilities( [ 'order.viewAny', 'order.view', 'product.viewAny', 'product.view', 'customer.viewAny', 'customer.view', 'promotion.viewAny', 'promotion.view', 'coupon.viewAny', 'coupon.view' ] );
    Product::factory()->count( 3 )->create( [ 'name' => 'Mug' ] );
    Order::factory()->count( 3 )->create();

    DB::enableQueryLog();
    AdminSpotlight::search( 'mug', $this->user );
    $tables  = collect( [ Order::class, Product::class, Customer::class, Promotion::class, Coupon::class ] )
        ->map( static fn ( string $model ): string => preg_quote( ( new $model() )->getTable(), '/' ) )
        ->implode( '|' );
    $queries = collect( DB::getQueryLog() )->pluck( 'query' )
        ->filter( static fn ( string $sql ): bool => 1 === preg_match( '/from "(' . $tables . ')"/', $sql ) );
    DB::disableQueryLog();

    expect( $queries )->toHaveCount( 5 );
} );

it( 'offers new product and navigation actions the user may take', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create', 'promotion.viewAny', 'promotion.view' ] );

    $results = array_column( AdminSpotlight::search( 'new', $this->user ), 'link', 'name' );

    expect( $results )->toHaveKey( 'New product' )
        ->and( $results['New product'] )->toBe( route( 'artisanpack.ecommerce.admin.products.create' ) )
        ->not->toHaveKey( 'New promotion' );

    expect( array_column( AdminSpotlight::search( 'go categ', $this->user ), 'name' ) )->toBe( [ 'Go to Categories' ] )
        ->and( array_column( AdminSpotlight::search( 'shipping', $this->user ), 'name' ) )->not->toContain( 'Go to Shipping' );
} );

it( 'is forbidden to a user who cannot open the admin, and empty for an empty search', function (): void {
    Product::factory()->create( [ 'name' => 'Mug' ] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.spotlight', [ 'search' => 'mug' ] ) )->assertForbidden();

    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    expect( spotlightResults( '   ' ) )->toBe( [] )
        ->and( spotlightGroups( '' ) )->toBe( [] )
        ->and( AdminSpotlight::search( '', $this->user ) )->toBe( [] );

    $this->getJson( route( 'artisanpack.ecommerce.admin.spotlight' ) )->assertOk()->assertExactJson( [] );
} );

it( 'turns guests away', function (): void {
    auth()->logout();

    $this->getJson( route( 'artisanpack.ecommerce.admin.spotlight', [ 'search' => 'mug' ] ) )->assertUnauthorized();
} );

it( 'runs the host\'s 2FA / verified middleware before answering', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.admin.middleware', [ 'web', 'auth', Tests\Fixtures\Http\RequireVerifiedName::class ] );
    require __DIR__ . '/../../../routes/admin.php';
    Illuminate\Support\Facades\Route::getRoutes()->refreshNameLookups();

    grantAbilities( [ 'order.viewAny', 'order.view' ] );
    Order::factory()->create( [ 'order_number' => 'SECRET01' ] );

    $this->actingAs( makeUser( [ 'name' => 'Unverified' ] ) );
    $this->getJson( route( 'artisanpack.ecommerce.admin.spotlight', [ 'search' => 'SECRET01' ] ) )->assertForbidden();

    $this->actingAs( makeUser( [ 'name' => 'Verified Admin' ] ) );

    expect( array_column( spotlightResults( 'SECRET01' ), 'name' ) )->not->toBeEmpty();
} );

it( 'truncates an over-long search instead of failing', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );
    Product::factory()->create( [ 'name' => 'Mug' ] );

    expect( spotlightResults( str_repeat( 'x', 5000 ) ) )->toBe( [] );
} );

it( 'answers nothing and shares no palette when it is disabled', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );
    Product::factory()->create( [ 'name' => 'Mug' ] );
    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.enabled', false );

    expect( spotlightResults( 'mug' ) )->toBe( [] );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page->where( 'ecommerceAdmin.spotlight', null ) );
} );

it( 'shares the palette: its search route, shortcuts and the actions group', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
        ->assertInertia( fn ( Assert $page ) => $page
            ->where( 'ecommerceAdmin.spotlight.url', '/ecommerce-admin/spotlight' )
            ->where( 'ecommerceAdmin.spotlight.shortcut', 'meta.k' )
            ->where( 'ecommerceAdmin.spotlight.paletteShortcut', 'mod+k' )
            ->where( 'ecommerceAdmin.spotlight.ariaShortcut', 'Meta+K' )
            ->where( 'ecommerceAdmin.spotlight.actions.id', 'actions' )
            ->where( 'ecommerceAdmin.spotlight.actions.label', 'Actions' )
            ->where( 'ecommerceAdmin.spotlight.actions.items.0.name', 'New product' )
            ->where( 'ecommerceAdmin.spotlight.actions.items.0.icon', 'plus' )
            ->where( 'ecommerceAdmin.spotlight.actions.items.0.keywords', [ 'add', 'create' ] ) );
} );

it( 'reads a configured shortcut and refuses a malformed one', function (): void {
    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.shortcut', 'ctrl.slash' );

    expect( AdminSpotlight::paletteShortcut() )->toBe( 'ctrl+/' )
        ->and( AdminSpotlight::ariaShortcut() )->toBe( 'Ctrl+Slash' );

    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.shortcut', 'meta.k" onclick="x' );

    expect( AdminSpotlight::shortcut() )->toBe( 'meta.k' )
        ->and( AdminSpotlight::paletteShortcut() )->toBe( 'mod+k' );
} );

it( 'accepts providers through the extension filter and drops invalid ones', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static function ( array $providers ): array {
        unset( $providers['products'] );

        $providers['subscriptions'] = new class implements SpotlightProvider {
            public function ability(): ?string
            {
                return 'product.viewAny';
            }

            public function search( string $search, Authenticatable $user, int $limit ): array
            {
                return [
                    [ 'name' => 'Subscription for ' . $search, 'link' => '/subscriptions/1', 'icon' => '<script>alert(1)</script>' ],
                    [ 'name' => 'Missing link' ],
                ];
            }
        };
        $providers['locked'] = new class implements SpotlightProvider {
            public function ability(): ?string
            {
                return 'subscription.viewAny';
            }

            public function search( string $search, Authenticatable $user, int $limit ): array
            {
                return [ [ 'name' => 'Should not show', 'link' => '/nope' ] ];
            }
        };
        $providers['junk'] = 'not-a-provider';

        return $providers;
    } );

    Product::factory()->create( [ 'name' => 'Mug' ] );

    $results = spotlightResults( 'mug' );

    expect( array_column( $results, 'name' ) )->toBe( [ 'Subscription for mug' ] )
        ->and( $results[0]['icon'] )->toBeNull()
        ->and( array_keys( AdminSpotlight::providers() ) )->toBe( [ 'orders', 'customers', 'promotions', 'coupons', 'actions', 'subscriptions', 'locked' ] );
} );

it( 'drops records the user may not view, and coupons without promotion access', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    Gate::define( 'ecommerce.product.view', static fn ( $user, $product = null ): bool => 'Secret Mug' !== $product?->name );
    Product::factory()->create( [ 'name' => 'Open Mug' ] );
    Product::factory()->create( [ 'name' => 'Secret Mug' ] );
    $promotion = Promotion::factory()->create();
    Coupon::query()->create( [ 'promotion_id' => $promotion->id, 'code' => 'MUG10' ] );

    expect( array_column( spotlightResults( 'mug' ), 'name' ) )->toBe( [ 'Open Mug' ] );
} );

it( 'stops answering a user who searches too often', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );
    Product::factory()->create( [ 'name' => 'Mug' ] );

    Illuminate\Support\Facades\RateLimiter::increment( 'ecommerce-admin-spotlight:' . $this->user->getAuthIdentifier(), 60, AdminSpotlight::SEARCHES_PER_MINUTE );

    expect( spotlightResults( 'mug' ) )->toBe( [] );
} );

it( 'lists a coupon only when the user may view its promotion', function (): void {
    grantAbilities( [ 'promotion.viewAny' ] );
    Gate::define( 'ecommerce.promotion.view', static fn ( $user, $promotion = null ): bool => 'Hidden sale' !== $promotion?->name );
    Coupon::query()->create( [ 'promotion_id' => Promotion::factory()->create( [ 'name' => 'Open sale' ] )->id, 'code' => 'OPEN10' ] );
    Coupon::query()->create( [ 'promotion_id' => Promotion::factory()->create( [ 'name' => 'Hidden sale' ] )->id, 'code' => 'HIDE10' ] );

    expect( array_column( spotlightResults( '10' ), 'name' ) )->toBe( [ 'OPEN10' ] );
} );

it( 'drops result links that are not relative or on the app\'s host', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    config()->set( 'app.url', 'https://shop.example.test' );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static fn ( array $providers ): array => [ 'links' => new class implements SpotlightProvider {
        public function ability(): ?string
        {
            return null;
        }

        public function search( string $search, Authenticatable $user, int $limit ): array
        {
            return [
                [ 'name' => 'Script', 'link' => 'javascript:alert(1)' ],
                [ 'name' => 'Data', 'link' => 'data:text/html,hi' ],
                [ 'name' => 'Elsewhere', 'link' => 'https://evil.example/' ],
                [ 'name' => 'Protocol-relative', 'link' => '//evil.example/' ],
                [ 'name' => 'Backslash', 'link' => '/\\evil.example/' ],
                [ 'name' => 'Relative', 'link' => '/ecommerce-admin/orders' ],
                [ 'name' => 'App URL', 'link' => 'https://shop.example.test/ecommerce-admin/orders' ],
            ];
        }
    } ] );

    expect( array_column( AdminSpotlight::search( 'x', $this->user ), 'name' ) )->toBe( [ 'Relative', 'App URL' ] );
} );

it( 'cuts a provider that ignores the limit at RESULTS_PER_LIMIT times it', function (): void {
    grantAbilities( [ 'product.viewAny' ] );
    config()->set( 'artisanpack.ecommerce-admin-inertia.spotlight.limit', 2 );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static fn ( array $providers ): array => [ 'greedy' => new class implements SpotlightProvider {
        public function ability(): ?string
        {
            return null;
        }

        public function search( string $search, Authenticatable $user, int $limit ): array
        {
            return array_map( static fn ( int $index ): array => [ 'name' => 'Result ' . $index, 'link' => '/ecommerce-admin/orders' ], range( 1, 500 ) );
        }
    } ] );

    expect( AdminSpotlight::search( 'x', $this->user ) )->toHaveCount( 2 * AdminSpotlight::RESULTS_PER_LIMIT )
        ->and( AdminSpotlight::RESULTS_PER_LIMIT )->toBe( 3 );
} );

it( 'names result icons from the design system, never markup', function (): void {
    expect( AdminSpotlight::icon( 'o-user' ) )->toBe( 'user' )
        ->and( AdminSpotlight::icon( 'message-square' ) )->toBe( 'message-square' )
        ->and( AdminSpotlight::icon( 'o-shopping-bag' ) )->toBe( 'shopping-bag' )
        ->and( AdminSpotlight::icon( 'o-academic-cap' ) )->toBeNull()
        ->and( AdminSpotlight::icon( '<svg onload=x>' ) )->toBeNull()
        ->and( AdminSpotlight::icon( null ) )->toBeNull()
        ->and( AdminSpotlight::searchIcon( 'o-plus' ) )->toBe( 'plus' );
} );

it( 'groups the route\'s results by provider, labeled, in provider order', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view', 'customer.viewAny', 'customer.view' ] );
    Product::factory()->create( [ 'name' => 'Linen Mug' ] );
    Customer::factory()->create( [ 'first_name' => 'Linus', 'last_name' => 'Pauling' ] );

    $groups = spotlightGroups( 'lin' );

    expect( array_column( $groups, 'label', 'id' ) )->toBe( [ 'products' => 'Products', 'customers' => 'Customers' ] )
        ->and( array_column( $groups[0]['items'], 'name' ) )->toBe( [ 'Linen Mug' ] )
        ->and( $groups[0]['items'][0]['icon'] )->toBe( 'box' );
} );

it( 'lists the actions in the shared prop and leaves them out of the route', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view', 'product.create' ] );

    $group = AdminSpotlight::actionGroup( $this->user );

    expect( $group )->toMatchArray( [ 'id' => 'actions', 'label' => 'Actions' ] )
        ->and( array_column( $group['items'], 'name' ) )->toContain( 'New product', 'Go to Products' )
        ->and( array_column( spotlightResults( 'new product' ), 'name' ) )->not->toContain( 'New product' );
} );

it( 'searches the actions on the route when the actions provider was replaced', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static function ( array $providers ): array {
        $providers['actions'] = new class implements SpotlightProvider {
            public function ability(): ?string
            {
                return null;
            }

            public function search( string $search, Authenticatable $user, int $limit ): array
            {
                return [ [ 'name' => 'Custom action', 'link' => '/custom' ] ];
            }

            public function label(): string
            {
                return 'Shortcuts';
            }
        };

        return $providers;
    } );

    expect( AdminSpotlight::actionGroup( $this->user ) )->toBeNull()
        ->and( array_column( spotlightGroups( 'x' ), 'label', 'id' ) )->toBe( [ 'actions' => 'Actions' ] );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static function ( array $providers ): array {
        $providers['bookings'] = $providers['actions'];

        return $providers;
    }, 20 );

    expect( AdminSpotlight::groupLabel( 'bookings', AdminSpotlight::providers()['bookings'] ) )->toBe( 'Shortcuts' )
        ->and( AdminSpotlight::groupLabel( 'gift-cards', AdminSpotlight::providers()['orders'] ) )->toBe( 'Gift Cards' );
} );

it( 'leaves create actions the user may not take out of the actions group', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    $names = array_column( AdminSpotlight::actionGroup( $this->user )['items'], 'name' );

    expect( $names )->toContain( 'Go to Products' )
        ->not->toContain( 'New product' )
        ->not->toContain( 'New promotion' );
} );

it( 'keeps a subclassed actions provider in the searched results', function (): void {
    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    addFilter( AdminSpotlight::PROVIDERS_FILTER, static function ( array $providers ): array {
        $providers['actions'] = new class extends ActionsProvider {
            public function search( string $search, Authenticatable $user, int $limit ): array
            {
                return [ [ 'name' => 'Extra action', 'link' => '/extra' ] ];
            }
        };

        return $providers;
    } );

    expect( AdminSpotlight::actionsProvider( $this->user ) )->toBeNull()
        ->and( AdminSpotlight::actionGroup( $this->user ) )->toBeNull()
        ->and( array_column( spotlightResults( 'x' ), 'name' ) )->toContain( 'Extra action' );
} );

it( 'does not count searches toward the mutation limiter', function (): void {
    config()->set( 'artisanpack.ecommerce.rate_limits.admin.mutate.per_user', 1 );
    grantAbilities( [ 'product.viewAny', 'product.view' ] );

    foreach ( range( 1, 3 ) as $attempt ) {
        $this->getJson( route( 'artisanpack.ecommerce.admin.spotlight', [ 'search' => 'mug' ] ) )->assertOk();
    }
} );
