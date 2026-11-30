<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Kanban\OrderConditionEvaluator;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleSummary;
use Illuminate\Validation\ValidationException;

/**
 * A conditions-only list, as kanban routing rules use the builder.
 *
 * @return array<string, array<string, string>>
 */
function routingRuleLists(): array
{
    return [
        'conditions' => [
            'registry' => 'promotion-condition',
            'label'    => 'Routing rules',
            'add'      => 'Add a rule',
            'empty'    => 'No rules: this board catches every order.',
        ],
    ];
}

/**
 * The validation errors a set of rows raises.
 *
 * @param  mixed  $rows  The posted rules.
 *
 * @return array<string, array<int, string>>
 */
function routingRuleErrors( mixed $rows ): array
{
    try {
        RuleBuilder::validate( $rows, routingRuleLists() );
    } catch ( ValidationException $exception ) {
        return $exception->errors();
    }

    return [];
}

it( 'works on its own with conditions only, as kanban routing rules use it', function (): void {
    $props = RuleBuilder::present( routingRuleLists(), [] );

    expect( $props['summary'] )->toBe( 'Every order matches.' )
        ->and( array_column( $props['lists'], 'key' ) )->toBe( [ 'conditions' ] )
        ->and( $props['lists'][0] )->toMatchArray( [ 'label' => 'Routing rules', 'empty' => 'No rules: this board catches every order.', 'description' => null, 'rows' => [] ] );

    $saved = RuleBuilder::validate( [ 'conditions' => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] ] ], routingRuleLists() );

    expect( $saved )->toBe( [ 'conditions' => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] ] ] )
        ->and( app( OrderConditionEvaluator::class )->validate( $saved['conditions'] ) )->toBeNull()
        ->and( RuleBuilder::preview( routingRuleLists(), $saved )['summary'] )->toBe( 'Orders match when the subtotal is at least $100.00.' );
} );

it( 'loads stored conditions', function (): void {
    expect( RuleBuilder::present( routingRuleLists(), [ 'conditions' => [ [ 'type' => 'customer-first-order', 'config' => [] ] ] ] )['summary'] )
        ->toBe( 'Orders match when it is the customer\'s first order.' );
} );

it( 'validates each row', function (): void {
    expect( routingRuleErrors( [ 'conditions' => [ [ 'type' => 'day-of-week', 'config' => [] ] ] ] ) )->toHaveKey( 'rules.conditions.0.config.days' );
} );

it( 'ignores unknown lists', function (): void {
    expect( RuleBuilder::validate( [ 'conditions' => [], 'actions' => [ [ 'type' => 'free-shipping' ] ] ], routingRuleLists() ) )->toBe( [ 'conditions' => [] ] );
} );

it( 'refuses a missing list or anything that is not a list', function ( mixed $rows, string $key ): void {
    expect( routingRuleErrors( $rows ) )->toHaveKey( $key );
} )->with( [
    'not an array'    => [ 'nope', 'rules' ],
    'list missing'    => [ [ 'actions' => [] ], 'rules.conditions' ],
    'list not a list' => [ [ 'conditions' => 'nope' ], 'rules.conditions' ],
    'keyed rows'      => [ [ 'conditions' => [ 'a' => [ 'type' => 'customer-first-order' ] ] ], 'rules.conditions' ],
] );

it( 'cuts the preview at the most rows a list accepts', function (): void {
    $rows = array_fill( 0, RuleBuilder::MAX_RULES + 5, [ 'type' => 'customer-first-order' ] );

    expect( RuleBuilder::preview( routingRuleLists(), [ 'conditions' => $rows ] )['descriptions']['conditions'] )->toHaveCount( RuleBuilder::MAX_RULES );
} );

it( 'joins phrases with commas and a final conjunction', function (): void {
    expect( RuleSummary::join( [], 'and' ) )->toBe( '' )
        ->and( RuleSummary::join( [ 'a' ], 'and' ) )->toBe( 'a' )
        ->and( RuleSummary::join( [ 'a', 'b' ], 'or' ) )->toBe( 'a or b' )
        ->and( RuleSummary::join( [ 'a', 'b', 'c' ], 'and' ) )->toBe( 'a, b and c' );
} );

it( 'describes the core conditions and actions', function ( string $registry, string $type, array $config, string $expected ): void {
    expect( RuleSummary::describe( $registry, $type, $config ) )->toBe( $expected );
} )->with( [
    'min subtotal'          => [ 'promotion-condition', 'min-subtotal', [ 'amount' => 5000 ], 'the subtotal is at least $50.00' ],
    'first order'           => [ 'promotion-condition', 'customer-first-order', [], 'it is the customer\'s first order' ],
    'groups'                => [ 'promotion-condition', 'customer-in-group', [ 'groups' => [ 'vip', 'wholesale' ] ], 'the customer is in vip or wholesale' ],
    'days'                  => [ 'promotion-condition', 'day-of-week', [ 'days' => [ 6, 7 ] ], 'it is Saturday or Sunday' ],
    'product types'         => [ 'promotion-condition', 'cart-contains-product-type', [ 'types' => [ 'digital' ], 'match' => 'only' ], 'the cart contains only items of type digital product' ],
    'any product'           => [ 'promotion-condition', 'cart-contains-product', [], 'the cart contains any product' ],
    'percent off cart'      => [ 'promotion-action', 'percent-off-cart', [ 'percent' => 12.5 ], '12.5% off the cart' ],
    'fixed off cart'        => [ 'promotion-action', 'fixed-off-cart', [ 'amount' => 1000 ], '$10.00 off the cart' ],
    'free shipping'         => [ 'promotion-action', 'free-shipping', [], 'free shipping' ],
    'buy x get y, discount' => [ 'promotion-action', 'buy-x-get-y', [ 'buy_quantity' => 3, 'get_quantity' => 1, 'percent' => 50 ], 'buy 3 of any product, get 1 50% off' ],
    'tiers'                 => [ 'promotion-action', 'tiered-discount', [ 'tiers' => [ [], [] ] ], 'a tiered discount with 2 tiers' ],
    'missing values'        => [ 'promotion-action', 'percent-off-cart', [], 'a percentage off the cart' ],
] );

it( 'falls back to the registry label for keys it does not know', function (): void {
    expect( RuleSummary::describe( 'promotion-action', 'not-registered', [] ) )->toBe( '"not-registered"' )
        ->and( RuleSummary::describe( 'shipping-method', 'flat-rate', [] ) )->toStartWith( '"' );
} );
