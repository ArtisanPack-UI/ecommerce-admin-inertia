<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\ActivityLogEntry;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Tests\Fixtures\User;

beforeEach( function (): void {
    config()->set( 'auth.providers.users.model', User::class );
    grantAbilities( [ 'order.viewAny', 'order.view', 'product.view' ] );

    $this->actingAs( makeUser() );
    $this->order = Order::factory()->create( [ 'currency' => 'USD' ] );
} );

afterEach( function (): void {
    removeAllFilters( 'ap.ecommerceAdminInertia.timeline.entry' );
} );

/**
 * Writes an order timeline entry at a given time.
 *
 * @param  array<string, mixed>  $payload
 */
function timelineEntry( Order $order, string $type, array $payload = [], ?int $actor = null, ?Carbon $at = null ): OrderTimelineEntry
{
    return OrderTimelineEntry::query()->create( [
        'order_id'      => $order->id,
        'actor_user_id' => $actor,
        'event_type'    => $type,
        'payload'       => $payload,
        'created_at'    => $at ?? Carbon::now(),
    ] );
}

/**
 * The descriptions of a subject's timeline.
 *
 * @return array<int, string>
 */
function timelineDescriptions( mixed $subject, string $filter = 'all' ): array
{
    return array_column( ( new TimelinePresenter() )->present( $subject, $filter )['entries'], 'description' );
}

it( 'presents order entries newest first with actor, time and descriptions', function (): void {
    $admin = makeUser( [ 'name' => 'Grace Hopper' ] );
    timelineEntry( $this->order, 'order.placed', [ 'total' => 4_500, 'currency' => 'USD' ], null, Carbon::now()->subDays( 2 ) );
    timelineEntry( $this->order, 'order.status_changed', [ 'from' => 'pending', 'to' => 'processing', 'reason' => 'Paid' ], $admin->id, Carbon::now()->subDay() );
    timelineEntry( $this->order, 'order.refunded', [ 'amount' => 1_500, 'currency' => 'USD', 'reason' => 'Damaged' ], $admin->id, Carbon::now() );

    $props = ( new TimelinePresenter() )->present( $this->order );

    expect( array_column( $props['entries'], 'description' ) )->toBe( [
        'Refunded $15.00 — Reason: Damaged',
        'Status changed from Pending to Processing — Reason: Paid',
        'Order placed — $45.00',
    ] )
        ->and( array_column( $props['entries'], 'actor' ) )->toBe( [ 'Grace Hopper', 'Grace Hopper', 'System' ] )
        ->and( $props['entries'][0]['time'] )->toHaveKeys( [ 'iso', 'relative', 'full' ] )
        ->and( $props['entries'][0]['icon'] )->toBe( 'undo-2' )
        ->and( $props['subject'] )->toBe( [ 'type' => 'order', 'id' => $this->order->id ] )
        ->and( $props['filters'] )->toBe( [ [ 'value' => 'all', 'label' => 'All' ], [ 'value' => 'notes', 'label' => 'Notes' ], [ 'value' => 'system', 'label' => 'System events' ] ] )
        ->and( $props['url'] )->toBe( route( 'artisanpack.ecommerce.admin.timeline.index', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ) );
} );

it( 'describes cancellations, edits, notes and board moves', function (): void {
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );
    timelineEntry( $this->order, 'order.cancelled', [ 'reason' => 'Customer asked', 'released' => [ [ 'inventory_item_id' => 1, 'quantity' => 2 ] ], 'payment_voided' => true, 'refund_owed' => 0, 'currency' => 'USD' ] );
    timelineEntry( $this->order, 'order.edited', [ 'reason' => 'Size swap', 'totals' => [ 'before' => [ 'total_amount' => 1_000 ], 'after' => [ 'total_amount' => 1_200, 'currency' => 'USD' ] ] ] );
    timelineEntry( $this->order, 'note.added', [ 'note_id' => 1, 'excerpt' => 'Gift wrap', 'is_customer_visible' => true ] );
    timelineEntry( $this->order, 'kanban.assignment_added', [ 'board_id' => $board->id, 'board_key' => 'prod' ] );

    $text = implode( "\n", timelineDescriptions( $this->order ) );

    expect( $text )->toContain( 'Order canceled' )
        ->toContain( '2 reserved units released' )
        ->toContain( 'payment voided' )
        ->toContain( 'total $10.00 → $12.00' )
        ->toContain( 'Note added: "Gift wrap" (visible to the customer)' )
        ->toContain( 'Added to board "Production"' );
} );

it( 'is denied without view on the subject', function (): void {
    Gate::define( 'ecommerce.order.view', static fn (): bool => false );

    $this->getJson( route( 'artisanpack.ecommerce.admin.timeline.index', [ 'subjectType' => 'order', 'subject' => $this->order->id ] ) )->assertForbidden();
} );

it( 'is denied a product without product.view', function (): void {
    Gate::define( 'ecommerce.product.view', static fn (): bool => false );

    $this->getJson( route( 'artisanpack.ecommerce.admin.timeline.index', [ 'subjectType' => 'product', 'subject' => Product::factory()->create()->id ] ) )->assertForbidden();
} );

it( 'refuses unsupported subjects', function (): void {
    expect( fn () => ( new TimelinePresenter() )->present( makeUser() ) )->toThrow( 'The timeline cannot show a ' . User::class );

    $this->getJson( '/ecommerce-admin/timeline/user/1' )->assertNotFound();
} );

it( 'filters notes and system events, falling back to all', function (): void {
    timelineEntry( $this->order, 'note.added', [ 'excerpt' => 'Called the customer' ] );
    timelineEntry( $this->order, 'order.placed' );

    expect( timelineDescriptions( $this->order, 'notes' ) )->toBe( [ 'Note added: "Called the customer"' ] )
        ->and( timelineDescriptions( $this->order, 'system' ) )->toBe( [ 'Order placed' ] )
        ->and( ( new TimelinePresenter() )->present( $this->order, 'bogus' )['filter'] )->toBe( 'all' )
        ->and( timelineDescriptions( $this->order, 'bogus' ) )->toHaveCount( 2 );
} );

it( 'loads more entries a page at a time through the JSON route', function (): void {
    foreach ( range( 1, TimelinePresenter::PAGE_SIZE + 3 ) as $minute ) {
        timelineEntry( $this->order, 'note.added', [ 'excerpt' => 'Note ' . $minute ], null, Carbon::now()->addMinutes( $minute ) );
    }

    $first = ( new TimelinePresenter() )->present( $this->order );

    expect( $first['hasMore'] )->toBeTrue()
        ->and( $first['entries'] )->toHaveCount( TimelinePresenter::PAGE_SIZE )
        ->and( $first['entries'][0]['description'] )->toBe( 'Note added: "Note 23"' );

    $this->getJson( route( 'artisanpack.ecommerce.admin.timeline.index', [ 'subjectType' => 'order', 'subject' => $this->order->id, 'limit' => TimelinePresenter::PAGE_SIZE * 2 ] ) )
        ->assertOk()
        ->assertJsonPath( 'hasMore', false )
        ->assertJsonPath( 'limit', TimelinePresenter::PAGE_SIZE * 2 )
        ->assertJsonCount( TimelinePresenter::PAGE_SIZE + 3, 'entries' )
        ->assertJsonPath( 'entries.22.description', 'Note added: "Note 1"' );
} );

it( 'does not let the client raise the page size past whole pages and the cap', function (): void {
    expect( ( new TimelinePresenter() )->present( $this->order, 'all', 3 )['limit'] )->toBe( TimelinePresenter::PAGE_SIZE )
        ->and( ( new TimelinePresenter() )->present( $this->order, 'all', 25 )['limit'] )->toBe( TimelinePresenter::PAGE_SIZE * 2 )
        ->and( ( new TimelinePresenter() )->present( $this->order, 'all', 10_000_000 )['limit'] )->toBe( TimelinePresenter::MAX_LIMIT );
} );

it( 'falls back to the raw type and payload for unknown events, with personal and secret values hidden', function (): void {
    timelineEntry( $this->order, 'gateway.webhook_received', [
        'event'           => 'charge.updated',
        'customer_email'  => 'ada@example.test',
        'ipAddress'       => '203.0.113.9',
        'client_ip'       => '198.51.100.7',
        'api_token'       => 'tok_live_123',
        'card'            => [ 'brand' => 'visa', 'last4' => '4242' ],
        'cardFingerprint' => 'fp_abc',
        'nested'          => [ 'billing_address' => [ 'line1' => '1 Analytical Way' ], 'phone' => '+44 20 7946 0000', 'amount' => 500 ],
        'shipping_method' => 'express',
    ] );

    $entry = ( new TimelinePresenter() )->present( $this->order )['entries'][0];

    expect( $entry['known'] )->toBeFalse()
        ->and( $entry['description'] )->toBe( 'gateway.webhook_received' )
        ->and( $entry['payload'] )->toContain( '"event": "charge.updated"' )
        ->toContain( '"shipping_method": "express"' )
        ->toContain( '"amount": 500' )
        ->toContain( '"customer_email": "(hidden)"' )
        ->not->toContain( 'ada@example.test' )
        ->not->toContain( '203.0.113.9' )
        ->not->toContain( '198.51.100.7' )
        ->not->toContain( 'tok_live_123' )
        ->not->toContain( '4242' )
        ->not->toContain( 'fp_abc' )
        ->not->toContain( '1 Analytical Way' )
        ->not->toContain( '7946' );
} );

it( 'describes refund and payment problems in words', function ( string $type, array $payload, string $sentence ): void {
    timelineEntry( $this->order, $type, $payload );

    $entry = ( new TimelinePresenter() )->present( $this->order )['entries'][0];

    expect( $entry['description'] )->toBe( $sentence )
        ->and( $entry['payload'] )->toBeNull();
} )->with( [
    'refund failed'           => [ 'refund.failed', [ 'refund_id' => 1, 'amount' => 1_500, 'currency' => 'USD', 'gateway' => 'fake', 'error' => 'Card expired' ], 'Refund of $15.00 failed: Card expired' ],
    'refund amount mismatch'  => [ 'refund.amount_mismatch', [ 'refund_id' => 1, 'requested' => '1500', 'refunded' => '1000', 'requested_currency' => 'USD', 'refunded_currency' => 'USD' ], 'The gateway reported $10.00 but $15.00 was requested. Needs reconciliation.' ],
    'payment amount mismatch' => [ 'payment.amount_mismatch', [ 'reference' => 'pi_1', 'expected' => '4500', 'actual' => '4000', 'currency' => 'USD' ], 'The gateway reported $40.00 but $45.00 was requested. Needs reconciliation.' ],
    'payment action required' => [ 'payment.action_required', [ 'gateway' => 'fake', 'reference' => 'pi_2' ], 'Payment action required' ],
] );

it( 'lets a satellite describe its own events', function (): void {
    timelineEntry( $this->order, 'subscription.renewed', [ 'period' => 'October' ] );

    addFilter( 'ap.ecommerceAdminInertia.timeline.entry', static function ( array $presented, OrderTimelineEntry $entry ): array {
        if ( 'subscription.renewed' !== $entry->event_type ) {
            return $presented;
        }

        return [ 'icon' => 'refresh-cw', 'description' => 'Subscription renewed for ' . $entry->payload['period'], 'known' => true ];
    } );

    expect( ( new TimelinePresenter() )->present( $this->order )['entries'][0] )->toMatchArray( [ 'description' => 'Subscription renewed for October', 'icon' => 'refresh-cw', 'known' => true, 'payload' => null ] );
} );

it( 'ignores a malformed filter return', function (): void {
    timelineEntry( $this->order, 'order.placed' );
    addFilter( 'ap.ecommerceAdminInertia.timeline.entry', static fn (): string => 'nope' );

    expect( timelineDescriptions( $this->order ) )->toBe( [ 'Order placed' ] );
} );

it( 'reads the activity log for a product and a customer', function (): void {
    grantAbilities( [ 'customer.view' ] );
    $product = Product::factory()->create( [ 'name' => 'Linen Shirt' ] );
    ActivityLogEntry::factory()->forSubject( $product )->create( [
        'event_type' => 'price.updated',
        'payload'    => [ 'price_id' => 1, 'currency' => 'USD', 'changes' => [ 'price_amount' => [ 'before' => 1_000, 'after' => 1_200 ] ] ],
        'created_at' => Carbon::now()->addMinute(),
    ] );

    expect( timelineDescriptions( $product ) )->toBe( [ 'Price changed: price amount', 'Product "Linen Shirt" created' ] );

    $customer = ArtisanPackUI\Ecommerce\Models\Customer::factory()->create();

    foreach ( [
        [ 'address.added', [ 'address_id' => 1 ], 1 ],
        [ 'address.updated', [ 'address_id' => 1, 'fields' => [ 'address1', 'postal_code' ] ], 2 ],
        [ 'address.deleted', [ 'address_id' => 1 ], 3 ],
    ] as [ $type, $payload, $minutes ] ) {
        ActivityLogEntry::factory()->forSubject( $customer )->create( [ 'event_type' => $type, 'payload' => $payload, 'created_at' => Carbon::now()->addMinutes( $minutes ) ] );
    }

    expect( array_slice( timelineDescriptions( $customer ), 0, 3 ) )->toBe( [ 'Address deleted', 'Address changed: address1, postal code', 'Address added' ] );
} );

it( 'tones only events that need attention or complete money movement', function (): void {
    timelineEntry( $this->order, 'order.placed', [ 'total' => 1_000 ], null, Carbon::now()->subHours( 4 ) );
    timelineEntry( $this->order, 'payment.captured', [ 'amount' => 1_000, 'gateway' => 'stripe' ], null, Carbon::now()->subHours( 3 ) );
    timelineEntry( $this->order, 'payment.fraud_challenged', [ 'score' => 60 ], null, Carbon::now()->subHours( 2 ) );
    timelineEntry( $this->order, 'payment.capture_failed', [ 'message' => 'card_declined' ], null, Carbon::now()->subHour() );

    $tones = array_column( ( new TimelinePresenter() )->present( $this->order )['entries'], 'tone', 'type' );

    expect( $tones )->toBe( [
        'payment.capture_failed'   => 'error',
        'payment.fraud_challenged' => 'warning',
        'payment.captured'         => 'success',
        'order.placed'             => null,
    ] );
} );

it( 'lets a satellite tone its own events, ignoring tones the design system lacks', function ( mixed $tone, ?string $expected ): void {
    addFilter( 'ap.ecommerceAdminInertia.timeline.entry', static fn ( array $presented ): array => [ ...$presented, 'description' => 'Synced', 'tone' => $tone ] );
    timelineEntry( $this->order, 'erp.synced' );

    expect( ( new TimelinePresenter() )->present( $this->order )['entries'][0]['tone'] )->toBe( $expected );
} )->with( [
    'info'    => [ 'info', 'info' ],
    'unknown' => [ 'magenta', null ],
    'array'   => [ [ 'error' ], null ],
] );
