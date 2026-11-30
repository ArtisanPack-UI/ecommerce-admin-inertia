<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;
use ArtisanPackUI\EcommerceAdminInertia\Support\RowKeys;
use Illuminate\Validation\ValidationException;

beforeEach( function (): void {
    grantAbilities( [ 'product.viewAny', 'promotion.viewAny' ] );
    $this->actingAs( makeUser() );

    app( ConfigFormRegistry::class )->register( 'promotion-action', 'every-type', [
        [ 'name' => 'title', 'type' => 'text', 'label' => 'Title' ],
        [ 'name' => 'count', 'type' => 'number', 'label' => 'Count' ],
        [ 'name' => 'amount', 'type' => 'money', 'label' => 'Amount' ],
        [ 'name' => 'percent', 'type' => 'percent', 'label' => 'Percent' ],
        [ 'name' => 'enabled', 'type' => 'boolean', 'label' => 'Enabled' ],
        [ 'name' => 'mode', 'type' => 'select', 'label' => 'Mode', 'options' => [ 'fast' => 'Fast', 'slow' => 'Slow' ] ],
        [ 'name' => 'channels', 'type' => 'multiselect', 'label' => 'Channels', 'options' => [ 'web' => 'Web', 'pos' => 'Point of sale' ] ],
        [ 'name' => 'products', 'type' => 'product', 'label' => 'Products' ],
        [ 'name' => 'categories', 'type' => 'category', 'label' => 'Categories' ],
        [ 'name' => 'labels', 'type' => 'tag', 'label' => 'Labels' ],
        [ 'name' => 'starts', 'type' => 'date', 'label' => 'Starts' ],
        [ 'name' => 'window', 'type' => 'daterange', 'label' => 'Window' ],
        [ 'name' => 'days', 'type' => 'weekday', 'label' => 'Days' ],
        [ 'name' => 'message', 'type' => 'template', 'label' => 'Message' ],
        [ 'name' => 'tiers', 'type' => 'repeater', 'label' => 'Tiers', 'fields' => [
            [ 'name' => 'min_subtotal', 'type' => 'money', 'label' => 'From subtotal', 'rules' => [ 'required' ] ],
        ] ],
    ] );
} );

/**
 * The errors validating a config raises, keyed by path.
 *
 * @param  array<string, mixed>  $config
 *
 * @return array<string, array<int, string>>
 */
function configErrors( array $config, string $entry = 'every-type', string $registry = 'promotion-action' ): array
{
    try {
        ConfigForms::validate( [ 'config' => $config ], $registry, $entry );
    } catch ( ValidationException $exception ) {
        return $exception->errors();
    }

    return [];
}

it( 'presents each field with its type, id, width and picker', function (): void {
    $product = Product::factory()->create( [ 'name' => 'Blue Mug' ] );
    $form    = ConfigForms::present( 'promotion-action', 'every-type', [ 'products' => [ $product->id ] ] );
    $fields  = collect( $form['fields'] )->keyBy( 'name' );

    expect( $form )->toMatchArray( [ 'mode' => 'form', 'registry' => 'promotion-action', 'entry' => 'every-type', 'model' => 'config', 'maxRows' => ConfigFormRegistry::MAX_ROWS ] )
        ->and( $fields->keys()->all() )->toBe( [ 'title', 'count', 'amount', 'percent', 'enabled', 'mode', 'channels', 'products', 'categories', 'labels', 'starts', 'window', 'days', 'message', 'tiers' ] )
        ->and( $fields['title'] )->toMatchArray( [ 'type' => 'text', 'id' => 'config-config-title', 'path' => 'config.title', 'wide' => false, 'picker' => null ] )
        ->and( $fields['enabled']['wide'] )->toBeTrue()
        ->and( $fields['mode']['options'] )->toBe( [ [ 'value' => 'fast', 'label' => 'Fast' ], [ 'value' => 'slow', 'label' => 'Slow' ] ] )
        ->and( $fields['products']['picker'] )->toMatchArray( [ 'type' => 'product', 'available' => true ] )
        ->and( $fields['products']['picker']['options'][0] )->toMatchArray( [ 'value' => $product->id, 'label' => 'Blue Mug' ] )
        ->and( $fields['categories']['picker']['type'] )->toBe( 'category' )
        ->and( $fields['tiers']['fields'][0] )->toMatchArray( [ 'name' => 'min_subtotal', 'path' => 'config.tiers.*.min_subtotal', 'required' => true ] )
        ->and( $fields['tiers']['emptyRow'] )->toHaveKeys( [ RowKeys::KEY, 'min_subtotal' ] )
        ->and( $form['values']['products'] )->toBe( [ $product->id ] )
        ->and( $form['values']['tiers'] )->toBe( [] );
} );

it( 'tags stored repeater rows with row keys', function (): void {
    $form = ConfigForms::present( 'promotion-action', 'every-type', [ 'tiers' => [ [ 'min_subtotal' => 1000 ] ] ] );

    expect( $form['values']['tiers'][0] )->toHaveKey( RowKeys::KEY )
        ->and( $form['values']['tiers'][0]['min_subtotal'] )->toBe( 1000 );
} );

it( 'starts the week on the locale\'s first day', function ( string $locale, string $first ): void {
    app()->setLocale( $locale );

    expect( ConfigForms::weekdays()[0]['id'] )->toBe( 'Sunday' === $first ? 7 : 1 )
        ->and( ConfigForms::weekdays() )->toHaveCount( 7 );
} )->with( [
    'en_US' => [ 'en_US', 'Sunday' ],
    'de'    => [ 'de', 'Monday' ],
] );

it( 'validates each field type with the schema rules', function ( string $field, mixed $value, ?string $errorKey = null ): void {
    expect( configErrors( [ $field => $value ] ) )->toHaveKey( 'config.' . ( $errorKey ?? $field ) );
} )->with( [
    'text too long'     => [ 'title', str_repeat( 'x', 1001 ) ],
    'number'            => [ 'count', 'many' ],
    'money not integer' => [ 'amount', '10.5' ],
    'money negative'    => [ 'amount', -1 ],
    'percent over 100'  => [ 'percent', 150 ],
    'boolean'           => [ 'enabled', 'maybe' ],
    'select'            => [ 'mode', 'warp' ],
    'multiselect'       => [ 'channels', [ 'web', 'carrier-pigeon' ], 'channels.1' ],
    'product unknown'   => [ 'products', [ 999 ], 'products.0' ],
    'category not ids'  => [ 'categories', 'shoes' ],
    'tag not a list'    => [ 'labels', 'vip' ],
    'date'              => [ 'starts', '2026-13-01' ],
    'weekday'           => [ 'days', [ 8 ], 'days.0' ],
] );

it( 'checks that a date range ends after it starts, and validates repeater cells', function (): void {
    expect( configErrors( [ 'window' => [ 'start' => '2026-10-10', 'end' => '2026-10-01' ] ] ) )->toHaveKey( 'config.window.end' )
        ->and( configErrors( [ 'tiers' => [ [ 'min_subtotal' => null ] ] ] ) )->toHaveKey( 'config.tiers.0.min_subtotal' );
} );

it( 'returns a valid config cast to its types', function (): void {
    $product = Product::factory()->create();

    // The client posts the form's values: the defaults it was given, edited.
    $defaults = ConfigForms::present( 'promotion-action', 'every-type', [] )['values'];

    expect( ConfigForms::validate( [ 'config' => [
        ...$defaults,
        'title'    => 'Spring',
        'amount'   => 1050,
        'percent'  => '12.5',
        'mode'     => 'fast',
        'products' => [ (string) $product->id ],
        'days'     => [ '6', '7' ],
        'window'   => [ 'start' => '2026-10-01', 'end' => '2026-10-31' ],
        'tiers'    => [ [ RowKeys::KEY => 'rabc', 'min_subtotal' => 5000 ] ],
    ] ], 'promotion-action', 'every-type' ) )->toBe( [
        'title'      => 'Spring',
        'amount'     => 1050,
        'percent'    => 12.5,
        'enabled'    => false,
        'mode'       => 'fast',
        'channels'   => [],
        'products'   => [ (int) $product->id ],
        'categories' => [],
        'labels'     => [],
        'window'     => [ 'start' => '2026-10-01', 'end' => '2026-10-31' ],
        'days'       => [ 6, 7 ],
        'tiers'      => [ [ 'min_subtotal' => 5000 ] ],
    ] );
} );

it( 'requires a percent or an amount in each tiered-discount tier', function (): void {
    expect( configErrors( [ 'tiers' => [ [ 'min_subtotal' => 5000 ] ] ], 'tiered-discount' ) )->toHaveKeys( [ 'config.tiers.0.percent', 'config.tiers.0.amount' ] )
        ->and( ConfigForms::validate( [ 'config' => [ 'tiers' => [ [ 'min_subtotal' => 5000, 'percent' => 10 ] ] ] ], 'promotion-action', 'tiered-discount' ) )->toBe( [ 'tiers' => [ [ 'min_subtotal' => 5000, 'percent' => 10 ] ] ] );
} );

it( 'validates settings bound under another key', function (): void {
    expect( fn () => ConfigForms::validate( [ 'conditions' => [ 2 => [ 'config' => [ 'tiers' => [ [ 'min_subtotal' => 5000 ] ] ] ] ] ], 'promotion-action', 'tiered-discount', 'conditions.2.config' ) )
        ->toThrow( ValidationException::class );
} );

it( 'requires the amount of a minimum-subtotal condition', function (): void {
    $form = ConfigForms::present( 'promotion-condition', 'min-subtotal', [] );

    expect( collect( $form['fields'] )->firstWhere( 'name', 'amount' ) )->toMatchArray( [ 'type' => 'money', 'label' => 'Minimum subtotal' ] )
        ->and( configErrors( [], 'min-subtotal', 'promotion-condition' ) )->toHaveKey( 'config.amount' )
        ->and( ConfigForms::validate( [ 'config' => [ 'amount' => 5000 ] ], 'promotion-condition', 'min-subtotal' ) )->toBe( [ 'amount' => 5000 ] );
} );

it( 'says when an entry has no settings', function (): void {
    expect( ConfigForms::present( 'promotion-action', 'free-shipping', [] ) )->toMatchArray( [ 'mode' => 'empty', 'fields' => [] ] )
        ->and( ConfigForms::validate( [ 'config' => [] ], 'promotion-action', 'free-shipping' ) )->toBe( [] );
} );

it( 'edits an entry with no schema as a JSON object', function (): void {
    expect( ConfigForms::present( 'shipping-method', 'third-party-courier', [ 'account' => 'ACME', 'zones' => [ 1, 2 ] ] ) )
        ->toMatchArray( [ 'mode' => 'json', 'values' => "{\n    \"account\": \"ACME\",\n    \"zones\": [\n        1,\n        2\n    ]\n}" ] )
        ->and( ConfigForms::present( 'shipping-method', 'third-party-courier', [] )['values'] )->toBe( '{}' )
        ->and( ConfigForms::validate( [ 'config' => '{"account": "ACME", "express": true}' ], 'shipping-method', 'third-party-courier' ) )->toBe( [ 'account' => 'ACME', 'express' => true ] );
} );

it( 'refuses JSON that is not an object', function ( string $json ): void {
    expect( fn () => ConfigForms::validate( [ 'config' => $json ], 'shipping-method', 'third-party-courier' ) )->toThrow( ValidationException::class );
} )->with( [
    'invalid JSON' => [ '{ not json' ],
    'array'        => [ '[1, 2, 3]' ],
    'scalar'       => [ '42' ],
    'empty'        => [ '' ],
] );
