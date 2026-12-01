<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Contracts\ShippingMethodType;
use ArtisanPackUI\Ecommerce\Models\Cart;
use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Models\ShippingZone;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Models\TaxRate;
use ArtisanPackUI\Ecommerce\Registries\ShippingMethodTypeRegistry;
use ArtisanPackUI\Ecommerce\ValueObjects\Address;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ShippingPresenter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Money\Money;

beforeEach( function (): void {
    grantAbilities( [ 'shippingZone.viewAny', 'shippingZone.create', 'shippingZone.update', 'shippingZone.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A shipping route's URL.
 *
 * @param  string                $name        Route name after `shipping.`.
 * @param  array<string, mixed>  $parameters  Route parameters.
 *
 * @return string
 */
function shippingRoute( string $name, array $parameters = [] ): string
{
    return route( 'artisanpack.ecommerce.admin.shipping.' . $name, $parameters );
}

/**
 * The shipping page's props.
 *
 * @return array<string, mixed>
 */
function shippingPage(): array
{
    return pageProps( test()->get( shippingRoute( 'index' ) )->assertOk() );
}

/**
 * A valid zone form.
 *
 * @param  array<string, mixed>  $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function shippingZoneForm( array $overrides = [] ): array
{
    return $overrides + [
        'name'            => 'US West',
        'country_codes'   => [ 'US' ],
        'region_codes'    => '',
        'postal_patterns' => '',
        'priority'        => 0,
        'is_active'       => true,
    ];
}

it( 'renders zones by priority with their methods', function (): void {
    $eu = ShippingZone::factory()->create( [ 'name' => 'Europe', 'country_codes' => [ 'DE', 'FR' ], 'priority' => 2 ] );
    $us = ShippingZone::factory()->create( [ 'name' => 'United States', 'country_codes' => [ 'US' ], 'priority' => 1, 'region_codes' => [ 'CA' ] ] );
    ShippingMethod::factory()->create( [ 'zone_id' => $us->id, 'label' => 'Flat $5', 'key' => 'flat-rate' ] );

    $this->get( shippingRoute( 'index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/Shipping/Index' )->etc() );

    $props = shippingPage();

    expect( array_column( $props['zones'], 'name' ) )->toBe( [ 'United States', 'Europe' ] )
        ->and( $props['zones'][0] )->toMatchArray( [ 'regions' => [ 'CA' ], 'priorityLabel' => 'Priority 1', 'methodCountLabel' => '1 method' ] )
        ->and( $props['zones'][0]['methods'][0] )->toMatchArray( [ 'label' => 'Flat $5', 'typeLabel' => 'Flat rate', 'knownType' => true, 'taxClassLabel' => 'Tax class: shipping default' ] )
        ->and( $props['zones'][0]['labels']['show'] )->toBe( 'Show the methods of United States' )
        ->and( $props['zones'][1]['countries'] )->toBe( 'Germany, France' )
        ->and( $props['nextPriority'] )->toBe( 3 )
        ->and( $eu->exists )->toBeTrue();
} );

it( 'shortens a long country list to three names and a count', function (): void {
    ShippingZone::factory()->create( [ 'country_codes' => [ 'DE', 'FR', 'NL', 'BE', 'AT' ] ] );
    ShippingZone::factory()->create( [ 'country_codes' => [ 'DE', 'FR', 'NL', 'BE' ], 'priority' => 5 ] );

    $zones = shippingPage()['zones'];

    expect( $zones[0]['countriesShort'] )->toBe( 'Germany, France, Netherlands, +2 more' )
        ->and( $zones[0]['countries'] )->toBe( 'Germany, France, Netherlands, Belgium, Austria' )
        ->and( $zones[1]['countriesShort'] )->toBe( 'Germany, France, Netherlands, Belgium' );
} );

it( 'is denied without shippingZone.viewAny', function (): void {
    Gate::define( 'ecommerce.shippingZone.viewAny', static fn (): bool => false );

    $this->get( shippingRoute( 'index' ) )->assertForbidden();
} );

it( 'creates a zone', function (): void {
    $this->post( shippingRoute( 'zones.store' ), shippingZoneForm( [
        'country_codes'   => [ 'us', ' us ' ],
        'region_codes'    => 'ca, or',
        'postal_patterns' => "90*\n97000...97999",
    ] ) )->assertSessionHasNoErrors()->assertRedirect();

    expect( ShippingZone::query()->sole() )
        ->name->toBe( 'US West' )
        ->country_codes->toBe( [ 'US' ] )
        ->region_codes->toBe( [ 'CA', 'OR' ] )
        ->postal_patterns->toBe( [ '90*', '97000...97999' ] )
        ->is_active->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Shipping zone \"US West\" saved.' );
} );

it( 'edits a zone', function (): void {
    $zone = ShippingZone::factory()->create( [ 'name' => 'Old', 'region_codes' => [ 'NY' ] ] );

    expect( shippingPage()['zones'][0]['form']['region_codes'] )->toBe( 'NY' );

    $this->put( shippingRoute( 'zones.update', [ 'zone' => $zone->id ] ), shippingZoneForm( [ 'name' => 'New', 'is_active' => false ] ) )->assertSessionHasNoErrors();

    expect( $zone->refresh() )->name->toBe( 'New' )->region_codes->toBeNull()->is_active->toBeFalse();
} );

it( 'validates the zone', function ( array $data, string $error ): void {
    $this->post( shippingRoute( 'zones.store' ), shippingZoneForm( $data ) )->assertSessionHasErrors( $error );

    expect( ShippingZone::query()->count() )->toBe( 0 );
} )->with( [
    'no name'             => [ [ 'name' => '' ], 'name' ],
    'no countries'        => [ [ 'country_codes' => [] ], 'country_codes' ],
    'bad country'         => [ [ 'country_codes' => [ 'USA' ] ], 'country_codes.0' ],
    'long region'         => [ [ 'region_codes' => str_repeat( 'X', 11 ) ], 'region_codes' ],
    'region with symbols' => [ [ 'region_codes' => 'CA, <b>' ], 'region_codes' ],
    'long postal pattern' => [ [ 'postal_patterns' => str_repeat( '9', 61 ) ], 'postal_patterns' ],
    'priority overflow'   => [ [ 'priority' => '99999999999999999999' ], 'priority' ],
] );

it( 'accepts ISO 3166-2 region codes with the country prefix (L-C2)', function (): void {
    $this->post( shippingRoute( 'zones.store' ), shippingZoneForm( [ 'region_codes' => 'us-ca, OR' ] ) )->assertSessionHasNoErrors();

    expect( ShippingZone::query()->sole()->region_codes )->toBe( [ 'US-CA', 'OR' ] );
} );

it( 'does not recreate a zone deleted while it was being edited', function (): void {
    $zone = ShippingZone::factory()->create( [ 'name' => 'Europe', 'country_codes' => [ 'DE' ] ] );
    $id   = $zone->id;
    $zone->delete();

    $this->put( shippingRoute( 'zones.update', [ 'zone' => $id ] ), shippingZoneForm( [ 'name' => 'Europe again' ] ) );

    expect( ShippingZone::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This shipping zone was deleted.' );
} );

it( 'deletes a zone and its methods after confirmation, once per token', function (): void {
    $zone = ShippingZone::factory()->create( [ 'name' => 'Gone' ] );
    ShippingMethod::factory()->count( 2 )->create( [ 'zone_id' => $zone->id ] );

    $deletion = $this->getJson( shippingRoute( 'zones.deletion', [ 'zone' => $zone->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [ 'type' => 'zone', 'title' => 'Delete "Gone"?', 'body' => 'Its 2 shipping methods are deleted with it.', 'confirmLabel' => 'Delete zone' ] )
        ->and( $deletion['impact'] )->toContain( 'will see no shipping methods unless another zone covers them.' );

    $this->delete( $deletion['url'], [ 'token' => 'forged' ] );

    expect( ShippingZone::query()->count() )->toBe( 1 );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( ShippingZone::query()->count() )->toBe( 0 )
        ->and( ShippingMethod::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'Shipping zone \"Gone\" deleted.' );
} );

it( 'offers each method type\'s settings form', function (): void {
    $method = ShippingMethod::factory()->create( [ 'key' => 'flat-rate', 'config' => [ 'amount' => 500 ] ] );

    $empty  = $this->getJson( shippingRoute( 'methods.config', [ 'key' => 'flat-rate' ] ) )->assertOk()->json( 'configForm' );
    $filled = $this->getJson( shippingRoute( 'methods.config', [ 'key' => 'flat-rate', 'method' => $method->id ] ) )->assertOk()->json( 'configForm' );
    $other  = $this->getJson( shippingRoute( 'methods.config', [ 'key' => 'weight-based', 'method' => $method->id ] ) )->assertOk()->json( 'configForm' );

    expect( $empty )->toMatchArray( [ 'registry' => 'shipping-method', 'entry' => 'flat-rate', 'mode' => 'form', 'model' => 'config' ] )
        ->and( $filled['values']['amount'] )->toBe( 500 )
        ->and( $other['entry'] )->toBe( 'weight-based' )
        ->and( $this->getJson( shippingRoute( 'methods.config' ) )->json( 'configForm' ) )->toBeNull();
} );

it( 'adds a flat-rate method with its settings', function (): void {
    $zone = ShippingZone::factory()->create();
    TaxClass::factory()->create( [ 'key' => 'shipping-tax', 'label' => 'Shipping tax' ] );

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [
        'key'           => 'flat-rate',
        'label'         => 'Flat $5',
        'tax_class_key' => 'shipping-tax',
        'is_active'     => true,
        'config'        => [ 'amount' => 500 ],
    ] )->assertSessionHasNoErrors();

    $method = ShippingMethod::query()->sole();

    expect( $method )
        ->zone_id->toBe( $zone->id )
        ->key->toBe( 'flat-rate' )
        ->tax_class_key->toBe( 'shipping-tax' )
        ->and( $method->config['amount'] )->toBe( 500 )
        ->and( shippingPage()['zones'][0]['methods'][0]['taxClassLabel'] )->toBe( 'Tax class: Shipping tax' );
} );

it( 'edits a method', function (): void {
    $method = ShippingMethod::factory()->create( [ 'label' => 'Standard', 'key' => 'flat-rate', 'config' => [ 'amount' => 500 ] ] );

    $this->put( shippingRoute( 'methods.update', [ 'method' => $method->id ] ), [
        'key'       => 'flat-rate',
        'label'     => 'Express',
        'is_active' => false,
        'config'    => [ 'amount' => 1500 ],
    ] )->assertSessionHasNoErrors();

    expect( $method->refresh() )->label->toBe( 'Express' )->is_active->toBeFalse()
        ->and( $method->config['amount'] )->toBe( 1500 );
} );

it( 'validates the method', function ( array $data, string $error ): void {
    $zone = ShippingZone::factory()->create();

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), $data )->assertSessionHasErrors( $error );

    expect( ShippingMethod::query()->count() )->toBe( 0 );
} )->with( [
    'unknown type'      => [ [ 'key' => 'teleport', 'label' => 'Beam' ], 'key' ],
    'no label'          => [ [ 'key' => 'flat-rate', 'label' => '', 'config' => [ 'amount' => 100 ] ], 'label' ],
    'missing tiers'     => [ [ 'key' => 'weight-based', 'label' => 'By weight' ], 'config.tiers' ],
    'unknown tax class' => [ [ 'key' => 'flat-rate', 'label' => 'Flat', 'tax_class_key' => 'nope', 'config' => [ 'amount' => 100 ] ], 'tax_class_key' ],
] );

it( 'saves a weight-based method with unit kg and tiers', function (): void {
    $zone = ShippingZone::factory()->create();

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [
        'key'    => 'weight-based',
        'label'  => 'By weight',
        'config' => [ 'unit' => 'kg', 'tiers' => [ [ 'max_weight' => '2', 'amount' => 500 ], [ 'max_weight' => '', 'amount' => 1200 ] ] ],
    ] )->assertSessionHasNoErrors();

    expect( ShippingMethod::query()->sole()->config )->toBe( [
        'unit'  => 'kg',
        'tiers' => [ [ 'max_weight' => 2, 'amount' => 500 ], [ 'amount' => 1200 ] ],
    ] );
} );

it( 'refuses tampered method settings instead of failing (L-C1)', function (): void {
    $zone = ShippingZone::factory()->create();
    app( ShippingMethodTypeRegistry::class )->register( 'courier-json', new class implements ShippingMethodType {
        public function key(): string
        {
            return 'courier-json';
        }

        public function label(): string
        {
            return 'Courier';
        }

        public function calculate( Cart $cart, Address $destination, array $config ): ?Money
        {
            return null;
        }
    } );

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [ 'key' => 'courier-json', 'label' => 'Courier', 'config' => [ 'account' => [ 'nested' ] ] ] )
        ->assertSessionHasErrors( 'config' );
    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [ 'key' => 'courier-json', 'label' => 'Courier', 'config' => '["list"]' ] )
        ->assertSessionHasErrors( 'config' );

    expect( ShippingMethod::query()->count() )->toBe( 0 );

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [ 'key' => 'courier-json', 'label' => 'Courier', 'config' => '{"account": "ACME"}' ] )
        ->assertSessionHasNoErrors();

    expect( ShippingMethod::query()->sole()->config )->toBe( [ 'account' => 'ACME' ] );
} );

it( 'reorders methods within a zone', function (): void {
    $zone   = ShippingZone::factory()->create();
    $first  = ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'label' => 'First', 'position' => 0 ] );
    $second = ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'label' => 'Second', 'position' => 1 ] );

    $this->post( shippingRoute( 'methods.move', [ 'method' => $second->id ] ), [ 'direction' => -1 ] );

    expect( array_column( shippingPage()['zones'][0]['methods'], 'label' ) )->toBe( [ 'Second', 'First' ] );

    $this->post( shippingRoute( 'methods.move', [ 'method' => $second->id ] ), [ 'direction' => -1 ] );

    expect( $second->refresh()->position )->toBe( 0 )
        ->and( $first->refresh()->position )->toBe( 1 );
} );

it( 'deletes a method after confirmation', function (): void {
    $method = ShippingMethod::factory()->create( [ 'label' => 'Pickup' ] );

    $deletion = $this->getJson( shippingRoute( 'methods.deletion', [ 'method' => $method->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [ 'type' => 'method', 'body' => null, 'confirmLabel' => 'Delete method' ] );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( ShippingMethod::query()->count() )->toBe( 0 )
        ->and( ShippingZone::query()->count() )->toBe( 1 );
} );

it( 'warns instead of saving a method whose zone or method was deleted', function (): void {
    $zone   = ShippingZone::factory()->create( [ 'country_codes' => [ 'US' ] ] );
    $method = ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'key' => 'flat-rate', 'label' => 'Flat' ] );
    $id     = $method->id;
    $method->delete();

    $this->put( shippingRoute( 'methods.update', [ 'method' => $id ] ), [ 'key' => 'flat-rate', 'label' => 'Flat', 'config' => [ 'amount' => 1 ] ] );

    expect( ShippingMethod::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This shipping method was deleted.' );

    $zoneId = $zone->id;
    $zone->delete();

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zoneId ] ), [ 'key' => 'flat-rate', 'label' => 'Flat', 'config' => [ 'amount' => 1 ] ] );

    expect( ShippingMethod::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'This shipping zone was deleted.' );
} );

it( 'warns about countries no active zone covers', function (): void {
    ShippingZone::factory()->create( [ 'country_codes' => [ 'US' ] ] );
    ShippingZone::factory()->create( [ 'country_codes' => [ 'CA' ], 'region_codes' => [ 'ON' ] ] );
    ShippingZone::factory()->create( [ 'country_codes' => [ 'MX' ], 'is_active' => false ] );
    TaxRate::factory()->create( [ 'country_code' => 'DE' ] );
    TaxRate::factory()->create( [ 'country_code' => 'CA' ] );

    $coverage = shippingPage()['coverage'];

    expect( $coverage['noActiveZones'] )->toBeFalse()
        ->and( array_column( $coverage['uncovered'], 'code' ) )->toBe( [ 'DE', 'MX' ] )
        ->and( $coverage['uncoveredMessage'] )->toBe( 'No active zone covers these countries: Germany, Mexico.' )
        ->and( array_column( $coverage['partial'], 'name' ) )->toBe( [ 'Canada' ] )
        ->and( $coverage['partialMessage'] )->toBe( 'Only part of Canada is covered (by region or postal code).' );
} );

it( 'warns when no zone is active', function (): void {
    ShippingZone::factory()->create( [ 'is_active' => false ] );

    expect( shippingPage()['coverage'] )->toMatchArray( [ 'active' => 0, 'noActiveZones' => true ] );
} );

it( 'caches the countries the coverage warning checks', function (): void {
    TaxRate::factory()->create( [ 'country_code' => 'FR', 'is_active' => true ] );

    expect( ShippingPresenter::storeCountries() )->toBe( [ 'FR' ] );

    TaxRate::factory()->create( [ 'country_code' => 'IT', 'is_active' => true ] );

    expect( ShippingPresenter::storeCountries() )->toBe( [ 'FR' ] );

    Cache::forget( ShippingPresenter::COUNTRIES_CACHE_KEY );

    expect( ShippingPresenter::storeCountries() )->toEqualCanonicalizing( [ 'FR', 'IT' ] );
} );

it( 'hides and refuses controls without the abilities', function (): void {
    Gate::define( 'ecommerce.shippingZone.create', static fn (): bool => false );
    Gate::define( 'ecommerce.shippingZone.update', static fn (): bool => false );
    Gate::define( 'ecommerce.shippingZone.delete', static fn (): bool => false );

    $zone   = ShippingZone::factory()->create( [ 'name' => 'Locked' ] );
    $method = ShippingMethod::factory()->create( [ 'zone_id' => $zone->id ] );
    $props  = shippingPage();

    expect( $props )->toMatchArray( [ 'canCreate' => false, 'canUpdate' => false, 'canDelete' => false ] )
        ->and( $props['zones'][0]['urls'] )->toBe( [ 'update' => null, 'delete' => null, 'storeMethod' => null ] )
        ->and( $props['zones'][0]['methods'][0]['urls'] )->toBe( [ 'update' => null, 'move' => null, 'delete' => null ] );

    $this->post( shippingRoute( 'zones.store' ), shippingZoneForm() )->assertForbidden();
    $this->put( shippingRoute( 'zones.update', [ 'zone' => $zone->id ] ), shippingZoneForm() )->assertForbidden();
    $this->getJson( shippingRoute( 'zones.deletion', [ 'zone' => $zone->id ] ) )->assertForbidden();
    $this->getJson( shippingRoute( 'methods.config', [ 'key' => 'flat-rate' ] ) )->assertForbidden();
    $this->post( shippingRoute( 'methods.move', [ 'method' => $method->id ] ), [ 'direction' => 1 ] )->assertForbidden();
} );

it( 'authorizes zone and method actions against the zone record (L-S6)', function (): void {
    $open   = ShippingZone::factory()->create( [ 'name' => 'Open' ] );
    $locked = ShippingZone::factory()->create( [ 'name' => 'Locked' ] );
    $method = ShippingMethod::factory()->create( [ 'zone_id' => $locked->id, 'label' => 'Locked method', 'key' => 'flat-rate' ] );

    Gate::define( 'ecommerce.shippingZone.update', static fn ( $user, $zone = null ): bool => ! ( $zone instanceof ShippingZone && $zone->is( $locked ) ) );
    Gate::define( 'ecommerce.shippingZone.delete', static fn ( $user, $zone = null ): bool => ! ( $zone instanceof ShippingZone && $zone->is( $locked ) ) );

    $this->put( shippingRoute( 'zones.update', [ 'zone' => $open->id ] ), shippingZoneForm() )->assertSessionHasNoErrors()->assertRedirect();
    $this->put( shippingRoute( 'zones.update', [ 'zone' => $locked->id ] ), shippingZoneForm() )->assertForbidden();
    $this->post( shippingRoute( 'methods.store', [ 'zone' => $locked->id ] ), [ 'key' => 'flat-rate', 'label' => 'X' ] )->assertForbidden();
    $this->put( shippingRoute( 'methods.update', [ 'method' => $method->id ] ), [ 'key' => 'flat-rate', 'label' => 'X' ] )->assertForbidden();
    $this->getJson( shippingRoute( 'methods.config', [ 'key' => 'flat-rate', 'method' => $method->id ] ) )->assertForbidden();
    $this->post( shippingRoute( 'methods.move', [ 'method' => $method->id ] ), [ 'direction' => 1 ] )->assertForbidden();
    $this->getJson( shippingRoute( 'methods.deletion', [ 'method' => $method->id ] ) )->assertForbidden();
    $this->getJson( shippingRoute( 'zones.deletion', [ 'zone' => $locked->id ] ) )->assertForbidden();
    $this->getJson( shippingRoute( 'zones.deletion', [ 'zone' => $open->id ] ) )->assertOk();
} );

it( 'spends a zone deletion token only on the zone it was issued for', function (): void {
    $first  = ShippingZone::factory()->create( [ 'name' => 'First' ] );
    $second = ShippingZone::factory()->create( [ 'name' => 'Second' ] );
    $token  = $this->getJson( shippingRoute( 'zones.deletion', [ 'zone' => $first->id ] ) )->assertOk()->json( 'token' );

    $this->delete( shippingRoute( 'zones.destroy', [ 'zone' => $second->id ] ), [ 'token' => $token ] );

    expect( ShippingZone::query()->whereKey( [ $first->id, $second->id ] )->count() )->toBe( 2 );
} );

it( 'refuses the zone and method deletes themselves under a per-record policy denial (L-S6)', function (): void {
    $locked = ShippingZone::factory()->create( [ 'name' => 'Locked' ] );
    $method = ShippingMethod::factory()->create( [ 'zone_id' => $locked->id, 'key' => 'flat-rate' ] );

    Gate::define( 'ecommerce.shippingZone.update', static fn ( $user, $zone = null ): bool => ! ( $zone instanceof ShippingZone && $zone->is( $locked ) ) );
    Gate::define( 'ecommerce.shippingZone.delete', static fn ( $user, $zone = null ): bool => ! ( $zone instanceof ShippingZone && $zone->is( $locked ) ) );

    $this->delete( shippingRoute( 'zones.destroy', [ 'zone' => $locked->id ] ), [ 'token' => 'x' ] )->assertForbidden();
    $this->delete( shippingRoute( 'methods.destroy', [ 'method' => $method->id ] ), [ 'token' => 'x' ] )->assertForbidden();

    expect( ShippingZone::query()->whereKey( $locked->id )->exists() )->toBeTrue()
        ->and( ShippingMethod::query()->whereKey( $method->id )->exists() )->toBeTrue();
} );

it( 'keeps a method in its zone when an update sends another zone_id', function (): void {
    $home   = ShippingZone::factory()->create();
    $away   = ShippingZone::factory()->create();
    $method = ShippingMethod::factory()->create( [ 'zone_id' => $home->id, 'key' => 'flat-rate', 'label' => 'Flat' ] );

    $this->put( shippingRoute( 'methods.update', [ 'method' => $method->id ] ), [ 'key' => 'flat-rate', 'label' => 'Moved?', 'zone_id' => $away->id, 'amount' => '5.00' ] );

    expect( $method->refresh() )->label->toBe( 'Moved?' )->zone_id->toBe( $home->id );
} );

it( 'offers a method its own unregistered type in its edit choices', function (): void {
    $zone = ShippingZone::factory()->create();
    ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'key' => 'flat-rate', 'label' => 'Known' ] );
    ShippingMethod::factory()->create( [ 'zone_id' => $zone->id, 'key' => 'retired-courier', 'label' => 'Retired' ] );

    $methods = collect( shippingPage()['zones'][0]['methods'] )->keyBy( 'label' );

    expect( $methods['Known']['knownType'] )->toBeTrue()
        ->and( $methods['Known']['typeOptions'] )->toBeNull()
        ->and( $methods['Retired']['knownType'] )->toBeFalse()
        ->and( array_column( $methods['Retired']['typeOptions'], 'value' ) )->toContain( 'retired-courier', 'flat-rate' );
} );

it( 'refuses settings JSON longer than the cap for a type without a config form', function (): void {
    $zone = ShippingZone::factory()->create();
    app( ShippingMethodTypeRegistry::class )->register( 'courier-long', new class implements ShippingMethodType {
        public function key(): string
        {
            return 'courier-long';
        }

        public function label(): string
        {
            return 'Courier';
        }

        public function calculate( Cart $cart, Address $destination, array $config ): ?Money
        {
            return null;
        }
    } );

    $json = json_encode( [ 'note' => str_repeat( 'a', 20_000 ) ] );

    $this->post( shippingRoute( 'methods.store', [ 'zone' => $zone->id ] ), [ 'key' => 'courier-long', 'label' => 'Courier', 'config' => $json ] )
        ->assertSessionHasErrors( 'config' );

    expect( ShippingMethod::query()->count() )->toBe( 0 );
} );
