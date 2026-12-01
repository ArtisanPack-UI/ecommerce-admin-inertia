<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Queries\CustomersQuery;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'customer.viewAny', 'customer.view' ] );
    $this->actingAs( makeUser() );
} );

/**
 * The customers list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function customersPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.customers.index', $query ) )->assertOk() );
}

/**
 * The emails on the customers list, in order.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<int, string>
 */
function customerEmails( array $query = [] ): array
{
    return array_map( static fn ( array $row ): string => $row['cells']['email'], customersPage( $query )['table']['rows'] );
}

it( 'renders customers with their counters and badges', function (): void {
    $ada = Customer::factory()->create( [
        'first_name'           => 'Ada',
        'last_name'            => 'Lovelace',
        'email'                => 'ada@example.test',
        'orders_count'         => 3,
        'total_spent_amount'   => 12345,
        'total_spent_currency' => 'USD',
        'accepts_marketing'    => true,
        'user_id'              => 7,
        'last_ordered_at'      => Carbon::parse( '2026-09-01 10:00:00' ),
        'created_at'           => now(),
    ] );
    Customer::factory()->create( [ 'first_name' => 'Grace', 'last_name' => 'Hopper', 'email' => 'grace@example.test', 'created_at' => now()->subDay() ] );

    $this->get( route( 'artisanpack.ecommerce.admin.customers.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page
            ->component( 'EcommerceAdmin/Customers/Index' )
            ->where( 'table.screen', 'customers' )
            ->where( 'table.caption', 'Customers' )
            ->where( 'table.rows.0.key', (string) $ada->id )
            ->where( 'table.rows.0.label', 'Ada Lovelace' )
            ->where( 'table.rows.0.url', route( 'artisanpack.ecommerce.admin.customers.show', [ 'customer' => $ada->id ] ) )
            ->where( 'table.rows.0.cells.name.label', 'Ada Lovelace' )
            ->where( 'table.rows.0.cells.email', 'ada@example.test' )
            ->where( 'table.rows.0.cells.orders', '3' )
            ->where( 'table.rows.0.cells.spent.formatted', '$123.45' )
            ->where( 'table.rows.0.cells.last_order.label', 'September 1, 2026' )
            ->where( 'table.rows.0.cells.marketing', [ 'subscribed' => true, 'label' => 'Subscribed' ] )
            ->where( 'table.rows.0.cells.account', [ 'hasAccount' => true, 'label' => 'Has an account' ] )
            ->where( 'table.rows.1.cells.marketing.label', 'Not subscribed' )
            ->where( 'table.rows.1.cells.account.label', 'Guest' )
            ->where( 'table.rows.1.cells.last_order', '' )
            ->where( 'table.urls.export', route( 'artisanpack.ecommerce.admin.customers.export' ) )
            ->etc() );

    $props = customersPage();

    expect( array_column( $props['table']['columns'], 'key' ) )->toBe( [ 'name', 'email', 'orders', 'spent', 'last_order', 'marketing', 'account' ] )
        ->and( array_column( $props['table']['columns'], 'component', 'key' ) )->toMatchArray( [ 'name' => 'customerName', 'spent' => 'money', 'last_order' => 'customerLastOrder', 'marketing' => 'customerMarketing', 'account' => 'customerAccount' ] )
        ->and( array_column( $props['table']['filters'], 'key' ) )->toBe( [ 'has_account', 'accepts_marketing', 'orders', 'spent', 'last_order' ] )
        ->and( $props['table']['filters'][3]['label'] )->toBe( 'Total spent (USD)' )
        ->and( array_column( $props['table']['bulkActions'], 'key' ) )->toBe( [ 'export' ] );
} );

it( 'reads "No name" for a customer without a name and names the link by email', function (): void {
    Customer::factory()->create( [ 'first_name' => null, 'last_name' => null, 'email' => 'anon@example.test' ] );

    $row = customersPage()['table']['rows'][0];

    expect( $row['cells']['name'] )->toMatchArray( [ 'name' => null, 'label' => 'No name', 'linkLabel' => 'No name (anon@example.test)' ] )
        ->and( $row['label'] )->toBe( 'anon@example.test' );
} );

it( 'is denied without customer.viewAny', function (): void {
    Gate::define( 'ecommerce.customer.viewAny', static fn (): bool => false );

    $this->get( route( 'artisanpack.ecommerce.admin.customers.index' ) )->assertForbidden();
    $this->get( route( 'artisanpack.ecommerce.admin.customers.export' ) )->assertForbidden();
} );

it( 'searches by email, phone, and every word of the name', function (): void {
    Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'countess@example.test', 'phone' => '555-0100' ] );
    Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Byron', 'email' => 'byron@example.test' ] );

    expect( customerEmails( [ 'q' => 'countess' ] ) )->toBe( [ 'countess@example.test' ] )
        ->and( customerEmails( [ 'q' => '0100' ] ) )->toBe( [ 'countess@example.test' ] )
        ->and( customerEmails( [ 'q' => 'ada byr' ] ) )->toBe( [ 'byron@example.test' ] );
} );

it( 'filters by account, marketing consent, order count, spend, and last order', function (): void {
    $loyal = Customer::factory()->create( [ 'email' => 'loyal@example.test', 'user_id' => 1, 'accepts_marketing' => true, 'orders_count' => 12, 'total_spent_amount' => 150000, 'last_ordered_at' => Carbon::parse( '2026-09-20' ) ] );
    $once  = Customer::factory()->create( [ 'email' => 'once@example.test', 'orders_count' => 1, 'total_spent_amount' => 2500, 'last_ordered_at' => Carbon::parse( '2026-01-05' ) ] );
    $never = Customer::factory()->create( [ 'email' => 'never@example.test' ] );

    $ids = static fn ( array $filters ): array => ( new CustomersQuery() )->build( '', $filters )->pluck( 'id' )->sort()->values()->all();

    expect( $ids( [ 'has_account' => '1' ] ) )->toBe( [ $loyal->id ] )
        ->and( $ids( [ 'has_account' => '0' ] ) )->toBe( [ $once->id, $never->id ] )
        ->and( $ids( [ 'accepts_marketing' => '1' ] ) )->toBe( [ $loyal->id ] )
        ->and( $ids( [ 'orders' => [ 'min' => '1', 'max' => '5' ] ] ) )->toBe( [ $once->id ] )
        ->and( $ids( [ 'orders' => [ 'min' => '10' ] ] ) )->toBe( [ $loyal->id ] )
        ->and( $ids( [ 'spent' => [ 'min' => '20', 'max' => '25' ] ] ) )->toBe( [ $once->id ] )
        ->and( $ids( [ 'spent' => [ 'min' => '1000' ] ] ) )->toBe( [ $loyal->id ] )
        ->and( $ids( [ 'last_order' => [ 'from' => '2026-09-01' ] ] ) )->toBe( [ $loyal->id ] )
        ->and( $ids( [ 'last_order' => [ 'to' => '2026-06-30' ] ] ) )->toBe( [ $once->id ] );
} );

it( 'applies the range filters from the URL and ignores values that are not numbers', function (): void {
    Customer::factory()->create( [ 'email' => 'big@example.test', 'orders_count' => 9 ] );
    Customer::factory()->create( [ 'email' => 'small@example.test', 'orders_count' => 1 ] );

    expect( customerEmails( [ 'filters' => [ 'orders' => [ 'min' => '5' ] ] ] ) )->toBe( [ 'big@example.test' ] )
        ->and( customerEmails( [ 'filters' => [ 'orders' => [ 'min' => 'lots' ] ] ] ) )->toHaveCount( 2 );
} );

it( 'sorts by total spent', function (): void {
    Customer::factory()->create( [ 'email' => 'low@example.test', 'total_spent_amount' => 100 ] );
    Customer::factory()->create( [ 'email' => 'high@example.test', 'total_spent_amount' => 900 ] );

    expect( customerEmails( [ 'sort' => 'spent', 'dir' => 'asc' ] ) )->toBe( [ 'low@example.test', 'high@example.test' ] )
        ->and( customerEmails( [ 'sort' => 'spent', 'dir' => 'desc' ] ) )->toBe( [ 'high@example.test', 'low@example.test' ] );
} );

it( 'exports the filtered customers as CSV', function (): void {
    Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.test', 'orders_count' => 2, 'total_spent_amount' => 4200 ] );
    Customer::factory()->create( [ 'first_name' => 'Grace', 'last_name' => 'Hopper', 'email' => 'grace@example.test' ] );

    $content = $this->get( route( 'artisanpack.ecommerce.admin.customers.export', [ 'q' => 'ada' ] ) )->assertOk()->getContent();

    expect( $content )->toContain( 'ada@example.test' )
        ->and( $content )->toContain( 'Ada Lovelace' )
        ->and( $content )->toContain( '42.00' )
        ->and( $content )->not->toContain( 'grace@example.test' );
} );

it( 'exports the selected customers as a bulk action', function (): void {
    $ada = Customer::factory()->create( [ 'email' => 'ada@example.test' ] );
    Customer::factory()->create( [ 'email' => 'grace@example.test' ] );

    $content = $this->post( route( 'artisanpack.ecommerce.admin.customers.bulk' ), [ 'action' => 'export', 'selected' => [ (string) $ada->id ] ] )
        ->assertOk()
        ->getContent();

    expect( $content )->toContain( 'ada@example.test' )
        ->and( $content )->not->toContain( 'grace@example.test' );
} );

it( 'rounds spend bounds finer than the currency inward instead of failing', function (): void {
    $low  = Customer::factory()->create( [ 'email' => 'low@example.test', 'total_spent_amount' => 1012 ] );
    $high = Customer::factory()->create( [ 'email' => 'high@example.test', 'total_spent_amount' => 1013 ] );

    $ids = static fn ( array $filters ): array => ( new CustomersQuery() )->build( '', $filters )->pluck( 'id' )->sort()->values()->all();

    expect( $ids( [ 'spent' => [ 'min' => '10.125' ] ] ) )->toBe( [ $high->id ] )
        ->and( $ids( [ 'spent' => [ 'max' => '10.129' ] ] ) )->toBe( [ $low->id ] )
        ->and( $ids( [ 'spent' => [ 'min' => '1.000' ] ] ) )->toBe( [ $low->id, $high->id ] )
        ->and( customerEmails( [ 'filters' => [ 'spent' => [ 'min' => '10.125' ] ] ] ) )->toBe( [ 'high@example.test' ] );
} );

it( 'rounds spend bounds for a currency without minor units', function (): void {
    config( [ 'artisanpack.ecommerce.base_currency' => 'JPY' ] );

    $ten    = Customer::factory()->create( [ 'total_spent_amount' => 10 ] );
    $eleven = Customer::factory()->create( [ 'total_spent_amount' => 11 ] );

    expect( ( new CustomersQuery() )->build( '', [ 'spent' => [ 'min' => '10.5' ] ] )->pluck( 'id' )->all() )->toBe( [ $eleven->id ] )
        ->and( ( new CustomersQuery() )->build( '', [ 'spent' => [ 'max' => '10.5' ] ] )->pluck( 'id' )->all() )->toBe( [ $ten->id ] );
} );

it( 'sends an empty table when there are no customers', function (): void {
    expect( customersPage()['table']['pagination']['total'] )->toBe( 0 );
} );
