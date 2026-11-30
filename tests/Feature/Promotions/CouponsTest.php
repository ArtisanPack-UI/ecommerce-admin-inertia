<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ActivityLogEntry;
use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\CouponsPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

beforeEach( function (): void {
    grantAbilities( [ 'promotion.viewAny', 'promotion.view', 'promotion.update', 'coupon.create', 'coupon.update', 'coupon.delete' ] );
    $this->actingAs( makeUser() );

    $this->promotion = Promotion::factory()->coupon()->create( [ 'key' => 'welcome', 'times_used' => 3 ] );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.coupons.usage' );
} );

/**
 * The coupons prop of a promotion's form.
 *
 * @param  Promotion             $promotion  The promotion.
 * @param  array<string, mixed>  $query      Query parameters.
 *
 * @return array<string, mixed>
 */
function couponsProp( Promotion $promotion, array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.promotions.edit', [ 'promotion' => $promotion->id, 'tab' => 'coupons' ] + $query ) )->assertOk() )['coupons'];
}

/**
 * The delete token the coupons prop gives one code.
 *
 * @param  Promotion  $promotion  The promotion.
 * @param  Coupon     $coupon     The code.
 *
 * @return string
 */
function couponToken( Promotion $promotion, Coupon $coupon ): string
{
    return (string) collect( couponsProp( $promotion )['codes'] )->firstWhere( 'id', $coupon->id )['deleteToken'];
}

/**
 * A coupons route.
 *
 * @param  string                $name        The route name after `promotions.coupons.`.
 * @param  Promotion             $promotion   The promotion.
 * @param  array<string, mixed>  $parameters  Extra route parameters.
 *
 * @return string
 */
function couponsRoute( string $name, Promotion $promotion, array $parameters = [] ): string
{
    return route( 'artisanpack.ecommerce.admin.promotions.coupons.' . $name, [ 'promotion' => $promotion->id ] + $parameters );
}

it( 'lists the promotion\'s codes and how many there are', function (): void {
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'WELCOME10' ] );
    Coupon::factory()->create( [ 'code' => 'SOMEONEELSE' ] );

    $props = couponsProp( $this->promotion );

    expect( array_column( $props['codes'], 'code' ) )->toBe( [ 'WELCOME10' ] )
        ->and( $props )->toMatchArray( [ 'isCoupon' => true, 'total' => 1, 'totalLabel' => '1 code in all', 'timesUsed' => 3, 'showUses' => false ] )
        ->and( $props['codes'][0] )->toMatchArray( [
            'id'        => $coupon->id,
            'uses'      => null,
            'updateUrl' => couponsRoute( 'update', $this->promotion, [ 'coupon' => $coupon->id ] ),
            'deleteUrl' => couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $coupon->id ] ),
        ] )
        ->and( $props['urls'] )->toBe( [
            'store'    => couponsRoute( 'store', $this->promotion ),
            'generate' => couponsRoute( 'generate', $this->promotion ),
            'export'   => couponsRoute( 'export', $this->promotion ),
        ] )
        ->and( $props['codes'][0]['deleteToken'] )->toBeString()
        ->and( $props )->not->toHaveKey( 'deleteToken' );
} );

it( 'adds a code, normalized', function (): void {
    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => '  welcome10 ' ] )->assertSessionHasNoErrors();

    expect( Coupon::query()->where( 'promotion_id', $this->promotion->id )->pluck( 'code' )->all() )->toBe( [ 'WELCOME10' ] )
        ->and( queuedToasts() )->toContain( 'Code WELCOME10 added.' );
} );

it( 'keeps codes unique across the store', function (): void {
    Coupon::factory()->create( [ 'code' => 'WELCOME10' ] );

    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => 'Welcome10' ] )
        ->assertSessionHasErrors( [ 'code' => 'That code is already in use, on this or another promotion.' ] );
} );

it( 'validates the code', function ( string $code ): void {
    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => $code ] )->assertSessionHasErrors( 'code' );

    expect( Coupon::query()->count() )->toBe( 0 );
} )->with( [
    'blank'       => [ '   ' ],
    'spaces'      => [ 'HELLO THERE' ],
    'punctuation' => [ 'SAVE!' ],
    'too long'    => [ str_repeat( 'A', 81 ) ],
] );

it( 'renames a code', function (): void {
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'WELCOM10' ] );

    $this->patch( couponsRoute( 'update', $this->promotion, [ 'coupon' => $coupon->id ] ), [ 'code' => 'welcome10' ] )->assertSessionHasNoErrors();

    expect( $coupon->fresh()->code )->toBe( 'WELCOME10' )
        ->and( queuedToasts() )->toContain( 'Code renamed to WELCOME10.' );
} );

it( 'keeps its own code when renamed to the same text', function (): void {
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'SAME' ] );

    $this->patch( couponsRoute( 'update', $this->promotion, [ 'coupon' => $coupon->id ] ), [ 'code' => 'same' ] )->assertSessionHasNoErrors();
} );

it( 'ignores codes from other promotions', function (): void {
    $other = Coupon::factory()->create( [ 'code' => 'NOTYOURS' ] );

    $this->patch( couponsRoute( 'update', $this->promotion, [ 'coupon' => $other->id ] ), [ 'code' => 'MINE' ] )->assertSessionHasNoErrors();
    $this->delete( couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $other->id ] ), [ 'token' => 'forged' ] );

    expect( $other->fresh()->code )->toBe( 'NOTYOURS' );
} );

it( 'deletes a leaked code with the action token, once', function (): void {
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'LEAKED' ] );

    $this->delete( couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $coupon->id ] ) );

    expect( Coupon::query()->whereKey( $coupon->id )->exists() )->toBeTrue();

    $token = couponToken( $this->promotion, $coupon );

    $this->delete( couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $coupon->id ] ), [ 'token' => $token ] );

    expect( Coupon::query()->whereKey( $coupon->id )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'Code LEAKED deleted. It no longer works at checkout.' );
} );

it( 'scopes the delete token to its promotion', function (): void {
    $other  = Promotion::factory()->coupon()->create();
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $other->id, 'code' => 'OTHERS' ] );

    $mine = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'MINE1' ] );

    $this->delete( couponsRoute( 'destroy', $other, [ 'coupon' => $coupon->id ] ), [ 'token' => couponToken( $this->promotion, $mine ) ] );

    expect( Coupon::query()->whereKey( $coupon->id )->exists() )->toBeTrue();
} );

it( 'generates unique codes from the unambiguous alphabet', function (): void {
    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => 500, 'prefix' => 'fall-', 'length' => 6 ] )->assertSessionHasNoErrors();

    $codes = Coupon::query()->where( 'promotion_id', $this->promotion->id )->pluck( 'code' );

    expect( $codes )->toHaveCount( 500 )
        ->and( $codes->unique() )->toHaveCount( 500 )
        ->and( $codes->every( static fn ( string $code ): bool => 1 === preg_match( '/^FALL-[' . CouponsPresenter::ALPHABET . ']{6}$/', $code ) ) )->toBeTrue()
        ->and( ActivityLogEntry::query()->where( 'event_type', 'coupons.generated' )->value( 'payload' ) )->toMatchArray( [ 'count' => 500, 'prefix' => 'FALL-' ] )
        ->and( queuedToasts() )->toContain( '500 codes generated.' );
} );

it( 'validates the generate settings', function (): void {
    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => CouponsPresenter::MAX_GENERATE + 1, 'prefix' => 'no spaces', 'length' => 3 ] )
        ->assertSessionHasErrors( [ 'count', 'prefix', 'length' ] );

    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => 1, 'prefix' => str_repeat( 'A', 20 ), 'length' => 32 ] )->assertSessionHasNoErrors();
    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => 1, 'prefix' => str_repeat( 'A', 20 ), 'length' => 32 ] )->assertSessionHasNoErrors();

    expect( Coupon::query()->where( 'promotion_id', $this->promotion->id )->count() )->toBe( 2 );
} );

it( 'exports the codes to CSV, in code order', function (): void {
    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'B-CODE' ] );
    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'A-CODE' ] );

    $response = $this->get( couponsRoute( 'export', $this->promotion ) )->assertOk();
    $content  = $response->streamedContent();

    expect( (string) $response->headers->get( 'content-disposition' ) )->toContain( 'coupons-welcome-' )
        ->and( strpos( $content, 'A-CODE' ) )->toBeLessThan( strpos( $content, 'B-CODE' ) )
        ->and( $content )->toContain( 'Code' );
} );

it( 'lets a user who may view the promotion export the codes the list already shows', function (): void {
    Gate::define( 'ecommerce.promotion.update', static fn (): bool => false );

    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'LISTED' ] );

    $props = couponsProp( $this->promotion );

    expect( array_column( $props['codes'], 'code' ) )->toBe( [ 'LISTED' ] )
        ->and( $props['can']['export'] )->toBeTrue();

    expect( $this->get( couponsRoute( 'export', $this->promotion ) )->assertOk()->streamedContent() )->toContain( 'LISTED' );
} );

it( 'needs update on the promotion to add or generate codes', function (): void {
    Gate::define( 'ecommerce.promotion.update', static fn (): bool => false );

    $props = couponsProp( $this->promotion );

    expect( $props['can']['create'] )->toBeFalse()
        ->and( $props['urls']['store'] )->toBeNull()
        ->and( $props['urls']['generate'] )->toBeNull();

    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => 'MINTED' ] )->assertForbidden();
    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => 1000, 'length' => 8 ] )->assertForbidden();

    expect( Coupon::query()->count() )->toBe( 0 );
} );

it( 'refuses to add codes to an automatic promotion', function (): void {
    $automatic = Promotion::factory()->create( [ 'source_type' => Promotion::SOURCE_AUTOMATIC ] );

    $this->post( couponsRoute( 'store', $automatic ), [ 'code' => 'SPRING' ] )->assertSessionHasErrors( 'code' );
    $this->post( couponsRoute( 'generate', $automatic ), [ 'count' => 5, 'length' => 8 ] )->assertSessionHasErrors( 'count' );

    expect( Coupon::query()->where( 'promotion_id', $automatic->id )->count() )->toBe( 0 );
} );

it( 'searches codes, escaping LIKE wildcards', function (): void {
    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'SPRING_10' ] );
    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'SPRINGX10' ] );

    $props = couponsProp( $this->promotion, [ 'code' => 'g_1' ] );

    expect( array_column( $props['codes'], 'code' ) )->toBe( [ 'SPRING_10' ] )
        ->and( $props['search'] )->toBe( 'G_1' )
        ->and( $props['total'] )->toBe( 2 );
} );

it( 'pages the codes', function (): void {
    Coupon::factory()->count( CouponsPresenter::PER_PAGE + 1 )->create( [ 'promotion_id' => $this->promotion->id ] );

    $props = couponsProp( $this->promotion, [ 'codes-page' => 2 ] );

    expect( $props['codes'] )->toHaveCount( 1 )
        ->and( $props['pagination'] )->toMatchArray( [ 'currentPage' => 2, 'lastPage' => 2, 'total' => CouponsPresenter::PER_PAGE + 1 ] );
} );

it( 'shows per-code uses when something records them', function (): void {
    Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'TRACKED' ] );

    addFilter( 'ap.ecommerceAdminInertia.coupons.usage', static fn ( array $counts ): array => [ 'TRACKED' => 7 ] );

    $props = couponsProp( $this->promotion );

    expect( $props['showUses'] )->toBeTrue()
        ->and( $props['codes'][0]['uses'] )->toBe( 7 );
} );

it( 'refuses writes without the coupon abilities', function (): void {
    $coupon = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id ] );

    Gate::define( 'ecommerce.coupon.create', static fn (): bool => false );
    Gate::define( 'ecommerce.coupon.update', static fn (): bool => false );
    Gate::define( 'ecommerce.coupon.delete', static fn (): bool => false );

    $props = couponsProp( $this->promotion );

    expect( $props['can'] )->toMatchArray( [ 'create' => false, 'update' => false, 'delete' => false ] )
        ->and( $props['codes'][0]['deleteToken'] )->toBeNull()
        ->and( $props['codes'][0]['updateUrl'] )->toBeNull()
        ->and( $props['codes'][0]['deleteUrl'] )->toBeNull();

    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => 'NEW' ] )->assertForbidden();
    $this->patch( couponsRoute( 'update', $this->promotion, [ 'coupon' => $coupon->id ] ), [ 'code' => 'NEW' ] )->assertForbidden();
    $this->delete( couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $coupon->id ] ) )->assertForbidden();

    expect( Coupon::query()->whereKey( $coupon->id )->exists() )->toBeTrue();
} );

it( 'is denied without promotion.view, and answers 404 only to users who may list promotions', function (): void {
    Gate::define( 'ecommerce.promotion.view', static fn (): bool => false );

    $this->get( couponsRoute( 'export', $this->promotion ) )->assertForbidden();

    $this->post( route( 'artisanpack.ecommerce.admin.promotions.coupons.store', [ 'promotion' => 999 ] ), [ 'code' => 'X' ] )->assertNotFound();

    Gate::define( 'ecommerce.promotion.viewAny', static fn (): bool => false );

    $this->post( route( 'artisanpack.ecommerce.admin.promotions.coupons.store', [ 'promotion' => 999 ] ), [ 'code' => 'X' ] )->assertForbidden();
} );

it( 'reports a code taken by a concurrent request instead of failing', function (): void {
    Coupon::creating( static function ( Coupon $coupon ): void {
        if ( 'RACED' === $coupon->code && ! Coupon::query()->where( 'code', 'RACED' )->exists() ) {
            DB::table( ( new Coupon() )->getTable() )->insert( [ 'promotion_id' => $coupon->promotion_id, 'code' => 'RACED', 'created_at' => now(), 'updated_at' => now() ] );
        }
    } );

    $this->post( couponsRoute( 'store', $this->promotion ), [ 'code' => 'raced' ] )->assertSessionHasErrors( 'code' );

    expect( Coupon::query()->where( 'code', 'RACED' )->count() )->toBe( 1 );
} );

it( 'refuses one code\'s delete token for another code of the promotion', function (): void {
    $first  = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'FIRST1' ] );
    $second = Coupon::factory()->create( [ 'promotion_id' => $this->promotion->id, 'code' => 'SECOND1' ] );

    $this->delete( couponsRoute( 'destroy', $this->promotion, [ 'coupon' => $second->id ] ), [ 'token' => couponToken( $this->promotion, $first ) ] );

    expect( Coupon::query()->whereKey( [ $first->id, $second->id ] )->count() )->toBe( 2 );
} );

it( 'refuses a prefix that does not start with a letter or number', function ( string $prefix ): void {
    $this->post( couponsRoute( 'generate', $this->promotion ), [ 'count' => 1, 'prefix' => $prefix, 'length' => 8 ] )
        ->assertSessionHasErrors( [ 'prefix' => 'Use only letters, numbers, hyphens, and underscores, starting with a letter or number.' ] );

    expect( Coupon::query()->where( 'promotion_id', $this->promotion->id )->count() )->toBe( 0 );
} )->with( [ 'hyphen' => '-SALE', 'underscore' => '_SALE' ] );
