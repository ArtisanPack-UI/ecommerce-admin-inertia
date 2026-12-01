<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionUsage;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\PromotionPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\PromotionsQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    Carbon::setTestNow( '2026-10-01 12:00:00' );

    grantAbilities( [ 'promotion.viewAny', 'promotion.view', 'promotion.create', 'promotion.update', 'promotion.delete' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    Carbon::setTestNow();
} );

/**
 * The promotions list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function promotionsPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.promotions.index', $query ) )->assertOk() );
}

/**
 * A row of the promotions list, by promotion name.
 *
 * @param  string                $name   The promotion name.
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>|null
 */
function promotionsRow( string $name, array $query = [] ): ?array
{
    return collect( promotionsPage( $query )['table']['rows'] )->firstWhere( 'label', $name );
}

/**
 * Posts a bulk action on the promotions table.
 *
 * @param  array<string, mixed>  $data  The request data.
 *
 * @return Illuminate\Testing\TestResponse
 */
function promotionsBulk( array $data ): Illuminate\Testing\TestResponse
{
    return test()->post( route( 'artisanpack.ecommerce.admin.promotions.bulk' ), $data );
}

/**
 * The delete action's token.
 *
 * @return string
 */
function promotionsDeleteToken(): string
{
    return (string) collect( promotionsPage()['table']['bulkActions'] )->firstWhere( 'key', 'delete' )['token'];
}

it( 'renders the promotions table with source, state, window, uses, priority and exclusivity', function (): void {
    Promotion::factory()->create( [
        'name'              => 'Black Friday',
        'source_type'       => 'automatic',
        'starts_at'         => Carbon::parse( '2026-11-27 00:00' ),
        'ends_at'           => Carbon::parse( '2026-11-30 23:59' ),
        'usage_limit_total' => 500,
        'priority'          => 5,
        'is_exclusive'      => true,
    ] );
    Promotion::factory()->create( [ 'name' => 'Welcome', 'source_type' => 'coupon', 'times_used' => 12 ] );

    $this->get( route( 'artisanpack.ecommerce.admin.promotions.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Promotions/Index' )
            ->where( 'table.caption', 'Promotions' )
            ->where( 'table.urls.bulk', route( 'artisanpack.ecommerce.admin.promotions.bulk' ) )
            ->where( 'createUrl', route( 'artisanpack.ecommerce.admin.promotions.create' ) )
            ->etc() );

    $props   = promotionsPage();
    $friday  = collect( $props['table']['rows'] )->firstWhere( 'label', 'Black Friday' )['cells'];
    $welcome = collect( $props['table']['rows'] )->firstWhere( 'label', 'Welcome' )['cells'];

    expect( array_column( $props['table']['columns'], 'key' ) )->toBe( [ 'name', 'source', 'state', 'window', 'uses', 'priority', 'exclusive' ] )
        ->and( array_column( $props['table']['filters'], 'key' ) )->toBe( [ 'state', 'source_type', 'exclusive' ] )
        ->and( array_column( $props['table']['bulkActions'], 'key' ) )->toBe( [ 'activate', 'deactivate', 'delete', 'export' ] )
        ->and( $friday['source'] )->toMatchArray( [ 'source' => 'automatic', 'label' => 'Automatic', 'icon' => 'zap' ] )
        ->and( $friday['state'] )->toMatchArray( [ 'state' => 'scheduled', 'label' => 'Scheduled', 'color' => 'info' ] )
        ->and( $friday['window'] )->toContain( 'November 27, 2026' )
        ->and( $friday['uses'] )->toBe( '0 / 500' )
        ->and( $friday['priority'] )->toBe( '5' )
        ->and( $friday['exclusive'] )->toBe( [ 'exclusive' => true, 'label' => 'Exclusive' ] )
        ->and( $welcome['source'] )->toMatchArray( [ 'label' => 'Coupon code', 'icon' => 'tag' ] )
        ->and( $welcome['state']['label'] )->toBe( 'Active' )
        ->and( $welcome['window'] )->toBe( 'Always' )
        ->and( $welcome['uses'] )->toBe( '12' )
        ->and( $welcome['exclusive'] )->toBe( [ 'exclusive' => false, 'label' => 'Not exclusive' ] );
} );

it( 'shows the code count under coupon promotions only and links each name to its form', function (): void {
    $coupon = Promotion::factory()->create( [ 'name' => 'Welcome', 'source_type' => 'coupon' ] );
    Coupon::factory()->count( 2 )->create( [ 'promotion_id' => $coupon->id ] );
    Promotion::factory()->create( [ 'name' => 'Free shipping', 'source_type' => 'automatic' ] );

    $welcome = promotionsRow( 'Welcome' );
    $url     = route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $coupon->id ] );

    expect( $welcome['cells']['name'] )->toBe( [ 'name' => 'Welcome', 'url' => $url, 'codes' => '2 codes' ] )
        ->and( $welcome['url'] )->toBe( $url )
        ->and( promotionsRow( 'Free shipping' )['cells']['name']['codes'] )->toBeNull();
} );

it( 'reads uses as "used / limit" only when there is a limit, with thousands separators', function (): void {
    $limited   = Promotion::factory()->make( [ 'times_used' => 128, 'usage_limit_total' => 500 ] );
    $unlimited = Promotion::factory()->make( [ 'times_used' => 1204, 'usage_limit_total' => null ] );

    expect( PromotionPresenter::usesCount( $limited ) )->toBe( '128 / 500' )
        ->and( PromotionPresenter::usesCount( $unlimited ) )->toBe( '1,204' );
} );

it( 'groups the uses count in the interface locale', function (): void {
    $limited = Promotion::factory()->create( [ 'times_used' => 1204, 'usage_limit_total' => 5000 ] );

    app()->setLocale( 'de' );

    expect( PromotionPresenter::usesCount( $limited ) )->toBe( '1.204 / 5.000' );
} );

it( 'labels a switched-off promotion "Switched off"', function (): void {
    Promotion::factory()->create( [ 'name' => 'Off', 'is_active' => false ] );

    expect( PromotionPresenter::stateLabel( 'disabled' ) )->toBe( 'Switched off' )
        ->and( promotionsRow( 'Off' )['cells']['state'] )->toMatchArray( [ 'state' => 'disabled', 'label' => 'Switched off', 'color' => 'warning', 'typeLabel' => 'Promotion state:' ] );
} );

it( 'works out each state', function (): void {
    $state = static fn ( array $attributes ): string => PromotionsQuery::state( Promotion::factory()->make( $attributes ) );

    expect( $state( [] ) )->toBe( 'active' )
        ->and( $state( [ 'is_active' => false ] ) )->toBe( 'disabled' )
        ->and( $state( [ 'starts_at' => Carbon::now()->addDay() ] ) )->toBe( 'scheduled' )
        ->and( $state( [ 'ends_at' => Carbon::now() ] ) )->toBe( 'expired' )
        ->and( $state( [ 'starts_at' => Carbon::now()->subDay(), 'ends_at' => Carbon::now()->addDay() ] ) )->toBe( 'active' )
        ->and( $state( [ 'is_active' => false, 'ends_at' => Carbon::now()->subDay() ] ) )->toBe( 'disabled' );
} );

it( 'filters by state, source and exclusivity', function (): void {
    $active    = Promotion::factory()->create( [ 'name' => 'Active one' ] );
    $scheduled = Promotion::factory()->create( [ 'name' => 'Later one', 'starts_at' => Carbon::now()->addWeek() ] );
    $expired   = Promotion::factory()->create( [ 'name' => 'Old one', 'ends_at' => Carbon::now()->subWeek(), 'source_type' => 'coupon' ] );
    $disabled  = Promotion::factory()->create( [ 'name' => 'Off one', 'is_active' => false, 'is_exclusive' => true ] );

    $ids = static fn ( array $filters ): array => ( new PromotionsQuery() )->build( '', $filters )->pluck( 'id' )->sort()->values()->all();

    expect( $ids( [ 'state' => 'active' ] ) )->toBe( [ $active->id ] )
        ->and( $ids( [ 'state' => 'scheduled' ] ) )->toBe( [ $scheduled->id ] )
        ->and( $ids( [ 'state' => 'expired' ] ) )->toBe( [ $expired->id ] )
        ->and( $ids( [ 'state' => 'disabled' ] ) )->toBe( [ $disabled->id ] )
        ->and( $ids( [ 'source_type' => 'coupon' ] ) )->toBe( [ $expired->id ] )
        ->and( $ids( [ 'exclusive' => '1' ] ) )->toBe( [ $disabled->id ] );

    expect( array_column( promotionsPage( [ 'filters' => [ 'state' => 'scheduled' ] ] )['table']['rows'], 'label' ) )->toBe( [ 'Later one' ] );
} );

it( 'searches by name, key and exact coupon code', function (): void {
    $welcome = Promotion::factory()->create( [ 'name' => 'Welcome offer', 'key' => 'welcome', 'source_type' => 'coupon', 'description' => null ] );
    Coupon::factory()->create( [ 'promotion_id' => $welcome->id, 'code' => 'HELLO10' ] );
    Promotion::factory()->create( [ 'name' => 'Summer sale', 'key' => 'summer', 'description' => null ] );

    expect( array_column( promotionsPage( [ 'q' => 'summ' ] )['table']['rows'], 'label' ) )->toBe( [ 'Summer sale' ] )
        ->and( array_column( promotionsPage( [ 'q' => 'hello10' ] )['table']['rows'], 'label' ) )->toBe( [ 'Welcome offer' ] );
} );

it( 'is denied without promotion.viewAny', function (): void {
    Gate::define( 'ecommerce.promotion.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.promotions.index' ) )->assertForbidden();
} );

it( 'links to the new promotion form only with promotion.create', function (): void {
    expect( promotionsPage()['createUrl'] )->toBe( route( 'artisanpack.ecommerce.admin.promotions.create' ) );

    Gate::define( 'ecommerce.promotion.create', static fn (): bool => false );

    expect( promotionsPage()['createUrl'] )->toBeNull();
} );

it( 'asks before deleting, saying the codes stop working, and needs the token', function (): void {
    $promotion = Promotion::factory()->create();
    $delete    = collect( promotionsPage()['table']['bulkActions'] )->firstWhere( 'key', 'delete' );

    expect( $delete['confirm'] )->toContain( 'Their coupon codes stop working at checkout.' )
        ->and( $delete['token'] )->toBeString();

    promotionsBulk( [ 'action' => 'delete', 'selected' => [ (string) $promotion->id ] ] );

    expect( Promotion::query()->whereKey( $promotion->id )->exists() )->toBeTrue();
} );

it( 'switches promotions off early and back on', function (): void {
    $promotion = Promotion::factory()->create();

    promotionsBulk( [ 'action' => 'deactivate', 'selected' => [ (string) $promotion->id ] ] )->assertRedirect();

    expect( $promotion->fresh()->is_active )->toBeFalse()
        ->and( queuedToasts() )->toContain( '1 promotion switched off.' );

    promotionsBulk( [ 'action' => 'activate', 'selected' => [ (string) $promotion->id ] ] );

    expect( $promotion->fresh()->is_active )->toBeTrue();
} );

it( 'deletes unused promotions and keeps used ones', function (): void {
    $unused = Promotion::factory()->create();
    $used   = Promotion::factory()->create();
    PromotionUsage::factory()->create( [ 'promotion_id' => $used->id ] );

    promotionsBulk( [ 'action' => 'delete', 'selected' => [ (string) $unused->id, (string) $used->id ], 'token' => promotionsDeleteToken() ] );

    expect( Promotion::query()->whereKey( $unused->id )->exists() )->toBeFalse()
        ->and( Promotion::query()->whereKey( $used->id )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( '1 promotion was kept.' )
        ->and( queuedToasts() )->toContain( '1 promotion deleted.' );
} );

it( 'refuses to delete without promotion.delete', function (): void {
    $promotion = Promotion::factory()->create();
    $token     = promotionsDeleteToken();

    Gate::define( 'ecommerce.promotion.delete', static fn (): bool => false );

    promotionsBulk( [ 'action' => 'delete', 'selected' => [ (string) $promotion->id ], 'token' => $token ] )->assertForbidden();

    expect( Promotion::query()->whereKey( $promotion->id )->exists() )->toBeTrue()
        ->and( array_column( promotionsPage()['table']['bulkActions'], 'key' ) )->not->toContain( 'delete' );
} );

it( 'skips promotions a per-record policy denies and says so', function (): void {
    $open   = Promotion::factory()->create( [ 'name' => 'Open', 'is_active' => false ] );
    $locked = Promotion::factory()->create( [ 'name' => 'Locked', 'is_active' => false ] );

    addFilter( 'ap.ecommerce.abilities.promotion.update', static fn ( bool $allowed, $user, $request, mixed $subject = null ): bool => $allowed && ! ( $subject instanceof Promotion && $subject->is( $locked ) ), 10, 4 );

    promotionsBulk( [ 'action' => 'activate', 'selected' => [ $open->id, $locked->id ] ] )->assertRedirect();

    removeAllFilters( 'ap.ecommerce.abilities.promotion.update' );

    expect( $open->refresh()->is_active )->toBeTrue()
        ->and( $locked->refresh()->is_active )->toBeFalse()
        ->and( queuedToasts() )->toContain( '1 row skipped because you may not change it.' );
} );

it( 'exports the filtered promotions as CSV', function (): void {
    Promotion::factory()->create( [ 'name' => 'Exported', 'is_exclusive' => true ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.promotions.export' ) )->assertOk()->getContent();

    expect( $csv )->toContain( 'Exported' )->toContain( 'active' );
} );
