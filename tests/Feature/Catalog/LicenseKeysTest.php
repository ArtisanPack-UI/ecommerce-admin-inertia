<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Events\LicenseDeactivated;
use ArtisanPackUI\Ecommerce\Events\LicenseRevoked;
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\LicenseActivation;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\LicenseKeysPresenter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach( function (): void {
    grantAbilities( [ 'licenseKey.view', 'licenseKey.revoke' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A license key sold on an order.
 *
 * @param  string                $orderNumber  The order number.
 * @param  array<string, mixed>  $attributes   Key attributes.
 * @param  Customer|null         $customer     The customer.
 *
 * @return LicenseKey
 */
function soldLicenseKey( string $orderNumber, array $attributes = [], ?Customer $customer = null ): LicenseKey
{
    $order = Order::factory()->create( [ 'order_number' => $orderNumber, 'email' => strtolower( $orderNumber ) . '@example.test', 'customer_id' => $customer?->id ] );
    $item  = OrderItem::factory()->create( [ 'order_id' => $order->id, 'product_snapshot' => [ 'name' => 'Photo Editor', 'sku' => 'PE', 'type' => 'digital', 'options' => [] ] ] );

    return LicenseKey::factory()->create( [ 'order_item_id' => $item->id ] + $attributes );
}

/**
 * The license keys list's props.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<string, mixed>
 */
function licenseKeysPage( array $query = [] ): array
{
    return pageProps( test()->get( route( 'artisanpack.ecommerce.admin.license-keys.index', $query ) )->assertOk() );
}

/**
 * The listed keys.
 *
 * @param  array<string, mixed>  $query  Query parameters.
 *
 * @return array<int, string>
 */
function listedLicenseKeys( array $query = [] ): array
{
    return array_column( array_column( licenseKeysPage( $query )['table']['rows'], 'cells' ), 'key' );
}

/**
 * A key's activations drawer.
 *
 * @param  LicenseKey  $key  The key.
 *
 * @return array<string, mixed>
 */
function licenseKeyDrawer( LicenseKey $key ): array
{
    return test()->getJson( route( 'artisanpack.ecommerce.admin.license-keys.activations', [ 'key' => $key->id ] ) )->assertOk()->json();
}

/**
 * Lets a user without `licenseKey.view` into the admin: its License keys
 * entry needs that ability, so they hold another entry's.
 *
 * @return void
 */
function revokeOnlyAdminAccess(): void
{
    grantAbilities( [ 'order.viewAny' ] );
}

it( 'lists keys in full for users with licenseKey.view', function (): void {
    soldLicenseKey( 'A100', [ 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2', 'activations_count' => 2, 'activations_limit' => 5 ] );

    $this->get( route( 'artisanpack.ecommerce.admin.license-keys.index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/LicenseKeys/Index' )->where( 'table.caption', 'License keys' )->etc() );

    $page  = licenseKeysPage();
    $cells = $page['table']['rows'][0]['cells'];

    expect( $page['searchHint'] )->toBe( 'Search by order, customer, or a full license key.' )
        ->and( $cells )->toMatchArray( [ 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2', 'product' => 'Photo Editor', 'status' => [ 'status' => 'active', 'label' => 'Active', 'color' => 'success' ] ] )
        ->and( $cells['order']['number'] )->toBe( 'A100' )
        ->and( $cells['activations'] )->toMatchArray( [ 'used' => 2, 'limit' => 5, 'label' => '2 of 5', 'level' => 40, 'full' => false ] );
} );

it( 'masks keys and refuses key search for users who may only revoke', function (): void {
    Gate::define( 'ecommerce.licenseKey.view', static fn (): bool => false );
    revokeOnlyAdminAccess();
    soldLicenseKey( 'A100', [ 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' ] );

    $page = licenseKeysPage();

    expect( $page['searchHint'] )->toBe( 'Search by order or customer.' )
        ->and( $page['table']['rows'][0]['cells']['key'] )->toBe( '••••••••XYZ2' )
        ->and( $page['table']['rows'][0]['cells']['actions']['labels']['revoke'] )->toBe( 'Revoke ••••••••XYZ2' )
        ->and( listedLicenseKeys( [ 'q' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' ] ) )->toBe( [] )
        ->and( listedLicenseKeys( [ 'q' => 'A100' ] ) )->toBe( [ '••••••••XYZ2' ] );

    $csv = $this->get( route( 'artisanpack.ecommerce.admin.license-keys.export' ) )->assertOk()->getContent();

    expect( $csv )->toContain( '••••••••XYZ2' )
        ->not->toContain( 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' );
} );

it( 'is denied without licenseKey.view or licenseKey.revoke', function (): void {
    Gate::define( 'ecommerce.licenseKey.view', static fn (): bool => false );
    Gate::define( 'ecommerce.licenseKey.revoke', static fn (): bool => false );
    $key = soldLicenseKey( 'A100' );

    $this->get( route( 'artisanpack.ecommerce.admin.license-keys.index' ) )->assertForbidden();
    $this->get( route( 'artisanpack.ecommerce.admin.license-keys.export' ) )->assertForbidden();
    $this->getJson( route( 'artisanpack.ecommerce.admin.license-keys.activations', [ 'key' => $key->id ] ) )->assertForbidden();
} );

it( 'searches by key, order, and customer', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Ada', 'last_name' => 'Lovelace' ] );
    soldLicenseKey( 'A100', [ 'key' => 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAA' ], $customer );
    soldLicenseKey( 'B200', [ 'key' => 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] );

    expect( listedLicenseKeys( [ 'q' => 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] ) )->toBe( [ 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] )
        ->and( listedLicenseKeys( [ 'q' => '#A100' ] ) )->toBe( [ 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAA' ] )
        ->and( listedLicenseKeys( [ 'q' => 'lovelace' ] ) )->toBe( [ 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAA' ] )
        ->and( listedLicenseKeys( [ 'q' => 'b200@example' ] ) )->toBe( [ 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] );
} );

it( 'matches a key only in full, in any case and with surrounding spaces', function (): void {
    soldLicenseKey( 'A100', [ 'key' => 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' ] );
    soldLicenseKey( 'B200', [ 'key' => 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] );

    expect( listedLicenseKeys( [ 'q' => '  abcde-fghjk-lmnpq-rstuv-wxyz2 ' ] ) )->toBe( [ 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' ] )
        ->and( listedLicenseKeys( [ 'q' => 'ABCDE-FGHJK' ] ) )->toBe( [] )
        ->and( listedLicenseKeys( [ 'q' => 'q2' ] ) )->toBe( [] );
} );

it( 'filters by status, with a badge color for each', function (): void {
    soldLicenseKey( 'A100', [ 'key' => 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAA' ] );
    soldLicenseKey( 'B200', [ 'key' => 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB', 'is_revoked' => true, 'revoked_at' => now() ] );
    soldLicenseKey( 'C300', [ 'key' => 'CCCCC-CCCCC-CCCCC-CCCCC-CCCCC', 'expires_at' => now()->subDay() ] );

    expect( listedLicenseKeys( [ 'filters' => [ 'status' => 'revoked' ] ] ) )->toBe( [ 'BBBBB-BBBBB-BBBBB-BBBBB-BBBBB' ] )
        ->and( listedLicenseKeys( [ 'filters' => [ 'status' => 'expired' ] ] ) )->toBe( [ 'CCCCC-CCCCC-CCCCC-CCCCC-CCCCC' ] )
        ->and( listedLicenseKeys( [ 'filters' => [ 'status' => 'active' ] ] ) )->toBe( [ 'AAAAA-AAAAA-AAAAA-AAAAA-AAAAA' ] );

    $colors = collect( licenseKeysPage()['table']['rows'] )->mapWithKeys( fn ( array $row ): array => [ $row['cells']['status']['status'] => $row['cells']['status']['color'] ] )->all();

    expect( $colors )->toEqualCanonicalizing( [ 'active' => 'success', 'expired' => 'neutral', 'revoked' => 'error' ] );
} );

it( 'lists the machines a key is active on', function (): void {
    $key = soldLicenseKey( 'A100' );
    LicenseActivation::factory()->create( [ 'license_key_id' => $key->id, 'machine_fingerprint' => 'studio-mac', 'ip_address' => '10.0.0.8', 'last_seen_at' => now()->subHours( 2 ) ] );

    $drawer = licenseKeyDrawer( $key );

    expect( $drawer['canViewKeys'] )->toBeTrue()
        ->and( $drawer['machines'][0] )->toMatchArray( [ 'machine' => 'studio-mac', 'fingerprint' => 'studio-mac', 'ipAddress' => '10.0.0.8' ] )
        ->and( $drawer['machines'][0]['lastSeen']['relative'] )->toBe( '2 hours ago' )
        ->and( $drawer['machines'][0]['deactivate']['label'] )->toBe( 'Deactivate studio-mac' );
} );

it( 'hides fingerprints and IP addresses from a revoke-only user', function (): void {
    Gate::define( 'ecommerce.licenseKey.view', static fn (): bool => false );
    revokeOnlyAdminAccess();
    $key = soldLicenseKey( 'A100' );
    LicenseActivation::factory()->create( [ 'license_key_id' => $key->id, 'machine_fingerprint' => 'studio-mac-0042', 'ip_address' => '10.0.0.8', 'activated_at' => null ] );

    $machine = licenseKeyDrawer( $key )['machines'][0];

    expect( $machine )->toMatchArray( [ 'machine' => '…0042', 'fingerprint' => null, 'ipAddress' => null ] )
        ->and( json_encode( $machine ) )->not->toContain( 'studio-mac' );
} );

it( 'frees an activation slot after confirmation, once per token', function (): void {
    Event::fake( [ LicenseDeactivated::class ] );
    $key    = soldLicenseKey( 'A100', [ 'activations_count' => 2, 'activations_limit' => 2 ] );
    $studio = LicenseActivation::factory()->create( [ 'license_key_id' => $key->id, 'machine_fingerprint' => 'studio-mac' ] );
    $laptop = LicenseActivation::factory()->create( [ 'license_key_id' => $key->id, 'machine_fingerprint' => 'laptop' ] );

    $machines   = collect( licenseKeyDrawer( $key )['machines'] )->keyBy( 'machine' );
    $deactivate = $machines['studio-mac']['deactivate'];

    $this->delete( $deactivate['url'], [ 'token' => $deactivate['token'] ] );

    expect( $key->refresh()->activations_count )->toBe( 1 )
        ->and( LicenseActivation::query()->whereKey( $studio->id )->exists() )->toBeFalse()
        ->and( queuedToasts() )->toContain( 'Activation slot freed.' )
        ->and( licenseKeyDrawer( $key )['usage']['summary'] )->toBe( '1 of 2 activations used.' );

    Event::assertDispatched( LicenseDeactivated::class, static fn ( LicenseDeactivated $event ): bool => 'studio-mac' === $event->fingerprint );

    // The same token can't free a second slot.
    $this->delete( $machines['laptop']['deactivate']['url'], [ 'token' => $deactivate['token'] ] );

    expect( $key->refresh()->activations_count )->toBe( 1 )
        ->and( LicenseActivation::query()->whereKey( $laptop->id )->exists() )->toBeTrue();
} );

it( 'refuses an activation of another key', function (): void {
    $key   = soldLicenseKey( 'A100' );
    $other = LicenseActivation::factory()->create( [ 'license_key_id' => soldLicenseKey( 'B200' )->id ] );

    $this->delete( route( 'artisanpack.ecommerce.admin.license-keys.activations.destroy', [ 'key' => $key->id, 'activation' => $other->id ] ), [ 'token' => 'x' ] )
        ->assertNotFound();

    expect( LicenseActivation::query()->whereKey( $other->id )->exists() )->toBeTrue();
} );

it( 'refuses deactivation without licenseKey.revoke', function (): void {
    Gate::define( 'ecommerce.licenseKey.revoke', static fn (): bool => false );
    $key        = soldLicenseKey( 'A100' );
    $activation = LicenseActivation::factory()->create( [ 'license_key_id' => $key->id ] );

    expect( licenseKeyDrawer( $key )['machines'][0]['deactivate'] )->toBeNull();

    $this->delete( route( 'artisanpack.ecommerce.admin.license-keys.activations.destroy', [ 'key' => $key->id, 'activation' => $activation->id ] ), [ 'token' => 'x' ] )
        ->assertForbidden();
} );

it( 'says when the machine was already deactivated', function (): void {
    $key        = soldLicenseKey( 'A100', [ 'activations_count' => 1 ] );
    $activation = LicenseActivation::factory()->create( [ 'license_key_id' => $key->id ] );
    $deactivate = licenseKeyDrawer( $key )['machines'][0]['deactivate'];

    $activation->delete();

    $this->delete( $deactivate['url'], [ 'token' => $deactivate['token'] ] );

    expect( queuedToasts() )->toContain( 'That machine was already deactivated.' );
} );

it( 'deactivates on a revoked key too', function (): void {
    $key = soldLicenseKey( 'A100', [ 'is_revoked' => true, 'revoked_at' => now(), 'activations_count' => 1 ] );
    LicenseActivation::factory()->create( [ 'license_key_id' => $key->id ] );

    $deactivate = licenseKeyDrawer( $key )['machines'][0]['deactivate'];

    $this->delete( $deactivate['url'], [ 'token' => $deactivate['token'] ] );

    expect( $key->refresh()->activations_count )->toBe( 0 );
} );

it( 'revokes a key with a reason, once per token', function (): void {
    Event::fake( [ LicenseRevoked::class ] );
    $key    = soldLicenseKey( 'A100', [ 'key' => 'KNIT-7Q4M-2HXP-9F3A' ] );
    $revoke = licenseKeysPage()['table']['rows'][0]['cells']['actions']['revoke'];

    expect( $revoke['title'] )->toBe( 'Revoke KNIT-7Q4M-2HXP-9F3A?' );

    $this->post( $revoke['url'], [ 'reason' => str_repeat( 'x', 501 ), 'token' => $revoke['token'] ] )->assertSessionHasErrors( 'reason' );
    $this->post( $revoke['url'], [ 'reason' => 'Chargeback', 'token' => $revoke['token'] ] )->assertSessionHasNoErrors();

    expect( $key->refresh() )
        ->is_revoked->toBeTrue()
        ->and( $key->meta['revoked_reason'] )->toBe( 'Chargeback' )
        ->and( queuedToasts() )->toContain( 'License key KNIT-7Q4M-2HXP-9F3A revoked.' );

    Event::assertDispatchedTimes( LicenseRevoked::class, 1 );

    $other = soldLicenseKey( 'B200' );
    $this->post( route( 'artisanpack.ecommerce.admin.license-keys.revoke', [ 'key' => $other->id ] ), [ 'reason' => 'Again', 'token' => $revoke['token'] ] );

    expect( $other->refresh()->is_revoked )->toBeFalse();
} );

it( 'revokes a key without a reason', function (): void {
    $key    = soldLicenseKey( 'A100' );
    $revoke = licenseKeyDrawer( $key )['revoke'];

    $this->post( $revoke['url'], [ 'token' => $revoke['token'] ] )->assertSessionHasNoErrors();

    expect( $key->refresh() )
        ->is_revoked->toBeTrue()
        ->and( $key->meta['revoked_reason'] ?? null )->toBeNull();
} );

it( 'refuses to revoke without licenseKey.revoke', function (): void {
    Gate::define( 'ecommerce.licenseKey.revoke', static fn (): bool => false );
    $key = soldLicenseKey( 'A100' );

    expect( licenseKeysPage()['table']['rows'][0]['cells']['actions']['revoke'] )->toBeNull();

    $this->post( route( 'artisanpack.ecommerce.admin.license-keys.revoke', [ 'key' => $key->id ] ), [ 'token' => 'x' ] )->assertForbidden();
} );

it( 'offers no revoke on revoked keys and shows the reason in the drawer', function (): void {
    $key = soldLicenseKey( 'A100', [ 'is_revoked' => true, 'revoked_at' => now(), 'meta' => [ 'revoked_reason' => 'Chargeback' ] ] );

    $drawer = licenseKeyDrawer( $key );

    expect( licenseKeysPage()['table']['rows'][0]['cells']['actions']['revoke'] )->toBeNull()
        ->and( $drawer )->toMatchArray( [ 'revoked' => true, 'revokedReason' => 'Revoked: Chargeback', 'revoke' => null ] );
} );

it( 'names the key\'s product, customer and order in the drawer', function (): void {
    $customer = Customer::factory()->create( [ 'first_name' => 'Maya', 'last_name' => 'Chen' ] );
    $key      = soldLicenseKey( 'A100', [ 'key' => 'KNIT-7Q4M-2HXP-9F3A', 'activations_count' => 2, 'activations_limit' => 3 ], $customer );

    $drawer = licenseKeyDrawer( $key );

    expect( $drawer )->toMatchArray( [ 'key' => 'KNIT-7Q4M-2HXP-9F3A', 'details' => 'Photo Editor · Maya Chen · #A100', 'machines' => [] ] )
        ->and( $drawer['usage'] )->toMatchArray( [ 'summary' => '2 of 3 activations used.', 'level' => 70 ] )
        ->and( $drawer['revoke']['title'] )->toBe( 'Revoke KNIT-7Q4M-2HXP-9F3A?' );
} );

it( 'shows a key whose limit is zero as allowing no activations, not as having no limit', function (): void {
    $key = soldLicenseKey( 'Z000', [ 'activations_count' => 0, 'activations_limit' => 0 ] );

    expect( licenseKeysPage()['table']['rows'][0]['cells']['activations'] )->toMatchArray( [ 'label' => '0 of 0', 'level' => null, 'full' => true ] )
        ->and( licenseKeyDrawer( $key )['usage']['summary'] )->toBe( 'This key allows no activations.' );

    $unlimited = soldLicenseKey( 'U000', [ 'activations_count' => 1, 'activations_limit' => null ] );

    expect( licenseKeyDrawer( $unlimited )['usage'] )->toMatchArray( [ 'label' => '1, no limit', 'summary' => '1 activation, no limit.' ] );
} );

it( 'masks a key to eight dots and its last four characters', function (): void {
    expect( LicenseKeysPresenter::mask( 'KNIT-7Q4M-2HXP-9F3A' ) )->toBe( '••••••••9F3A' )
        ->and( LicenseKeysPresenter::mask( 'ABCDE-FGHJK-LMNPQ-RSTUV-WXYZ2' ) )->toBe( '••••••••XYZ2' )
        ->and( LicenseKeysPresenter::mask( 'ABC' ) )->toBe( '••••••••ABC' );
} );

it( 'rounds the activation level to a step of ten', function (): void {
    $key = static fn ( int $used, ?int $limit ): LicenseKey => new LicenseKey( [ 'activations_count' => $used, 'activations_limit' => $limit ] );

    expect( LicenseKeysPresenter::activationLevel( $key( 2, 3 ) ) )->toBe( 70 )
        ->and( LicenseKeysPresenter::activationLevel( $key( 0, 5 ) ) )->toBe( 0 )
        ->and( LicenseKeysPresenter::activationLevel( $key( 7, 5 ) ) )->toBe( 100 )
        ->and( LicenseKeysPresenter::activationLevel( $key( 1, null ) ) )->toBeNull()
        ->and( LicenseKeysPresenter::activationLevel( $key( 0, 0 ) ) )->toBeNull()
        ->and( LicenseKeysPresenter::activationsFull( $key( 0, 0 ) ) )->toBeTrue()
        ->and( LicenseKeysPresenter::activationsFull( $key( 3, 3 ) ) )->toBeTrue()
        ->and( LicenseKeysPresenter::activationsFull( $key( 2, 3 ) ) )->toBeFalse()
        ->and( LicenseKeysPresenter::activationsFull( $key( 9, null ) ) )->toBeFalse();
} );

it( 'applies the camelCase table filters first, then the kebab-case ones', function (): void {
    soldLicenseKey( 'A100' );
    $calls = [];

    addFilter( 'ap.ecommerceAdminInertia.table.licenseKeys.columns', static function ( array $columns ) use ( &$calls ): array {
        $calls[] = 'camel';

        return [ ...$columns, [ 'key' => 'camelColumn', 'label' => 'Camel column', 'value' => static fn (): string => 'from camel' ] ];
    } );
    addFilter( 'ap.ecommerceAdminInertia.table.license-keys.columns', static function ( array $columns ) use ( &$calls ): array {
        $calls[] = 'kebab';

        return [ ...$columns, [ 'key' => 'kebabColumn', 'label' => 'Kebab column', 'value' => static fn (): string => 'from kebab' ] ];
    } );

    try {
        expect( array_column( licenseKeysPage()['table']['columns'], 'label' ) )->toContain( 'Camel column', 'Kebab column' )
            ->and( array_slice( array_unique( $calls ), 0, 2 ) )->toBe( [ 'camel', 'kebab' ] );
    } finally {
        removeAllFilters( 'ap.ecommerceAdminInertia.table.licenseKeys.columns' );
        removeAllFilters( 'ap.ecommerceAdminInertia.table.license-keys.columns' );
    }
} );

it( 'passes each key to the policy when showing it and its activations', function (): void {
    $open   = soldLicenseKey( 'A100', [ 'key' => 'OPENX-FGHJK-LMNPQ-RSTUV-WXYZ2' ] );
    $hidden = soldLicenseKey( 'A200', [ 'key' => 'HIDEX-FGHJK-LMNPQ-RSTUV-QQQQ7' ] );

    // A host policy that shows one key in full, and none of the other.
    Gate::define( 'ecommerce.licenseKey.view', static fn ( $user, $key = null ): bool => null === $key || $key->is( $open ) );
    Gate::define( 'ecommerce.licenseKey.revoke', static fn ( $user, $key = null ): bool => null === $key || $key->is( $open ) );

    expect( listedLicenseKeys() )->toEqualCanonicalizing( [ 'OPENX-FGHJK-LMNPQ-RSTUV-WXYZ2', '••••••••QQQ7' ] );

    licenseKeyDrawer( $open );

    $this->getJson( route( 'artisanpack.ecommerce.admin.license-keys.activations', [ 'key' => $hidden->id ] ) )->assertForbidden();
} );
