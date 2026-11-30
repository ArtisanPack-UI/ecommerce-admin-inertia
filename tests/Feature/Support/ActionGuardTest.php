<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\IdempotencyRecord;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionTokens;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach( function (): void {
    $this->actingAs( makeUser() );
    $this->order  = Order::factory()->create();
    $this->writes = 0;
    $this->write  = function (): string {
        $this->writes++;

        return 'done';
    };
} );

afterEach( function (): void {
    Carbon::setTestNow();
} );

/**
 * The titles of the toasts queued so far.
 *
 * @return array<int, string>
 */
function queuedToastTitles(): array
{
    return array_column( (array) session( Toasts::SESSION_KEY, [] ), 'title' );
}

it( 'mints a signed token with a nonce and issue time', function (): void {
    expect( ActionGuard::issue( 'orders.show', 'refund', $this->order ) )->toMatch( '/^[A-Za-z0-9]{40}\.\d+\.[0-9a-f]{64}$/' );
} );

it( 'runs the write once when the same token is submitted twice', function (): void {
    $token = ActionGuard::issue( 'orders.show', 'refund', $this->order );

    expect( ActionGuard::run( $token, 'orders.show', 'refund', $this->write, $this->order ) )->toBe( 'done' )
        ->and( ActionGuard::run( $token, 'orders.show', 'refund', $this->write, $this->order ) )->toBeNull()
        ->and( $this->writes )->toBe( 1 )
        ->and( IdempotencyRecord::query()->count() )->toBe( 1 )
        ->and( queuedToastTitles() )->toContain( 'That action was already submitted.' );
} );

it( 'runs the write at the caller\'s transaction level, not inside a transaction of its own', function (): void {
    $baseline = DB::transactionLevel();
    $inside   = null;

    ActionGuard::run( ActionGuard::issue( 'orders.show', 'refund' ), 'orders.show', 'refund', static function () use ( &$inside ): void {
        $inside = DB::transactionLevel();
    } );

    expect( $inside )->toBe( $baseline );
} );

it( 'accepts a fresh token for a deliberate second action', function (): void {
    ActionGuard::run( ActionGuard::issue( 'orders.show', 'refund' ), 'orders.show', 'refund', $this->write );
    ActionGuard::run( ActionGuard::issue( 'orders.show', 'refund' ), 'orders.show', 'refund', $this->write );

    expect( $this->writes )->toBe( 2 );
} );

it( 'releases the token when the write fails, so a retry can succeed', function (): void {
    $token = ActionGuard::issue( 'orders.show', 'refund' );

    expect( fn () => ActionGuard::run( $token, 'orders.show', 'refund', static fn () => throw new RuntimeException( 'gateway down' ) ) )->toThrow( RuntimeException::class );
    expect( IdempotencyRecord::query()->count() )->toBe( 0 );

    ActionGuard::run( $token, 'orders.show', 'refund', $this->write );

    expect( $this->writes )->toBe( 1 );
} );

it( 'keeps the token spent when the write throws something outside releaseOn', function (): void {
    $token = ActionGuard::issue( 'orders.show', 'refund' );

    expect( fn () => ActionGuard::run( $token, 'orders.show', 'refund', static fn () => throw new RuntimeException( 'x' ), null, [ InvalidArgumentException::class ] ) )->toThrow( RuntimeException::class );
    expect( IdempotencyRecord::query()->count() )->toBe( 1 );

    ActionGuard::run( $token, 'orders.show', 'refund', $this->write );

    expect( $this->writes )->toBe( 0 )
        ->and( queuedToastTitles() )->toContain( 'That action was already submitted.' );
} );

it( 'releases the token for an exception listed in releaseOn', function (): void {
    $token = ActionGuard::issue( 'orders.show', 'refund' );

    expect( fn () => ActionGuard::run( $token, 'orders.show', 'refund', static fn () => throw new RuntimeException( 'x' ), null, [ RuntimeException::class ] ) )->toThrow( RuntimeException::class );
    expect( IdempotencyRecord::query()->count() )->toBe( 0 );
} );

it( 'refuses a token minted for another subject, action, context or user', function ( Closure $run ): void {
    $token = ActionGuard::issue( 'orders.show', 'refund', $this->order );

    $run( $this, $token );

    expect( $this->writes )->toBe( 0 )
        ->and( queuedToastTitles() )->toContain( 'This action has expired.' );
} )->with( [
    'another order'   => [ static fn ( $test, string $token ) => ActionGuard::run( $token, 'orders.show', 'refund', $test->write, Order::factory()->create() ) ],
    'another action'  => [ static fn ( $test, string $token ) => ActionGuard::run( $token, 'orders.show', 'cancel', $test->write, $test->order ) ],
    'another context' => [ static fn ( $test, string $token ) => ActionGuard::run( $token, 'customers.show', 'refund', $test->write, $test->order ) ],
    'another user'    => [ static function ( $test, string $token ) {
        $test->actingAs( makeUser() );

        return ActionGuard::run( $token, 'orders.show', 'refund', $test->write, $test->order );
    } ],
] );

it( 'refuses forged, malformed, and expired tokens', function ( Closure $tamper ): void {
    ActionGuard::run( $tamper( ActionGuard::issue( 'orders.show', 'refund' ) ), 'orders.show', 'refund', $this->write );

    expect( $this->writes )->toBe( 0 );
} )->with( [
    'forged signature' => [ static fn ( string $token ): string => substr( $token, 0, -1 ) . ( str_ends_with( $token, 'a' ) ? 'b' : 'a' ) ],
    'malformed'        => [ static fn (): string => 'not-a-token' ],
    'expired'          => [ static function ( string $token ): string {
        Carbon::setTestNow( Carbon::now()->addSeconds( ActionTokens::TTL_SECONDS + 1 ) );

        return $token;
    } ],
] );
