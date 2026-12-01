<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\WebhookDelivery;
use ArtisanPackUI\Ecommerce\Models\WebhookSubscription;
use ArtisanPackUI\Ecommerce\Webhooks\WebhookUrlGuard;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\WebhooksPresenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    WebhookUrlGuard::resolveUsing( static fn ( string $host ): array => 'internal.example.test' === $host ? [ '10.0.0.5' ] : [ '93.184.216.34' ] );
    grantAbilities( [ 'webhookSubscription.viewAny', 'webhookSubscription.create', 'webhookSubscription.update', 'webhookSubscription.delete' ] );
    $this->actingAs( makeUser() );
} );

afterEach( function (): void {
    WebhookUrlGuard::resolveUsing( null );
} );

/**
 * The webhooks list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function webhooksPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.webhooks.index', $query ) )->assertOk() );
}

/**
 * A listed subscription's row, by name.
 *
 * @param  array<string, mixed>  $page  The page props.
 * @param  string                $name  The subscription name.
 *
 * @return array<string, mixed>|null
 */
function webhookRow( array $page, string $name ): ?array
{
    foreach ( $page['table']['rows'] as $row ) {
        if ( $name === $row['label'] ) {
            return $row;
        }
    }

    return null;
}

/**
 * A subscription route.
 *
 * @param  string               $name          The route name after `webhooks.`.
 * @param  WebhookSubscription  $subscription  The subscription.
 *
 * @return string
 */
function webhookRoute( string $name, WebhookSubscription $subscription ): string
{
    return route( 'artisanpack.ecommerce.admin.webhooks.' . $name, [ 'subscription' => $subscription->id ] );
}

it( 'renders subscriptions with their state and failures', function (): void {
    WebhookSubscription::factory()->create( [ 'name' => 'Fulfilment partner', 'url' => 'https://partner.example.test/hooks', 'events' => [ 'order.refunded' ] ] );
    WebhookSubscription::factory()->inactive()->create( [ 'name' => 'Broken', 'events' => [ '*' ], 'consecutive_failures' => 10 ] );

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Webhooks/Index' )->where( 'table.caption', 'Webhook subscriptions' )->etc() );

    $page    = webhooksPage();
    $partner = webhookRow( $page, 'Fulfilment partner' )['cells'];
    $broken  = webhookRow( $page, 'Broken' )['cells'];

    expect( $partner['name'] )->toMatchArray( [ 'name' => 'Fulfilment partner', 'url' => 'https://partner.example.test/hooks' ] )
        ->and( $partner['events'] )->toBe( [ 'all' => false, 'events' => [ 'order.refunded' ] ] )
        ->and( $partner['state'] )->toBe( [ 'active' => true, 'label' => 'Active', 'color' => 'success' ] )
        ->and( $broken['events'] )->toBe( [ 'all' => true, 'events' => [] ] )
        ->and( $broken['state'] )->toBe( [ 'active' => false, 'label' => 'Disabled', 'color' => 'warning' ] )
        ->and( $broken['failures'] )->toBe( [ 'count' => 10 ] );
} );

it( 'keeps the table to seven columns, with the URL only in the CSV', function (): void {
    WebhookSubscription::factory()->create( [ 'name' => 'Fulfillment sync', 'url' => 'https://ops.example.com/hooks/orders', 'events' => [ 'order.paid' ], 'consecutive_failures' => 4 ] );

    expect( array_column( webhooksPage()['table']['columns'], 'key' ) )->toBe( [ 'name', 'events', 'state', 'last_success', 'last_failure', 'failures', 'actions' ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.webhooks.export' ) )->assertOk()->getContent();

    expect( $csv )->toContain( 'URL' )
        ->toContain( 'https://ops.example.com/hooks/orders' )
        ->toContain( 'Failures' )
        ->not->toContain( 'Actions' );
} );

it( 'is denied without webhookSubscription.viewAny', function (): void {
    Gate::define( 'ecommerce.webhookSubscription.viewAny', static fn (): bool => false );
    grantAbilities( [ 'order.viewAny' ] );

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )->assertForbidden();
} );

it( 'filters by state and searches', function (): void {
    WebhookSubscription::factory()->create( [ 'name' => 'Live hook' ] );
    WebhookSubscription::factory()->inactive()->create( [ 'name' => 'Paused hook' ] );

    $names = static fn ( array $query ): array => array_column( webhooksPage( $query )['table']['rows'], 'label' );

    expect( $names( [ 'filters' => [ 'active' => '0' ] ] ) )->toBe( [ 'Paused hook' ] )
        ->and( $names( [ 'q' => 'live' ] ) )->toBe( [ 'Live hook' ] );
} );

it( 'creates a subscription and shows its secret once', function (): void {
    $this->from( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )
        ->post( route( 'artisanpack.ecommerce.admin.webhooks.store' ), [
            'name'   => 'Fulfilment',
            'url'    => 'https://partner.example.test/hooks',
            'events' => [ 'order.refunded', 'order.cancelled' ],
        ] )
        ->assertRedirect( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )
        ->assertSessionHasNoErrors();

    $subscription = WebhookSubscription::query()->sole();
    $secret       = (string) $subscription->secret;

    expect( $secret )->toStartWith( 'whsec_' )
        ->and( $subscription->events )->toBe( [ 'order.refunded', 'order.cancelled' ] )
        ->and( $subscription->is_active )->toBeTrue()
        ->and( (string) DB::table( ( new WebhookSubscription() )->getTable() )->value( 'secret' ) )->not->toContain( $secret )
        ->and( queuedToasts() )->toContain( 'Subscription \"Fulfilment\" created.' );

    $this->get( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->where( 'revealedSecret', $secret )->etc() );

    expect( webhooksPage()['revealedSecret'] )->toBeNull();
} );

it( 'encrypts the history entry of the page that shows a secret', function (): void {
    $subscription = WebhookSubscription::factory()->create();
    WebhooksPresenter::revealSecret( 'whsec_shown-once-0000000000' );

    $page = $this->get( route( 'artisanpack.ecommerce.admin.webhooks.index' ) )->assertOk()->viewData( 'page' );

    expect( $page['props']['revealedSecret'] )->toBe( 'whsec_shown-once-0000000000' )
        ->and( $page['encryptHistory'] )->toBeTrue();

    expect( $this->get( webhookRoute( 'show', $subscription ) )->viewData( 'page' )['encryptHistory'] ?? false )->toBeFalse();
} );

it( 'surfaces the engine URL rules as validation errors', function ( string $url ): void {
    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.store' ), [ 'name' => 'Partner', 'url' => $url, 'events' => [ 'order.refunded' ] ] )
        ->assertSessionHasErrors( [ 'url' ] );

    expect( WebhookSubscription::query()->count() )->toBe( 0 );
} )->with( [
    'plain http'      => 'http://partner.example.test/hooks',
    'loopback ip'     => 'https://127.0.0.1/hooks',
    'private address' => 'https://internal.example.test/hooks',
    'not a url'       => 'partner',
] );

it( 'requires a name and at least one event', function (): void {
    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.store' ), [ 'url' => 'https://partner.example.test/hooks' ] )
        ->assertSessionHasErrors( [ 'name' => 'The name field is required.', 'events' => 'The events field is required.' ] );
} );

it( 'reports a create a store extension refused', function (): void {
    addFilter( 'ap.ecommerce.webhook.subscribing', static fn (): mixed => null );

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.store' ), [ 'name' => 'Partner', 'url' => 'https://partner.example.test/hooks', 'events' => [ 'order.refunded' ] ] );

    removeAllFilters( 'ap.ecommerce.webhook.subscribing' );

    expect( WebhookSubscription::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'The subscription was not created.' )
        ->and( session( WebhooksPresenter::SECRET_SESSION_KEY ) )->toBeNull();
} );

it( 'edits a subscription without touching its secret', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Old', 'secret' => 'whsec_original-secret-value' ] );

    expect( webhookRow( webhooksPage(), 'Old' ) )->toMatchArray( [
        'form' => [ 'name' => 'Old', 'url' => (string) $subscription->url, 'events' => (array) $subscription->events, 'is_active' => true ],
        'urls' => [ 'update' => webhookRoute( 'update', $subscription ) ],
    ] );

    $this->put( webhookRoute( 'update', $subscription ), [ 'name' => 'New name', 'url' => (string) $subscription->url, 'events' => [ '*' ], 'is_active' => true ] )
        ->assertSessionHasNoErrors();

    $subscription->refresh();

    expect( $subscription->name )->toBe( 'New name' )
        ->and( $subscription->events )->toBe( [ '*' ] )
        ->and( $subscription->secret )->toBe( 'whsec_original-secret-value' )
        ->and( session( WebhooksPresenter::SECRET_SESSION_KEY ) )->toBeNull();
} );

it( 'keeps a disabled subscription disabled when an edit leaves out is_active', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Paused', 'is_active' => false ] );

    $this->put( webhookRoute( 'update', $subscription ), [ 'name' => 'Renamed', 'url' => (string) $subscription->url, 'events' => [ '*' ] ] )
        ->assertSessionHasNoErrors();

    expect( $subscription->refresh()->name )->toBe( 'Renamed' )
        ->and( $subscription->is_active )->toBeFalse();
} );

it( 'deletes a subscription and its deliveries with its confirmation token', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Gone' ] );
    WebhookDelivery::factory()->create( [ 'subscription_id' => $subscription->id ] );

    $delete = webhookRow( webhooksPage(), 'Gone' )['cells']['actions']['delete'];

    expect( $delete )->toMatchArray( [ 'title' => 'Delete "Gone"?', 'url' => webhookRoute( 'destroy', $subscription ) ] );

    $this->delete( $delete['url'], [ 'token' => 'forged' ] );

    expect( WebhookSubscription::query()->count() )->toBe( 1 );

    $this->delete( $delete['url'], [ 'token' => $delete['token'] ] )->assertRedirect();

    expect( WebhookSubscription::query()->count() )->toBe( 0 )
        ->and( WebhookDelivery::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'Subscription \"Gone\" deleted.' );
} );

it( 'rotates the secret with its confirmation token and shows the new one once', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Fulfillment sync', 'secret' => 'whsec_leaked-secret-value-0000' ] );

    $rotate = webhookRow( webhooksPage(), 'Fulfillment sync' )['cells']['actions']['rotate'];

    expect( $rotate['title'] )->toBe( 'Rotate the secret of "Fulfillment sync"?' );

    $this->post( $rotate['url'], [ 'token' => $rotate['token'] ] )->assertRedirect();

    $secret = (string) $subscription->refresh()->secret;

    expect( $secret )->not->toBe( 'whsec_leaked-secret-value-0000' )->toStartWith( 'whsec_' )
        ->and( webhooksPage()['revealedSecret'] )->toBe( $secret );
} );

it( 'does not rotate twice with the same token', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Partner' ] );

    $rotate = webhookRow( webhooksPage(), 'Partner' )['cells']['actions']['rotate'];

    $this->post( $rotate['url'], [ 'token' => $rotate['token'] ] );
    $first = (string) $subscription->refresh()->secret;

    $this->post( $rotate['url'], [ 'token' => $rotate['token'] ] );

    expect( (string) $subscription->refresh()->secret )->toBe( $first )
        ->and( queuedToasts() )->toContain( 'That action was already submitted.' );
} );

it( 're-enables a subscription the engine disabled and resets its failures', function (): void {
    $subscription = WebhookSubscription::factory()->inactive()->create( [ 'name' => 'Broken', 'consecutive_failures' => 10 ] );

    $enable = webhookRow( webhooksPage(), 'Broken' )['cells']['actions']['enable'];

    expect( $enable )->toBe( webhookRoute( 'enable', $subscription ) );

    $this->post( $enable )->assertRedirect();

    $subscription->refresh();

    expect( $subscription->is_active )->toBeTrue()
        ->and( $subscription->consecutive_failures )->toBe( 0 )
        ->and( webhookRow( webhooksPage(), 'Broken' )['cells']['actions']['enable'] )->toBeNull();
} );

it( 'hides and refuses the writes without the write abilities', function (): void {
    Gate::define( 'ecommerce.webhookSubscription.create', static fn (): bool => false );
    Gate::define( 'ecommerce.webhookSubscription.update', static fn (): bool => false );
    Gate::define( 'ecommerce.webhookSubscription.delete', static fn (): bool => false );
    $subscription = WebhookSubscription::factory()->inactive()->create( [ 'name' => 'Partner' ] );

    $page = webhooksPage( [ 'edit' => $subscription->id ] );
    $row  = webhookRow( $page, 'Partner' );

    expect( $page )->toMatchArray( [ 'canCreate' => false, 'canUpdate' => false, 'canDelete' => false, 'editing' => null ] )
        ->and( $row['form'] )->toBeNull()
        ->and( $row['cells']['actions'] )->toMatchArray( [ 'canEdit' => false, 'enable' => null, 'rotate' => null, 'delete' => null ] );

    $this->post( route( 'artisanpack.ecommerce.admin.webhooks.store' ), [ 'name' => 'Partner', 'url' => 'https://partner.example.test/hooks', 'events' => [ '*' ] ] )->assertForbidden();
    $this->put( webhookRoute( 'update', $subscription ), [ 'name' => 'Renamed', 'url' => 'https://partner.example.test/hooks', 'events' => [ '*' ] ] )->assertForbidden();
    $this->delete( webhookRoute( 'destroy', $subscription ), [ 'token' => 'x' ] )->assertForbidden();
    $this->post( webhookRoute( 'rotate', $subscription ), [ 'token' => 'x' ] )->assertForbidden();
    $this->post( webhookRoute( 'enable', $subscription ) )->assertForbidden();

    expect( $subscription->refresh()->is_active )->toBeFalse();
} );

it( 'does not recreate a subscription deleted while it was being edited', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Partner', 'url' => 'https://partner.example.test/hooks', 'events' => [ 'order.refunded' ] ] );
    $url          = webhookRoute( 'update', $subscription );

    $subscription->delete();

    $this->put( $url, [ 'name' => 'Partner again', 'url' => 'https://partner.example.test/hooks', 'events' => [ 'order.refunded' ] ] )->assertRedirect();

    expect( WebhookSubscription::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This subscription was deleted.' );
} );

it( 'opens the edit drawer from ?edit=', function (): void {
    $subscription = WebhookSubscription::factory()->create( [ 'name' => 'Partner', 'events' => [ 'legacy.event' ] ] );

    $page = webhooksPage( [ 'edit' => (string) $subscription->id ] );

    expect( $page['editing'] )->toMatchArray( [ 'id' => $subscription->id, 'url' => webhookRoute( 'update', $subscription ) ] )
        ->and( $page['editing']['form']['name'] )->toBe( 'Partner' )
        ->and( array_column( $page['eventOptions'], 'value' ) )->toContain( '*' )->toContain( 'legacy.event' );
} );

it( 'ignores an ?edit= id that is unknown, not a number, or not editable', function ( string $edit, bool $canUpdate ): void {
    WebhookSubscription::factory()->create();

    if ( ! $canUpdate ) {
        Gate::define( 'ecommerce.webhookSubscription.update', static fn (): bool => false );
    }

    $id = 'first' === $edit ? (string) WebhookSubscription::query()->value( 'id' ) : $edit;

    expect( webhooksPage( [ 'edit' => $id ] )['editing'] )->toBeNull();
} )->with( [
    'unknown'      => [ '9999', true ],
    'not a number' => [ '1abc', true ],
    'not editable' => [ 'first', false ],
] );
