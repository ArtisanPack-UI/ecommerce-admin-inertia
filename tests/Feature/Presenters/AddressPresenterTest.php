<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\CustomerAddress;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Countries;

$address = [
    'first_name'   => 'Ada',
    'last_name'    => 'Lovelace',
    'company'      => 'Analytical Engines Ltd',
    'phone'        => '+44 20 7946 0000',
    'address1'     => '12 St James Square',
    'address2'     => 'Flat 3',
    'city'         => 'London',
    'region'       => null,
    'region_code'  => null,
    'postal_code'  => 'SW1Y 4JH',
    'country_code' => 'GB',
];

it( 'presents an order address array', function () use ( $address ): void {
    expect( AddressPresenter::present( $address ) )->toBe( [
        'name'  => 'Ada Lovelace',
        'lines' => [ 'Analytical Engines Ltd', '12 St James Square', 'Flat 3', 'London', 'SW1Y 4JH', 'United Kingdom' ],
        'phone' => '+44 20 7946 0000',
        'empty' => false,
    ] );
} );

it( 'presents the engine Address value object and a customer address model', function () use ( $address ): void {
    $model = CustomerAddress::query()->create( [ 'customer_id' => Customer::factory()->create()->getKey() ] + array_diff_key( $address, [ 'region_code' => true ] ) );

    expect( AddressPresenter::present( Address::fromArray( $address ) )['name'] )->toBe( 'Ada Lovelace' )
        ->and( AddressPresenter::present( $model, false ) )->toMatchArray( [ 'name' => 'Ada Lovelace', 'phone' => null ] );
} );

it( 'localizes the country name', function () use ( $address ): void {
    app()->setLocale( 'de' );

    expect( AddressPresenter::present( $address )['lines'] )->toContain( 'Vereinigtes Königreich' );
} );

it( 'says when there is no address', function (): void {
    expect( AddressPresenter::present( null ) )->toBe( [ 'name' => null, 'lines' => [], 'phone' => null, 'empty' => true ] );
} );

it( 'writes the lines in the country\'s order', function ( array $fields, array $lines ): void {
    expect( AddressPresenter::present( $fields )['lines'] )->toBe( $lines );
} )->with( [
    'United States' => [
        [ 'address1' => '2140 Lakeshore Drive', 'city' => 'Austin', 'region' => 'TX', 'postal_code' => '78704', 'country_code' => 'US' ],
        [ '2140 Lakeshore Drive', 'Austin, TX 78704', 'United States' ],
    ],
    'France' => [
        [ 'address1' => '18 rue des Lilas', 'city' => 'Lyon', 'postal_code' => '69003', 'country_code' => 'FR' ],
        [ '18 rue des Lilas', '69003 Lyon', 'France' ],
    ],
    'United Kingdom' => [
        [ 'address1' => '12 St James Square', 'city' => 'London', 'region' => 'Greater London', 'postal_code' => 'SW1Y 4JH', 'country_code' => 'GB' ],
        [ '12 St James Square', 'London', 'Greater London', 'SW1Y 4JH', 'United Kingdom' ],
    ],
    'region code only' => [
        [ 'address1' => '1 Main St', 'city' => 'Springfield', 'region_code' => 'IL', 'postal_code' => '62701', 'country_code' => 'US' ],
        [ '1 Main St', 'Springfield, IL 62701', 'United States' ],
    ],
] );

it( 'lists every ISO 3166-1 country', function (): void {
    expect( Countries::CODES )->toHaveCount( 249 )
        ->and( Countries::name( 'de', 'en' ) )->toBe( 'Germany' )
        ->and( Countries::name( 'XX' ) )->toBe( 'XX' )
        ->and( Countries::options( 'en' )[0] )->toBe( [ 'id' => 'AF', 'name' => 'Afghanistan' ] );
} );

it( 'builds the address form with the fields, countries and labels per country', function (): void {
    $form = AddressPresenter::form();

    expect( array_column( $form['fields'], 'name' ) )->toBe( [ 'first_name', 'last_name', 'company', 'address1', 'address2', 'city', 'region', 'postal_code', 'phone' ] )
        ->and( $form['fields'][3] )->toBe( [ 'name' => 'address1', 'label' => 'Address', 'autocomplete' => 'address-line1', 'required' => true, 'wide' => true ] )
        ->and( $form['countries'] )->toHaveCount( 249 )
        ->and( $form['localityLabels']['US'] )->toBe( [ 'region' => 'State', 'postal_code' => 'ZIP code' ] )
        ->and( $form['localityLabels']['IE'] )->toBe( [ 'region' => 'County', 'postal_code' => 'Eircode' ] )
        ->and( $form['localityLabels']['*'] )->toBe( [ 'region' => 'State / region', 'postal_code' => 'Postal code' ] )
        ->and( array_column( AddressPresenter::form( false )['fields'], 'name' ) )->toBe( [ 'address1', 'address2', 'city', 'region', 'postal_code' ] );
} );
