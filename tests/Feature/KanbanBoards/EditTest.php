<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Kanban\OrderConditionEvaluator;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\RuleBuilder;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    grantAbilities( [ 'kanbanBoard.viewAny', 'kanbanBoard.view', 'kanbanBoard.update', 'product.viewAny' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A board form: its stored values, the posted routing rules and overrides.
 *
 * @param  KanbanBoard                       $board      The board.
 * @param  array<int, array<string, mixed>>  $rules      The routing rule rows.
 * @param  array<string, mixed>              $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function boardForm( KanbanBoard $board, array $rules = [], array $overrides = [] ): array
{
    return $overrides + [
        'name'        => (string) $board->name,
        'description' => (string) ( $board->description ?? '' ),
        'is_active'   => (bool) $board->is_active,
        'is_default'  => (bool) $board->is_default,
        'rules'       => [ 'conditions' => $rules ],
    ];
}

it( 'renders the board details, routing rules, columns and automations', function (): void {
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production', 'key' => 'production' ] );

    $this->get( kanbanRoute( 'edit', [ 'board' => $board->id ] ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/KanbanBoards/Edit' )->etc() );

    $props = kanbanBoardPage( $board );

    expect( $props['board'] )->toMatchArray( [ 'name' => 'Production', 'key' => 'production', 'title' => 'Edit Production', 'hasRoutingRules' => false ] )
        ->and( $props['values'] )->toBe( [ 'name' => 'Production', 'description' => (string) ( $board->description ?? '' ), 'is_active' => true, 'is_default' => false ] )
        ->and( $props['readOnly'] )->toBeFalse()
        ->and( $props['ruleBuilder']['lists'][0] )->toMatchArray( [ 'label' => 'Routing rules', 'empty' => 'No rules: this board catches every order. Every rule you add must match.', 'rows' => [] ] )
        ->and( $props['complexRules'] )->toBeNull()
        ->and( $props )->toHaveKeys( [ 'columns', 'automations' ] )
        ->and( $props['urls'] )->toMatchArray( [
            'index'   => kanbanRoute( 'index' ),
            'update'  => kanbanRoute( 'update', [ 'board' => $board->id ] ),
            'summary' => kanbanRoute( 'rules.summary' ),
            'open'    => null,
        ] );
} );

it( 'is denied without kanbanBoard.view', function (): void {
    Gate::define( 'ecommerce.kanbanBoard.view', static fn (): bool => false );

    $this->get( kanbanRoute( 'edit', [ 'board' => KanbanBoard::factory()->create()->id ] ) )->assertForbidden();
} );

it( 'answers a missing board with 404, or 403 without kanbanBoard.viewAny', function (): void {
    $this->get( kanbanRoute( 'edit', [ 'board' => 999 ] ) )->assertNotFound();

    Gate::define( 'ecommerce.kanbanBoard.viewAny', static fn (): bool => false );

    $this->get( kanbanRoute( 'edit', [ 'board' => 999 ] ) )->assertForbidden();
} );

it( 'is read-only without kanbanBoard.update', function (): void {
    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );
    $board = KanbanBoard::factory()->create();

    $props = kanbanBoardPage( $board );

    expect( $props['readOnly'] )->toBeTrue()
        ->and( $props['urls'] )->toMatchArray( [ 'update' => null, 'summary' => null ] )
        ->and( $props['columns']['urls']['store'] )->toBeNull()
        ->and( $props['automations']['urls']['store'] )->toBeNull();

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board ) )->assertForbidden();
} );

it( 'saves the details and routing rules', function (): void {
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm(
        $board,
        [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] ],
        [ 'name' => 'Print production', 'description' => 'Orders with printed items' ],
    ) )->assertSessionHasNoErrors()->assertRedirect();

    expect( $board->fresh() )
        ->name->toBe( 'Print production' )
        ->description->toBe( 'Orders with printed items' )
        ->routing_rules->toBe( [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] ] )
        ->and( queuedToasts() )->toContain( 'Board \"Print production\" saved.' )
        ->and( kanbanBoardPage( $board->fresh() )['ruleBuilder']['summary'] )->toBe( 'Orders match when the subtotal is at least $100.00.' );
} );

it( 'previews the routing rule summary', function (): void {
    $this->postJson( kanbanRoute( 'rules.summary' ), [ 'rules' => [ 'conditions' => [ [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] ] ] ] )
        ->assertOk()
        ->assertJsonPath( 'summary', 'Orders match when the subtotal is at least $100.00.' );

    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );

    $this->postJson( kanbanRoute( 'rules.summary' ), [ 'rules' => [ 'conditions' => [] ] ] )->assertForbidden();
} );

it( 'loads stored rules, including an "all" group', function (): void {
    $board = KanbanBoard::factory()->routing( [ 'all' => [ [ 'type' => 'customer-first-order', 'config' => [] ] ] ] )->create();

    $props = kanbanBoardPage( $board );

    expect( $props['complexRules'] )->toBeNull()
        ->and( $props['ruleBuilder']['summary'] )->toBe( 'Orders match when it is the customer\'s first order.' )
        ->and( array_column( $props['ruleBuilder']['lists'][0]['rows'], 'type' ) )->toBe( [ 'customer-first-order' ] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [ [ 'type' => 'customer-first-order', 'config' => [] ] ] ) )
        ->assertSessionHasNoErrors();

    expect( $board->fresh()->routing_rules )->toBe( [ [ 'type' => 'customer-first-order', 'config' => [] ] ] );
} );

it( 'keeps more flat rules than the builder holds instead of cutting them', function (): void {
    $tree  = array_fill( 0, RuleBuilder::MAX_RULES + 1, [ 'type' => 'customer-first-order', 'config' => [] ] );
    $board = KanbanBoard::factory()->routing( $tree )->create();
    $props = kanbanBoardPage( $board );

    expect( $props['complexRules'] )->toContain( 'customer-first-order' )
        ->and( $props['ruleBuilder']['lists'][0]['rows'] )->toBe( [] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'name' => 'Renamed' ] ) )
        ->assertSessionHasNoErrors();

    expect( $board->fresh() )->name->toBe( 'Renamed' )->routing_rules->toBe( $tree );
} );

it( 'refuses to switch off a board made the default while the form was saved', function (): void {
    $main  = KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main', 'position' => 0 ] );
    $board = KanbanBoard::factory()->create( [ 'key' => 'print', 'position' => 1 ] );

    // Another request promotes the board after the first check has read it.
    app()->instance( OrderConditionEvaluator::class, new class( $main, $board ) extends OrderConditionEvaluator {
        public function __construct( private KanbanBoard $main, private KanbanBoard $board )
        {
        }

        public function validate( mixed $tree, int $depth = 0 ): ?string
        {
            KanbanBoard::query()->whereKey( $this->main->id )->update( [ 'is_default' => false ] );
            KanbanBoard::query()->whereKey( $this->board->id )->update( [ 'is_default' => true ] );

            return parent::validate( $tree, $depth );
        }
    } );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'is_active' => false ] ) )
        ->assertSessionHasErrors( 'is_active' );

    expect( $board->fresh() )->is_active->toBeTrue()->is_default->toBeTrue();
} );

it( 'keeps nested rules it cannot edit until they are replaced', function (): void {
    $tree  = [ 'any' => [ [ 'type' => 'customer-first-order', 'config' => [] ], [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 500 ] ] ] ];
    $board = KanbanBoard::factory()->routing( $tree )->create();

    expect( kanbanBoardPage( $board )['complexRules'] )->toContain( '"any"' );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'name' => 'Renamed' ] ) )
        ->assertSessionHasNoErrors();

    expect( $board->fresh() )->name->toBe( 'Renamed' )->routing_rules->toBe( $tree );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'replace_complex_rules' => true ] ) )
        ->assertSessionHasNoErrors();

    expect( $board->fresh()->routing_rules )->toBe( [] );
} );

it( 'validates the details and each rule', function (): void {
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'name' => '' ] ) )
        ->assertSessionHasErrors( 'name' );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [ [ 'type' => 'day-of-week', 'config' => [] ] ] ) )
        ->assertSessionHasErrors( 'rules.conditions.0.config.days' );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'rules' => null ] ) )
        ->assertSessionHasErrors( 'rules' );

    expect( $board->fresh()->routing_rules )->toBe( [] );
} );

it( 'caps routing rules on save', function (): void {
    $board = KanbanBoard::factory()->create();
    $rows  = array_fill( 0, 25, [ 'type' => 'min-subtotal', 'config' => [ 'amount' => 10000 ] ] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, $rows ) )
        ->assertSessionHasErrors( 'rules.conditions' );

    expect( $board->fresh()->routing_rules )->toBe( [] );
} );

it( 'makes the board the default and takes the flag from the old one', function (): void {
    $old   = KanbanBoard::factory()->asDefault()->create();
    $board = KanbanBoard::factory()->create();

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'is_default' => true ] ) )
        ->assertSessionHasNoErrors();

    expect( $board->fresh()->is_default )->toBeTrue()
        ->and( $old->fresh()->is_default )->toBeFalse();
} );

it( 'keeps the default board switched on', function (): void {
    $board = KanbanBoard::factory()->asDefault()->create();

    expect( kanbanBoardPage( $board )['board']['default'] )->toBeTrue();

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [ 'is_active' => false ] ) )
        ->assertSessionHasErrors( 'is_active' );

    expect( $board->fresh()->is_active )->toBeTrue();
} );

it( 'flags a default board with routing rules', function (): void {
    $board = KanbanBoard::factory()->asDefault()->routing( [ [ 'type' => 'customer-first-order', 'config' => [] ] ] )->create();
    $plain = KanbanBoard::factory()->create( [ 'is_active' => false ] );

    expect( kanbanBoardPage( $board ) )
        ->fallbackNote->toBeTrue()
        ->and( kanbanBoardPage( $board )['board'] )->toMatchArray( [ 'default' => true, 'active' => true, 'hasRoutingRules' => true ] )
        ->and( kanbanBoardPage( $plain )['fallbackNote'] )->toBeFalse()
        ->and( kanbanBoardPage( $plain )['board'] )->toMatchArray( [ 'default' => false, 'active' => false, 'hasRoutingRules' => false ] );
} );

it( 'flattens only simple condition trees', function ( mixed $tree, ?array $expected ): void {
    expect( KanbanBoards::flattenConditions( $tree ) )->toBe( $expected );
} )->with( [
    'empty object'   => [ [], [] ],
    'list'           => [ [ [ 'type' => 'a' ] ], [ [ 'type' => 'a', 'config' => [] ] ] ],
    'all group'      => [ [ 'all' => [ [ 'type' => 'a', 'config' => [ 'x' => 1 ] ] ] ], [ [ 'type' => 'a', 'config' => [ 'x' => 1 ] ] ] ],
    'any group'      => [ [ 'any' => [ [ 'type' => 'a' ] ] ], null ],
    'not'            => [ [ 'not' => [ 'type' => 'a' ] ], null ],
    'nested in list' => [ [ [ 'all' => [] ] ], null ],
    'leaf at root'   => [ [ 'type' => 'a' ], null ],
    'not an array'   => [ 'nope', null ],
] );

it( 'shows nested rules to view-only staff without a way to replace them', function (): void {
    $board = KanbanBoard::factory()->routing( [ 'not' => [ 'type' => 'customer-first-order', 'config' => [] ] ] )->create();

    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );

    $props = kanbanBoardPage( $board );

    expect( $props['complexRules'] )->toContain( 'customer-first-order' )
        ->and( $props['readOnly'] )->toBeTrue()
        ->and( $props['urls']['update'] )->toBeNull();
} );

it( 'keeps angle brackets in the board name and description intact (REL-10)', function (): void {
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );

    $this->put( kanbanRoute( 'update', [ 'board' => $board->id ] ), boardForm( $board, [], [
        'name'        => 'Under <3 kg',
        'description' => '<b>Bold</b> & O<Brien',
    ] ) )->assertSessionHasNoErrors();

    expect( $board->fresh() )
        ->name->toBe( 'Under <3 kg' )
        ->description->toBe( '<b>Bold</b> & O<Brien' );
} );
