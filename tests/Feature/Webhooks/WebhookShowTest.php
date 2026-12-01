<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Jobs\DeliverWebhookJob;
use ArtisanPackUI\Ecommerce\Models\WebhookDelivery;
use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\EcommerceAdminInertia\Support\Webhooks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'webhookSubscription.viewAny', 'webhookSubscription.update' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A delivery in a given state.
 *
 * @param  WebhookSubscription   $subscription  The subscription.
 * @param  array<string, mixed>  $attributes    Delivery attributes.
 *
 * @return WebhookDelivery
 */
function webhookDelivery( WebhookSubscription $subscription, array $attributes = [] ): WebhookDelivery
{
    return WebhookDelivery::factory()->create( $attributes + [ 'subscription_id' => $subscription->id ] );
}

/**
 * A subscription's page props.
 *
 * @param  WebhookSubscription   $subscription  The subscription.
 * @param  array<string, mixed>  $query         Query parameters.
 *
 * @return array<string, mixed>
 */
function webhookPage( WebhookSubscription $subscription, array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.webhooks.show', [ 'subscription' => $subscription->id ] + $query ) )->assertOk() );
}

/**
 * The listed deliveries' statuses.
 *
 * @param  WebhookSubscription   $subscription  The subscription.
 * @param  array<string, mixed>  $filters       Table filters.
 *
 * @return array<int, string>
 */
function listedDeliveryStatuses( WebhookSubscription $subscription, array $filters = [] ): array
{
    return array_map(
        static fn ( array $row ): string => $row['cells']['status']['status'],
        webhookPage( $subscription, [ 'filters' => $filters ] )['table']['rows'],
    );
}

/**
 * A delivery's drawer (JSON).
 *
 * @param  WebhookSubscription  $subscription  The subscription.
 * @param  WebhookDelivery      $delivery      The delivery.
 *
 * @return Illuminate\Testing\TestResponse
 */
function deliveryDrawer( WebhookSubscription $subscription, WebhookDelivery $delivery ): Illuminate\Testing\TestResponse
{
    return test()->getJson( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.show', [ 'subscription' => $subscription->id, 'delivery' => $delivery->id ] ) );
}

it( 'renders the subscription and its deliveries newest first', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Partner', 'events' => [ '*' ] ] );
    webhookDelivery( $subscription, [ 'event' => 'order.cancelled', 'attempts' => 1, 'response_status' => 200, 'delivered_at' => Carbon::now(), 'next_retry_at' => null ] );
    webhookDelivery( $subscription, [ 'event' => 'order.refunded', 'attempts' => 3, 'response_status' => 500, 'next_retry_at' => Carbon::now()->addHour() ] );
    webhookDelivery( WebhookSubscription::factory()->create(), [ 'event' => 'payment.failed' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.show', [ 'subscription' => $subscription->id ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Webhooks/Show' )->where( 'subscription.name', 'Partner' )->etc() );

    $page = webhookPage( $subscription );
    $rows = $page['table']['rows'];

    expect( $page['subscription']['events'] )->toBe( [ 'all' => true, 'events' => [] ] )
        ->and( $page['disabled'] )->toBeNull()
        ->and( array_column( array_column( $rows, 'cells' ), 'event' ) )->toBe( [ 'order.refunded', 'order.cancelled' ] )
        ->and( $rows[0]['cells']['status'] )->toMatchArray( [ 'status' => 'retrying', 'color' => 'warning', 'icon' => 'refresh-cw', 'httpStatus' => 'HTTP 500' ] )
        ->and( $rows[1]['cells']['status'] )->toMatchArray( [ 'status' => 'delivered', 'color' => 'success' ] )
        ->and( $rows[0]['cells']['next_retry']['iso'] )->not->toBeEmpty()
        ->and( $rows[1]['cells']['next_retry'] )->toBe( '' );
} );

it( 'keeps Delivered at out of the grid but in the export', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    $delivery     = webhookDelivery( $subscription, [ 'delivered_at' => Carbon::parse( '2026-11-12 09:30:00' ) ] );

    $page = webhookPage( $subscription );

    expect( array_column( $page['table']['columns'], 'key' ) )->toBe( [ 'event', 'status', 'attempts', 'next_retry', 'created', 'actions' ] )
        ->and( $page['table']['urls']['export'] )->toBe( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.export', [ 'subscription' => $subscription->id ] ) );

    $csv = $this->get( $page['table']['urls']['export'] )->assertOk()->getContent();

    expect( $csv )->toContain( 'Delivered at' )
        ->toContain( Webhooks::dateTime( $delivery->fresh()->delivered_at ) );
} );

it( 'exports only this subscription\'s deliveries', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    webhookDelivery( $subscription, [ 'event' => 'order.mine' ] );
    webhookDelivery( WebhookSubscription::factory()->create(), [ 'event' => 'order.theirs' ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.export', [ 'subscription' => $subscription->id ] ) )->assertOk()->getContent();

    expect( $csv )->toContain( 'order.mine' )->not->toContain( 'order.theirs' );

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.export', [ 'subscription' => 999 ] ) )->assertNotFound();
} );

it( 'is denied without webhookSubscription.viewAny', function (): void {
    Gate::define( 'ecommerce.webhookSubscription.viewAny', static fn (): bool => false );
    grantAbilities( [ 'order.viewAny' ] );
    $subscription = WebhookSubscription::factory()->create();

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.show', [ 'subscription' => $subscription->id ] ) )->assertForbidden();
    deliveryDrawer( $subscription, webhookDelivery( $subscription ) )->assertForbidden();
} );

it( 'returns not found for a missing subscription', function (): void {
    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.show', [ 'subscription' => 999 ] ) )->assertNotFound();
} );

it( 'filters deliveries by event and status', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    webhookDelivery( $subscription, [ 'event' => 'order.cancelled', 'delivered_at' => Carbon::now(), 'next_retry_at' => null, 'attempts' => 1 ] );
    webhookDelivery( $subscription, [ 'event' => 'order.refunded', 'next_retry_at' => null, 'attempts' => 10, 'response_status' => 503 ] );
    webhookDelivery( $subscription, [ 'event' => 'order.edited', 'attempts' => 0 ] );

    expect( listedDeliveryStatuses( $subscription, [ 'status' => 'failed' ] ) )->toBe( [ 'failed' ] )
        ->and( listedDeliveryStatuses( $subscription, [ 'status' => 'pending' ] ) )->toBe( [ 'pending' ] )
        ->and( listedDeliveryStatuses( $subscription, [ 'event' => 'order.cancelled' ] ) )->toBe( [ 'delivered' ] );

    $eventFilter = collect( webhookPage( $subscription )['table']['filters'] )->firstWhere( 'key', 'event' );

    expect( array_column( $eventFilter['options'], 'value' ) )->toBe( [ 'order.cancelled', 'order.edited', 'order.refunded' ] );
} );

it( 'shows the payload and the response in the drawer', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    $delivery     = webhookDelivery( $subscription, [
        'event'           => 'order.refunded',
        'payload'         => [ 'event' => 'order.refunded', 'data' => [ 'order_number' => 'ORD-1042' ] ],
        'response_status' => 502,
        'response_body'   => '<h1>Bad gateway</h1>',
        'attempts'        => 2,
    ] );

    $drawer = deliveryDrawer( $subscription, $delivery )->assertOk()->json();

    expect( $drawer )->toMatchArray( [ 'id' => $delivery->id, 'title' => 'Delivery ' . $delivery->id . ' (order.refunded)', 'attempts' => 2 ] )
        ->and( $drawer['payload'] )->toContain( 'ORD-1042' )
        ->and( $drawer['response'] )->toBe( [ 'status' => 'HTTP 502', 'body' => '<h1>Bad gateway</h1>' ] )
        ->and( $drawer['replay']['blocked'] )->toBeFalse();
} );

it( 'does not open another subscription\'s delivery', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    $foreign      = webhookDelivery( WebhookSubscription::factory()->create() );

    deliveryDrawer( $subscription, $foreign )->assertNotFound();

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.replay', [ 'subscription' => $subscription->id, 'delivery' => $foreign->id ] ), [ 'token' => 'x' ] )
        ->assertNotFound();
} );

it( 'replays a delivery as a new ledger row, once per token', function (): void {
    Queue::fake();
    $subscription = WebhookSubscription::factory()->create();
    $delivery     = webhookDelivery( $subscription, [ 'event' => 'order.refunded', 'next_retry_at' => null, 'attempts' => 10 ] );
    $replay       = deliveryDrawer( $subscription, $delivery )->json( 'replay' );

    $this->post( $replay['url'], [ 'token' => $replay['token'] ] )->assertRedirect();
    $this->post( $replay['url'], [ 'token' => $replay['token'] ] )->assertRedirect();

    expect( WebhookDelivery::query()->where( 'subscription_id', $subscription->id )->count() )->toBe( 2 )
        ->and( queuedToasts() )->toContain( 'That action was already submitted.' );
    Queue::assertPushed( DeliverWebhookJob::class, 1 );
} );

it( 'refuses to replay for a disabled subscription', function (): void {
    Queue::fake();
    $subscription = WebhookSubscription::factory()->inactive()->create( [ 'consecutive_failures' => 10 ] );
    $delivery     = webhookDelivery( $subscription );

    expect( webhookPage( $subscription )['disabled'] )->toMatchArray( [ 'byEngine' => true, 'title' => 'Disabled after 10 failed deliveries in a row' ] );

    $replay = deliveryDrawer( $subscription, $delivery )->json( 'replay' );

    expect( $replay['blocked'] )->toBeTrue();

    $this->post( $replay['url'], [ 'token' => $replay['token'] ] );

    expect( WebhookDelivery::query()->count() )->toBe( 1 )
        ->and( queuedToasts() )->toContain( 'This subscription is disabled.' );
    Queue::assertNothingPushed();
} );

it( 'says plainly that staff turned it off', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create( [ 'consecutive_failures' => 0 ] );

    expect( webhookPage( $subscription )['disabled'] )->toMatchArray( [ 'byEngine' => false, 'title' => 'This subscription is disabled' ] );
} );

it( 're-enables and rotates from the detail screen', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create( [ 'consecutive_failures' => 10, 'secret' => 'whsec_previous-secret-0000000' ] );

    $page = webhookPage( $subscription );

    $this->post( $page['urls']['enable'] )->assertRedirect();
    $this->post( $page['rotate']['url'], [ 'token' => $page['rotate']['token'] ] )->assertRedirect();

    $subscription->refresh();

    expect( $subscription->is_active )->toBeTrue()
        ->and( $subscription->consecutive_failures )->toBe( 0 )
        ->and( $subscription->secret )->not->toBe( 'whsec_previous-secret-0000000' );

    $after = webhookPage( $subscription );

    expect( $after['revealedSecret'] )->toBe( $subscription->secret )
        ->and( $after['disabled'] )->toBeNull();
} );

it( 'links Edit to the list with the edit drawer open', function (): void {
    $subscription = WebhookSubscription::factory()->create();

    expect( webhookPage( $subscription )['urls']['edit'] )->toBe( route( 'artisanpack.ecommerce.admin.webhooks.index', [ 'edit' => $subscription->id ] ) );
} );

it( 'hides and refuses replay, rotate, re-enable and Edit without webhookSubscription.update', function (): void {
    Gate::define( 'ecommerce.webhookSubscription.update', static fn (): bool => false );
    $subscription = WebhookSubscription::factory()->inactive()->create();
    $delivery     = webhookDelivery( $subscription );

    $page = webhookPage( $subscription );

    expect( $page['canUpdate'] )->toBeFalse()
        ->and( $page['rotate'] )->toBeNull()
        ->and( $page['urls'] )->toMatchArray( [ 'edit' => null, 'enable' => null, 'sendMissed' => null ] )
        ->and( deliveryDrawer( $subscription, $delivery )->json( 'replay' ) )->toBeNull();

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.deliveries.replay', [ 'subscription' => $subscription->id, 'delivery' => $delivery->id ] ), [ 'token' => 'token' ] )
        ->assertForbidden();
} );

it( 'shows deliveries parked on an inactive subscription as pending, not failed', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create();
    $parked       = webhookDelivery( $subscription, [ 'event' => 'order.parked', 'attempts' => 0, 'next_retry_at' => null ] );
    $failed       = webhookDelivery( $subscription, [ 'event' => 'order.given-up', 'attempts' => 10, 'next_retry_at' => null, 'response_status' => 500 ] );

    expect( Webhooks::status( $parked ) )->toBe( 'pending' )
        ->and( Webhooks::status( $failed ) )->toBe( 'failed' )
        ->and( listedDeliveryStatuses( $subscription, [ 'status' => 'pending' ] ) )->toBe( [ 'pending' ] )
        ->and( listedDeliveryStatuses( $subscription, [ 'status' => 'failed' ] ) )->toBe( [ 'failed' ] );
} );

it( 'sends missed deliveries for an active subscription', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    $parked       = webhookDelivery( $subscription, [ 'attempts' => 0, 'next_retry_at' => null ] );
    $exhausted    = webhookDelivery( $subscription, [ 'attempts' => 10, 'next_retry_at' => null, 'response_status' => 500 ] );

    $page = webhookPage( $subscription );

    expect( $page['parkedCount'] )->toBe( 1 );

    $this->post( $page['urls']['sendMissed'] )->assertRedirect();

    expect( $parked->refresh()->next_retry_at )->not->toBeNull()
        ->and( $exhausted->refresh()->next_retry_at )->toBeNull()
        ->and( queuedToasts() )->toContain( '1 missed delivery queued.' )
        ->and( webhookPage( $subscription )['parkedCount'] )->toBe( 0 );
} );

it( 'does not offer or send missed deliveries while the subscription is disabled', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create();
    $parked       = webhookDelivery( $subscription, [ 'attempts' => 0, 'next_retry_at' => null ] );

    expect( webhookPage( $subscription )['parkedCount'] )->toBe( 0 );

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.send-missed', [ 'subscription' => $subscription->id ] ) );

    expect( $parked->refresh()->next_retry_at )->toBeNull()
        ->and( queuedToasts() )->toContain( 'This subscription is disabled.' );
} );

it( 'mentions missed deliveries when re-enabling', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create();
    webhookDelivery( $subscription, [ 'attempts' => 0, 'next_retry_at' => null ] );
    webhookDelivery( $subscription, [ 'attempts' => 0, 'next_retry_at' => null ] );

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.enable', [ 'subscription' => $subscription->id ] ) );

    expect( queuedToasts() )->toContain( '2 deliveries were missed while it was off.' )
        ->and( webhookPage( $subscription )['parkedCount'] )->toBe( 2 );
} );

it( 'refuses to send missed deliveries without webhookSubscription.update', function (): void {
    Gate::define( 'ecommerce.webhookSubscription.update', static fn (): bool => false );
    $subscription = WebhookSubscription::factory()->create();
    webhookDelivery( $subscription, [ 'attempts' => 0, 'next_retry_at' => null ] );

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.send-missed', [ 'subscription' => $subscription->id ] ) )->assertForbidden();
} );
