<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\Models\CustomerNotificationPreference;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers\OrdersTabPresenter;

beforeEach( function (): void {
    grantAbilities( [ 'customer.viewAny', 'customer.view', 'customer.update', 'order.viewAny', 'order.view' ] );
    $this->actingAs( makeUser() );
} );

/**
 * One tab's props on a customer's page.
 *
 * @param  Customer              $customer  The customer.
 * @param  string                $tab       The tab key.
 * @param  array<string, mixed>  $query     More query parameters.
 *
 * @return array<string, mixed>|null
 */
function customerTab( Customer $customer, string $tab, array $query = [] ): ?array
{
    $props = pageProps( test()->get( route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $customer->id, 'tab' => $tab ] + $query ) )->assertOk() );

    expect( $props['tab'] )->toBe( $tab );

    return $props['tabContent']['props'];
}

/**
 * A customer route's URL.
 *
 * @param  string                $name        The route name after `customers.`.
 * @param  array<string, mixed>  $parameters  Route parameters.
 *
 * @return string
 */
function customerRoute( string $name, array $parameters ): string
{
    return route( 'artisanpack.ecommerce.admin.customers.' . $name, $parameters );
}

describe( 'orders tab', function (): void {
    it( 'lists the customer\'s orders newest first, with links', function (): void {
        $customer = Customer::factory()->create();
        $old      = Order::factory()->create( [ 'customer_id' => $customer->id, 'order_number' => 'OLD00001', 'placed_at' => now()->subYear() ] );
        Order::factory()->create( [ 'customer_id' => $customer->id, 'order_number' => 'NEW00001', 'placed_at' => now(), 'total_amount' => 4250, 'currency' => 'USD' ] );
        Order::factory()->create( [ 'order_number' => 'OTHER001' ] );

        $tab = customerTab( $customer, 'orders' );

        expect( array_column( $tab['orders'], 'number' ) )->toBe( [ 'NEW00001', 'OLD00001' ] )
            ->and( $tab['orders'][1]['url'] )->toBe( route( 'artisanpack.ecommerce.admin.orders.show', [ 'order' => $old->id ] ) )
            ->and( $tab['orders'][0]['total']['formatted'] )->toBe( '$42.50' )
            ->and( $tab['orders'][0]['status']['label'] )->toBe( 'Pending' )
            ->and( $tab['orders'][0] )->toHaveKeys( [ 'payment', 'fulfillment', 'items', 'placed' ] )
            ->and( $tab['pagination']['total'] )->toBe( 2 );
    } );

    it( 'paginates on its own query parameter', function (): void {
        $customer = Customer::factory()->create();
        Order::factory()->count( OrdersTabPresenter::PER_PAGE + 2 )->create( [ 'customer_id' => $customer->id ] );

        $first  = customerTab( $customer, 'orders' );
        $second = customerTab( $customer, 'orders', [ 'orders_page' => 2 ] );

        expect( $first['orders'] )->toHaveCount( OrdersTabPresenter::PER_PAGE )
            ->and( $first['pagination']['nextUrl'] )->toContain( 'orders_page=2' )
            ->and( $first['pagination']['nextUrl'] )->toContain( 'tab=orders' )
            ->and( $second['orders'] )->toHaveCount( 2 );
    } );

    it( 'sends no orders without order.viewAny, even when asked for directly', function (): void {
        Gate::define( 'ecommerce.order.viewAny', static fn (): bool => false );

        $customer = Customer::factory()->create();
        Order::factory()->create( [ 'customer_id' => $customer->id, 'order_number' => 'HIDDEN01' ] );

        expect( OrdersTabPresenter::present( $customer, auth()->user() ) )->toBe( [ 'canList' => false, 'orders' => [], 'pagination' => null ] );
    } );

    it( 'sends nothing without customer.view', function (): void {
        Gate::define( 'ecommerce.customer.view', static fn (): bool => false );

        expect( OrdersTabPresenter::present( Customer::factory()->create(), auth()->user() ) )->toBeNull();
    } );
} );

describe( 'addresses tab', function (): void {
    it( 'lists addresses with their default flags, defaults first', function (): void {
        $customer = Customer::factory()->create();
        CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'label' => 'Office', 'address1' => '2 Work Ave' ] );
        CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'label' => 'Home', 'address1' => '1 Home St', 'is_default_shipping' => true ] );

        $tab = customerTab( $customer, 'addresses' );

        expect( array_column( $tab['addresses'], 'title' ) )->toBe( [ 'Home', 'Office' ] )
            ->and( $tab['addresses'][0]['isDefaultShipping'] )->toBeTrue()
            ->and( $tab['addresses'][0]['isDefaultBilling'] )->toBeFalse()
            ->and( $tab['addresses'][0]['address']['lines'] )->toContain( '1 Home St' )
            ->and( $tab['addresses'][0]['values']['address1'] )->toBe( '1 Home St' )
            ->and( $tab['canUpdate'] )->toBeTrue()
            ->and( $tab['form']['fields'] )->not->toBeEmpty()
            ->and( $tab['addresses'][0]['deleteToken'] )->toBeString()
            ->and( $tab )->not->toHaveKey( 'deleteToken' )
            ->and( $tab['urls']['store'] )->toBe( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ) );
    } );

    it( 'titles an unlabelled address by its first line', function (): void {
        $customer = Customer::factory()->create();
        CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'label' => null, 'address1' => '88 Harbour Road' ] );

        expect( customerTab( $customer, 'addresses' )['addresses'][0]['title'] )->toBe( '88 Harbour Road' );
    } );

    it( 'adds an address', function (): void {
        $customer = Customer::factory()->create();

        $this->post( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ), [
            'label'              => 'Phone order',
            'address1'           => '10 Downing St',
            'address2'           => '  ',
            'city'               => 'London',
            'country_code'       => 'gb',
            'is_default_billing' => true,
        ] )->assertSessionHasErrors( 'country_code' );

        $this->post( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ), [
            'label'              => 'Phone order',
            'address1'           => '10 Downing St',
            'address2'           => '  ',
            'city'               => 'London',
            'country_code'       => 'GB',
            'is_default_billing' => true,
        ] )->assertSessionHasNoErrors()->assertRedirect();

        $address = CustomerAddress::query()->where( 'customer_id', $customer->id )->sole();

        expect( $address )
            ->label->toBe( 'Phone order' )
            ->country_code->toBe( 'GB' )
            ->is_default_billing->toBeTrue()
            ->address2->toBeNull()
            ->and( queuedToasts() )->toContain( 'Address added.' );
    } );

    it( 'keeps address text with angle brackets intact and trims it', function (): void {
        $customer = Customer::factory()->create();

        $this->post( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ), [
            'label'        => '  Flat <3B>  ',
            'address1'     => 'Unit <12>, 10 Downing St',
            'city'         => 'London',
            'country_code' => 'GB',
        ] )->assertSessionHasNoErrors();

        expect( CustomerAddress::query()->where( 'customer_id', $customer->id )->sole() )
            ->label->toBe( 'Flat <3B>' )
            ->address1->toBe( 'Unit <12>, 10 Downing St' );
    } );

    it( 'validates the address', function (): void {
        $customer = Customer::factory()->create();

        $this->post( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ), [ 'country_code' => 'ZZ' ] )
            ->assertSessionHasErrors( [ 'address1', 'city', 'country_code' ] );
    } );

    it( 'edits an address', function (): void {
        $customer = Customer::factory()->create();
        $address  = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '1 Old Rd', 'city' => 'Leeds', 'country_code' => 'GB' ] );

        $this->patch( customerRoute( 'addresses.update', [ 'customer' => $customer->id, 'address' => $address->id ] ), [ 'address1' => '2 New Rd', 'city' => 'Leeds', 'country_code' => 'GB' ] )
            ->assertSessionHasNoErrors();

        expect( $address->fresh()->address1 )->toBe( '2 New Rd' )
            ->and( queuedToasts() )->toContain( 'Address saved.' );
    } );

    it( 'does not touch another customer\'s address', function (): void {
        $customer = Customer::factory()->create();
        $other    = CustomerAddress::factory()->create( [ 'address1' => 'Not yours' ] );
        $keys     = [ 'customer' => $customer->id, 'address' => $other->id ];

        $this->patch( customerRoute( 'addresses.update', $keys ), [ 'address1' => 'Mine now', 'city' => 'Leeds', 'country_code' => 'GB' ] )->assertRedirect();
        $this->post( customerRoute( 'addresses.default', $keys ), [ 'kind' => 'shipping' ] )->assertRedirect();
        $this->delete( customerRoute( 'addresses.destroy', $keys ), [ 'token' => 'x' ] )->assertRedirect();

        expect( $other->fresh() )
            ->address1->toBe( 'Not yours' )
            ->is_default_shipping->toBeFalse()
            ->and( queuedToasts() )->toContain( 'That address no longer exists.' );
    } );

    it( 'moves the default to another address', function (): void {
        $customer = Customer::factory()->create();
        $first    = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'is_default_shipping' => true ] );
        $second   = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );

        $this->post( customerRoute( 'addresses.default', [ 'customer' => $customer->id, 'address' => $second->id ] ), [ 'kind' => 'shipping' ] )
            ->assertSessionHasNoErrors();

        expect( $second->fresh()->is_default_shipping )->toBeTrue()
            ->and( $first->fresh()->is_default_shipping )->toBeFalse()
            ->and( queuedToasts() )->toContain( 'Default shipping address set.' );

        $this->post( customerRoute( 'addresses.default', [ 'customer' => $customer->id, 'address' => $second->id ] ), [ 'kind' => 'gift' ] )
            ->assertSessionHasErrors( 'kind' );
    } );

    it( 'deletes an address once per token', function (): void {
        $customer = Customer::factory()->create();
        $address  = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id, 'address1' => '1 First St' ] );
        $tab      = customerTab( $customer, 'addresses' );
        $token    = collect( $tab['addresses'] )->firstWhere( 'id', $address->id )['deleteToken'];

        $this->delete( customerRoute( 'addresses.destroy', [ 'customer' => $customer->id, 'address' => $address->id ] ), [ 'token' => $token ] )
            ->assertSessionHasNoErrors();

        expect( CustomerAddress::query()->whereKey( $address->id )->exists() )->toBeFalse()
            ->and( queuedToasts() )->toContain( 'Address deleted.' );
    } );

    it( 'refuses one address\'s delete token for another address', function (): void {
        $customer = Customer::factory()->create();
        $address  = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );
        $other    = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );
        $token    = collect( customerTab( $customer, 'addresses' )['addresses'] )->firstWhere( 'id', $address->id )['deleteToken'];

        $this->delete( customerRoute( 'addresses.destroy', [ 'customer' => $customer->id, 'address' => $other->id ] ), [ 'token' => $token ] );

        expect( CustomerAddress::query()->whereKey( $other->id )->exists() )->toBeTrue()
            ->and( CustomerAddress::query()->whereKey( $address->id )->exists() )->toBeTrue();
    } );

    it( 'refuses changes without customer.update', function (): void {
        Gate::define( 'ecommerce.customer.update', static fn (): bool => false );

        $customer = Customer::factory()->create();
        $address  = CustomerAddress::factory()->create( [ 'customer_id' => $customer->id ] );
        $keys     = [ 'customer' => $customer->id, 'address' => $address->id ];
        $tab      = customerTab( $customer, 'addresses' );

        expect( $tab )->toMatchArray( [ 'canUpdate' => false, 'form' => null, 'urls' => [ 'store' => null ] ] )
            ->and( $tab['addresses'][0]['urls'] )->toBeNull()
            ->and( $tab['addresses'][0]['deleteToken'] )->toBeNull();

        $this->post( customerRoute( 'addresses.store', [ 'customer' => $customer->id ] ), [ 'address1' => 'x', 'city' => 'y', 'country_code' => 'GB' ] )->assertForbidden();
        $this->patch( customerRoute( 'addresses.update', $keys ), [ 'address1' => 'x', 'city' => 'y', 'country_code' => 'GB' ] )->assertForbidden();
        $this->post( customerRoute( 'addresses.default', $keys ), [ 'kind' => 'shipping' ] )->assertForbidden();
        $this->delete( customerRoute( 'addresses.destroy', $keys ), [ 'token' => 'x' ] )->assertForbidden();

        expect( CustomerAddress::query()->where( 'customer_id', $customer->id )->count() )->toBe( 1 );
    } );

    it( 'sends an empty list without addresses', function (): void {
        $tab = customerTab( Customer::factory()->create(), 'addresses' );

        expect( $tab['addresses'] )->toBe( [] )
            ->and( $tab['empty'] )->toMatchArray( [ 'label' => '', 'is_default_shipping' => false, 'address1' => '' ] );
    } );
} );

describe( 'notification preferences tab', function (): void {
    it( 'shows the preferences with transactional messages locked', function (): void {
        $customer = Customer::factory()->create( [ 'accepts_marketing' => false ] );
        $tab      = customerTab( $customer, 'notifications' );

        expect( array_column( $tab['categories'], 'label', 'key' ) )->toMatchArray( [ 'transactional' => 'Order and account messages', 'review-requests' => 'Review requests', 'marketing' => 'Marketing' ] )
            ->and( array_column( $tab['categories'], 'locked', 'key' )['transactional'] )->toBeTrue()
            ->and( array_column( $tab['channels'], 'label', 'key' )['mail'] )->toBe( 'Email' )
            ->and( $tab['values']['mail']['marketing'] )->toBeFalse()
            ->and( $tab['values']['mail']['review-requests'] )->toBeTrue()
            ->and( $tab['url'] )->toBe( customerRoute( 'preferences.update', [ 'customer' => $customer->id ] ) );
    } );

    it( 'saves an admin override but never writes transactional', function (): void {
        $customer = Customer::factory()->create();

        $this->put( customerRoute( 'preferences.update', [ 'customer' => $customer->id ] ), [
            'preferences' => [ 'mail' => [ 'review-requests' => false, 'transactional' => false, 'shipping-updates' => true ] ],
        ] )->assertSessionHasNoErrors();

        expect( queuedToasts() )->toContain( 'Notification preferences saved.' )
            ->and( CustomerNotificationPreference::query()->where( 'customer_id', $customer->id )->where( 'category', 'review-requests' )->value( 'is_enabled' ) )->toBeFalse()
            ->and( CustomerNotificationPreference::query()->where( 'customer_id', $customer->id )->where( 'category', 'transactional' )->exists() )->toBeFalse()
            ->and( customerTab( $customer, 'notifications' )['values']['mail']['transactional'] )->toBeTrue();
    } );

    it( 'validates the switches', function (): void {
        $this->put( customerRoute( 'preferences.update', [ 'customer' => Customer::factory()->create()->id ] ), [ 'preferences' => [ 'mail' => [ 'marketing' => 'maybe' ] ] ] )
            ->assertSessionHasErrors( 'preferences.mail.marketing' );
    } );

    it( 'refuses to save without customer.update', function (): void {
        Gate::define( 'ecommerce.customer.update', static fn (): bool => false );

        $customer = Customer::factory()->create();

        expect( customerTab( $customer, 'notifications' ) )->toMatchArray( [ 'canUpdate' => false, 'url' => null ] );

        $this->put( customerRoute( 'preferences.update', [ 'customer' => $customer->id ] ), [ 'preferences' => [] ] )->assertForbidden();
    } );
} );

it( 'answers 404 for a write on a missing customer', function (): void {
    $this->patch( customerRoute( 'update', [ 'customer' => 999 ] ), [] )->assertNotFound();
    $this->put( customerRoute( 'preferences.update', [ 'customer' => 999 ] ), [] )->assertNotFound();
} );

it( 'answers 403, not 404, for a write on a missing customer when the user cannot list customers', function (): void {
    Gate::define( 'ecommerce.customer.viewAny', static fn (): bool => false );

    $this->patch( customerRoute( 'update', [ 'customer' => 999 ] ), [] )->assertForbidden();
    $this->delete( customerRoute( 'destroy', [ 'customer' => 999 ] ), [] )->assertForbidden();
    $this->put( customerRoute( 'preferences.update', [ 'customer' => 999 ] ), [] )->assertForbidden();
} );
