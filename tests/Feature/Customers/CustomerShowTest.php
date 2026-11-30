<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'customer.viewAny', 'customer.view', 'customer.update', 'customer.delete', 'order.viewAny', 'order.view' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A customer's page props.
 *
 * @param  Customer              $customer  The customer.
 * @param  array<string, mixed>  $query     Query parameters.
 *
 * @return array<string, mixed>
 */
function customerPage( Customer $customer, array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $customer->id ] + $query ) )->assertOk() );
}

it( 'renders the header stats', function (): void {
    $customer = Customer::factory()->create( [
        'first_name'           => 'Ada',
        'last_name'            => 'Lovelace',
        'email'                => 'ada@example.test',
        'orders_count'         => 4,
        'total_spent_amount'   => 40000,
        'total_spent_currency' => 'USD',
        'last_ordered_at'      => Carbon::parse( '2026-09-10' ),
    ] );
    Order::factory()->create( [ 'customer_id' => $customer->id, 'placed_at' => Carbon::parse( '2025-02-03' ) ] );
    Order::factory()->create( [ 'customer_id' => $customer->id, 'placed_at' => Carbon::parse( '2026-09-10' ) ] );

    $this->get( route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $customer->id ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Customers/Show' )
            ->where( 'customerId', $customer->id )
            ->where( 'customer.title', 'Ada Lovelace' )
            ->where( 'customer.email', 'ada@example.test' )
            ->where( 'stats.lifetimeValue.formatted', '$400.00' )
            ->where( 'stats.orderCount', 4 )
            ->where( 'stats.averageOrderValue.formatted', '$100.00' )
            ->where( 'stats.firstOrderAt.label', 'February 3, 2025' )
            ->where( 'stats.lastOrderAt.label', 'September 10, 2026' )
            ->where( 'urls.index', route( 'artisanpack.ecommerce.admin.customers.index' ) )
            ->where( 'urls.update', route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ) )
            ->etc() );
} );

it( 'sends no average or order dates when there are no orders', function (): void {
    $stats = customerPage( Customer::factory()->create() )['stats'];

    expect( $stats['averageOrderValue'] )->toBeNull()
        ->and( $stats['firstOrderAt'] )->toBeNull()
        ->and( $stats['lastOrderAt'] )->toBeNull();
} );

it( 'sends no "customer since" date when it is missing', function (): void {
    $customer = Customer::factory()->create();
    Customer::query()->whereKey( $customer->id )->update( [ 'created_at' => null ] );

    expect( customerPage( $customer )['customer']['createdAt'] )->toBeNull();
} );

it( 'answers 403, not 404, for a missing customer when the user cannot list customers', function (): void {
    $url = route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => 999 ] );

    $this->get( $url )->assertNotFound();

    Gate::define( 'ecommerce.customer.viewAny', static fn (): bool => false );

    $this->get( $url )->assertForbidden();
} );

it( 'titles the page by email for a customer without a name', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => null, 'last_name' => null, 'email' => 'anon@example.test' ] );

    expect( customerPage( $customer )['customer'] )->toMatchArray( [ 'name' => null, 'title' => 'anon@example.test' ] );
} );

it( 'is denied without customer.view', function (): void {
    Gate::define( 'ecommerce.customer.view', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => Customer::factory()->create()->id ] ) )->assertForbidden();
} );

it( 'lists the built-in tabs and opens the orders tab first', function (): void {
    $props = customerPage( Customer::factory()->create() );

    expect( array_column( $props['tabs'], 'label', 'key' ) )->toBe( [
        'orders'        => 'Orders',
        'addresses'     => 'Addresses',
        'notifications' => 'Notification preferences',
        'notes'         => 'Notes',
        'activity'      => 'Activity',
    ] )
        ->and( array_column( $props['tabs'], 'component' ) )->toBe( [ 'orders', 'addresses', 'notifications', 'notes', 'activity' ] )
        ->and( $props['tab'] )->toBe( 'orders' )
        ->and( $props['tabContent']['key'] )->toBe( 'orders' )
        ->and( $props['tabContent']['props']['canList'] )->toBeTrue();
} );

it( 'hides the orders tab without order.viewAny', function (): void {
    Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

    $props = customerPage( Customer::factory()->create() );

    expect( array_column( $props['tabs'], 'key' ) )->not->toContain( 'orders' )
        ->and( $props['tab'] )->toBe( 'addresses' );

    expect( customerPage( Customer::factory()->create(), [ 'tab' => 'orders' ] )['tab'] )->toBe( 'addresses' );
} );

it( 'builds only the open tab', function (): void {
    $customer = Customer::factory()->create();
    CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '12 Analytical Row' ] );

    expect( json_encode( customerPage( $customer ) ) )->not->toContain( '12 Analytical Row' );

    $props = customerPage( $customer, [ 'tab' => 'addresses' ] );

    expect( $props['tab'] )->toBe( 'addresses' )
        ->and( $props['tabContent']['component'] )->toBe( 'addresses' )
        ->and( $props['tabContent']['props']['addresses'][0]['address']['lines'] )->toContain( '12 Analytical Row' );
} );

it( 'sends the notes and activity tabs for the customer', function (): void {
    $customer = Customer::factory()->create();

    $notes    = customerPage( $customer, [ 'tab' => 'notes' ] )['tabContent']['props'];
    $activity = customerPage( $customer, [ 'tab' => 'activity', 'timeline_filter' => 'notes' ] )['tabContent']['props'];

    expect( $notes['subject'] )->toBe( [ 'type' => 'customer', 'id' => $customer->id ] )
        ->and( $notes['isOrder'] )->toBeFalse()
        ->and( $activity['subject']['type'] )->toBe( 'customer' )
        ->and( $activity['filter'] )->toBe( 'notes' );
} );

it( 'adds a tab a satellite registers, and leaves out tabs the user may not see', function (): void {
    $registry = app( CustomerTabRegistry::class );
    $registry->register( 'points', static fn (): string => 'Points', 'loyaltyPoints', 100, static fn ( Customer $customer ): array => [ 'balance' => 42, 'customer' => $customer->id ] );
    $registry->register( 'plain', 'Plain', 'plainTab', 110 );
    $registry->register( 'secret', 'Secret', 'secretTab', 120, null, 'report.view' );
    $registry->register( 'broken', 'Broken', 'brokenTab', 130, static fn (): array => throw new RuntimeException( 'boom' ) );
    $registry->unregister( 'notifications' );

    $customer = Customer::factory()->create();
    $props    = customerPage( $customer );

    expect( array_column( $props['tabs'], 'key' ) )->toBe( [ 'orders', 'addresses', 'notes', 'activity', 'points', 'plain', 'broken' ] )
        ->and( customerPage( $customer, [ 'tab' => 'points' ] )['tabContent'] )->toBe( [ 'key' => 'points', 'component' => 'loyaltyPoints', 'props' => [ 'balance' => 42, 'customer' => $customer->id ] ] )
        ->and( customerPage( $customer, [ 'tab' => 'plain' ] )['tabContent']['props'] )->toBe( [ 'customerId' => $customer->id ] )
        ->and( customerPage( $customer, [ 'tab' => 'broken' ] )['tabContent'] )->toBe( [ 'key' => 'broken', 'component' => 'brokenTab', 'props' => null ] )
        ->and( customerPage( $customer, [ 'tab' => 'secret' ] )['tab'] )->toBe( 'orders' );
} );

it( 'falls back to the first tab when the URL names an unknown one', function (): void {
    expect( customerPage( Customer::factory()->create(), [ 'tab' => 'nope' ] )['tab'] )->toBe( 'orders' );
} );

it( 'edits the name and phone', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelance' ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [
        'first_name' => 'Ada',
        'last_name'  => '  Lovelace  ',
        'phone'      => '+44 20 7946 0000',
    ] )->assertSessionHasNoErrors()->assertRedirect();

    expect( $customer->fresh() )
        ->last_name->toBe( 'Lovelace' )
        ->phone->toBe( '+44 20 7946 0000' )
        ->and( queuedToasts() )->toContain( 'Customer saved.' );
} );

it( 'keeps names with angle brackets intact', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace' ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'first_name' => 'Ada', 'last_name' => '  O<Brien  ' ] )
        ->assertSessionHasNoErrors();

    expect( $customer->fresh()->last_name )->toBe( 'O<Brien' )
        ->and( customerPage( $customer )['customer']['title'] )->toBe( 'Ada O<Brien' );
} );

it( 'tells satellites and webhooks about the edit through the engine hook', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'accepts_marketing' => false ] );
    $heard    = [];

    addAction( 'ap.ecommerce.customer.updated', static function ( Customer $updated, array $changes ) use ( &$heard ): void {
        $heard[] = [ $updated->id, $changes ];
    }, 10, 2 );

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'first_name' => 'Augusta', 'accepts_marketing' => true ] )
        ->assertSessionHasNoErrors();

    removeAllActions( 'ap.ecommerce.customer.updated' );

    expect( $heard )->toHaveCount( 1 )
        ->and( $heard[0][0] )->toBe( $customer->id )
        ->and( $heard[0][1] )->toContain( 'first_name', 'accepts_marketing', 'accepts_marketing_at' );
} );

it( 'records when marketing consent is given and clears it when withdrawn', function (): void {
    Carbon::setTestNow( '2026-10-01 12:00:00' );

    $customer = Customer::factory()->create( [ 'accepts_marketing' => false ] );
    $url      = route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] );

    $this->patch( $url, [ 'accepts_marketing' => true ] );

    expect( $customer->fresh() )
        ->accepts_marketing->toBeTrue()
        ->accepts_marketing_at->toDateTimeString()->toBe( '2026-10-01 12:00:00' )
        ->and( customerPage( $customer )['customer']['acceptsMarketingAt']['label'] )->toBe( 'October 1, 2026' );

    $this->patch( $url, [ 'accepts_marketing' => false ] );

    expect( $customer->fresh() )
        ->accepts_marketing->toBeFalse()
        ->accepts_marketing_at->toBeNull();

    Carbon::setTestNow();
} );

it( 'keeps the consent date when consent does not change', function (): void {
    $customer = Customer::factory()->create( [ 'accepts_marketing' => true, 'accepts_marketing_at' => Carbon::parse( '2025-01-01' ) ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'first_name' => 'New', 'accepts_marketing' => true ] );

    expect( $customer->fresh()->accepts_marketing_at->toDateString() )->toBe( '2025-01-01' );
} );

it( 'changes only the details a partial edit sends', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'accepts_marketing' => true, 'accepts_marketing_at' => now() ] );

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'phone' => '555 0100' ] )
        ->assertSessionHasNoErrors();

    $customer->refresh();

    expect( $customer->phone )->toBe( '555 0100' )
        ->and( $customer->first_name )->toBe( 'Ada' )
        ->and( $customer->last_name )->toBe( 'Lovelace' )
        ->and( (bool) $customer->accepts_marketing )->toBeTrue()
        ->and( $customer->accepts_marketing_at )->not->toBeNull();
} );

it( 'validates the details', function (): void {
    $customer = Customer::factory()->create();

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'first_name' => str_repeat( 'a', 121 ), 'phone' => 'call me maybe' ] )
        ->assertSessionHasErrors( [
            'first_name',
            'phone' => 'Use only digits, spaces, and + ( ) . - / x in the phone number.',
        ] );
} );

it( 'refuses to edit without customer.update', function (): void {
    Gate::define( 'ecommerce.customer.update', static fn (): bool => false );

    $customer = Customer::factory()->create( [ 'first_name' => 'Ada' ] );

    expect( customerPage( $customer )['can']['update'] )->toBeFalse();

    $this->patch( route( 'artisanpack.ecommerce.admin.customers.update', [ 'customer' => $customer->id ] ), [ 'first_name' => 'Eve' ] )->assertForbidden();

    expect( $customer->fresh()->first_name )->toBe( 'Ada' );
} );

it( 'requires the email typed back to delete', function (): void {
    $customer = Customer::factory()->create( [ 'email' => 'ada@example.test' ] );
    $deletion = customerPage( $customer )['deletion'];

    expect( $deletion )->toMatchArray( [ 'email' => 'ada@example.test', 'url' => route( 'artisanpack.ecommerce.admin.customers.destroy', [ 'customer' => $customer->id ] ) ] );

    $this->delete( $deletion['url'], [ 'confirmation' => 'someone@example.test', 'token' => $deletion['token'] ] )
        ->assertSessionHasErrors( [ 'confirmation' => 'Type the customer\'s email exactly to confirm.' ] );

    $this->delete( $deletion['url'], [ 'confirmation' => '', 'token' => $deletion['token'] ] )
        ->assertSessionHasErrors( 'confirmation' );

    expect( Customer::query()->whereKey( $customer->id )->exists() )->toBeTrue();
} );

it( 'deletes the customer, anonymizes their orders, and returns to the list', function (): void {
    $customer = Customer::factory()->create( [ 'email' => 'ada@example.test' ] );
    $order    = Order::factory()->create( [ 'customer_id' => $customer->id, 'email' => 'ada@example.test', 'total_amount' => 5000 ] );
    $deletion = customerPage( $customer )['deletion'];

    $this->delete( $deletion['url'], [ 'confirmation' => ' ADA@example.test ', 'token' => $deletion['token'] ] )
        ->assertSessionHasNoErrors()
        ->assertRedirect( route( 'artisanpack.ecommerce.admin.customers.index' ) );

    expect( queuedToasts() )->toContain( 'Customer deleted. Their orders were kept and anonymized.' );

    $order->refresh();

    expect( Customer::query()->whereKey( $customer->id )->exists() )->toBeFalse()
        ->and( $order->customer_id )->toBeNull()
        ->and( $order->email )->not->toBe( 'ada@example.test' )
        ->and( (int) $order->total_amount )->toBe( 5000 );
} );

it( 'refuses a delete token it did not issue', function (): void {
    $customer = Customer::factory()->create( [ 'email' => 'ada@example.test' ] );

    $this->delete( route( 'artisanpack.ecommerce.admin.customers.destroy', [ 'customer' => $customer->id ] ), [ 'confirmation' => 'ada@example.test', 'token' => 'not-the-token' ] )
        ->assertRedirect();

    expect( queuedToasts() )->toContain( 'This action has expired.' )
        ->and( Customer::query()->whereKey( $customer->id )->exists() )->toBeTrue();
} );

it( 'refuses to delete without customer.delete', function (): void {
    Gate::define( 'ecommerce.customer.delete', static fn (): bool => false );

    $customer = Customer::factory()->create( [ 'email' => 'ada@example.test' ] );
    $props    = customerPage( $customer );

    expect( $props['can']['delete'] )->toBeFalse()
        ->and( $props['deletion'] )->toBeNull();

    $this->delete( route( 'artisanpack.ecommerce.admin.customers.destroy', [ 'customer' => $customer->id ] ), [ 'confirmation' => 'ada@example.test', 'token' => 'x' ] )
        ->assertForbidden();
} );

it( 'leads with the account and marketing details', function (): void {
    $user     = makeUser();
    $customer = Customer::factory()->create( [ 'user_id' => $user->id, 'accepts_marketing' => true, 'accepts_marketing_at' => Carbon::parse( '2024-03-04' ) ] );

    expect( customerPage( $customer )['customer'] )->toMatchArray( [
        'hasAccount'         => true,
        'userId'             => $user->id,
        'acceptsMarketing'   => true,
        'acceptsMarketingAt' => [ 'iso' => Carbon::parse( '2024-03-04' )->toIso8601String(), 'label' => 'March 4, 2024' ],
    ] );
} );

it( 'reads as a guest who has not given consent', function (): void {
    $customer = Customer::factory()->create( [ 'user_id' => null, 'accepts_marketing' => false, 'phone' => null ] );

    expect( customerPage( $customer )['customer'] )->toMatchArray( [
        'hasAccount'         => false,
        'userId'             => null,
        'acceptsMarketing'   => false,
        'acceptsMarketingAt' => null,
        'phone'              => null,
    ] );
} );

it( 'reloads the header and the open tab after a write', function (): void {
    expect( customerPage( Customer::factory()->create() )['reload'] )->toBe( [ 'customer', 'stats', 'can', 'deletion', 'tabs', 'tab', 'tabContent', 'ecommerceAdmin' ] );
} );
