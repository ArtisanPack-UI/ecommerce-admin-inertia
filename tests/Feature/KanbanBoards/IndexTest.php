<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\Ecommerce\Registries\SatelliteRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    grantAbilities( [ 'kanbanBoard.viewAny', 'kanbanBoard.view', 'kanbanBoard.create', 'kanbanBoard.update', 'kanbanBoard.delete' ] );
    $this->actingAs( makeUser() );
} );

/**
 * A valid new-board form.
 *
 * @param  array<string, mixed>  $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function newBoardForm( array $overrides = [] ): array
{
    return $overrides + [
        'name'        => 'Production',
        'key'         => 'production',
        'description' => '',
        'is_active'   => true,
        'is_default'  => false,
    ];
}

it( 'lists the boards in routing order with their counts', function (): void {
    $production = KanbanBoard::factory()->asDefault()->create( [ 'key' => 'production', 'name' => 'Production', 'position' => 1, 'description' => 'Orders that need printing' ] );
    KanbanBoard::factory()->inactive()->create( [ 'key' => 'returns', 'name' => 'Returns', 'position' => 0, 'routing_rules' => [ [ 'type' => 'customer-first-order', 'config' => [] ] ] ] );
    KanbanColumn::factory()->create( [ 'board_id' => $production->id, 'substatus_id' => substatusId( 'in-progress' ) ] );
    OrderBoardAssignment::factory()->count( 2 )->create( [ 'board_id' => $production->id ] );

    $this->get( kanbanRoute( 'index' ) )
        ->assertOk()
        ->assertInertia( fn ( Assert $page ) => $page->component( 'EcommerceAdmin/KanbanBoards/Index' )->etc() );

    $boards = kanbanBoardsPage()['boards'];

    expect( array_column( $boards, 'name' ) )->toBe( [ 'Returns', 'Production' ] )
        ->and( array_column( $boards, 'number' ) )->toBe( [ 1, 2 ] )
        ->and( $boards[0] )->toMatchArray( [ 'key' => 'returns', 'active' => false, 'default' => false, 'hasRoutingRules' => true, 'cardCountLabel' => '0 cards' ] )
        ->and( $boards[1] )->toMatchArray( [
            'default'          => true,
            'description'      => 'Orders that need printing',
            'columnCountLabel' => '1 column',
            'cardCount'        => 2,
            'cardCountLabel'   => '2 cards',
        ] )
        ->and( $boards[1]['urls']['edit'] )->toBe( kanbanRoute( 'edit', [ 'board' => $production->id ] ) );
} );

it( 'shows no boards and a default new board when there are none', function (): void {
    $props = kanbanBoardsPage();

    expect( $props['boards'] )->toBe( [] )
        ->and( $props['newBoard']['is_default'] )->toBeTrue()
        ->and( $props['canCreate'] )->toBeTrue();

    KanbanBoard::factory()->create();

    expect( kanbanBoardsPage()['newBoard']['is_default'] )->toBeFalse();
} );

it( 'offers Make default only on active boards that are not the default', function (): void {
    KanbanBoard::factory()->asDefault()->create( [ 'name' => 'Main', 'position' => 0 ] );
    KanbanBoard::factory()->inactive()->create( [ 'name' => 'Paused', 'position' => 1 ] );
    KanbanBoard::factory()->create( [ 'name' => 'Print', 'position' => 2 ] );

    $boards = kanbanBoardsPage()['boards'];

    expect( array_map( static fn ( array $board ): bool => null !== $board['urls']['makeDefault'], $boards ) )->toBe( [ false, false, true ] )
        ->and( $boards[2]['labels']['makeDefault'] )->toBe( 'Make default: Print' );
} );

it( 'is denied without kanbanBoard.viewAny', function (): void {
    Gate::define( 'ecommerce.kanbanBoard.viewAny', static fn (): bool => false );

    $this->get( kanbanRoute( 'index' ) )->assertForbidden();
} );

it( 'hides the write controls and refuses writes without the write abilities', function (): void {
    Gate::define( 'ecommerce.kanbanBoard.create', static fn (): bool => false );
    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );
    Gate::define( 'ecommerce.kanbanBoard.delete', static fn (): bool => false );
    $board = KanbanBoard::factory()->create( [ 'name' => 'Production' ] );

    $props = kanbanBoardsPage();

    expect( $props )->toMatchArray( [ 'canCreate' => false, 'canUpdate' => false, 'canDelete' => false ] )
        ->and( $props['boards'][0]['urls'] )->toMatchArray( [ 'makeDefault' => null, 'move' => null, 'delete' => null ] );

    $this->post( kanbanRoute( 'store' ), newBoardForm() )->assertForbidden();
    $this->post( kanbanRoute( 'default', [ 'board' => $board->id ] ) )->assertForbidden();
    $this->post( kanbanRoute( 'move', [ 'board' => $board->id ] ), [ 'direction' => 1 ] )->assertForbidden();
    $this->get( kanbanRoute( 'deletion', [ 'board' => $board->id ] ) )->assertForbidden();
    $this->delete( kanbanRoute( 'destroy', [ 'board' => $board->id ] ) )->assertForbidden();

    expect( KanbanBoard::query()->count() )->toBe( 1 );
} );

it( 'creates the first board as the default and opens its page', function (): void {
    $response = $this->post( kanbanRoute( 'store' ), newBoardForm( [
        'name'        => 'Print Production',
        'key'         => 'print-production',
        'description' => 'Orders that need printing',
    ] ) )->assertSessionHasNoErrors();

    $board = KanbanBoard::query()->where( 'key', 'print-production' )->sole();

    expect( $board )
        ->name->toBe( 'Print Production' )
        ->description->toBe( 'Orders that need printing' )
        ->is_default->toBeTrue()
        ->is_active->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Board \"Print Production\" created. Add its columns next.' );

    $response->assertRedirect( kanbanRoute( 'edit', [ 'board' => $board->id ] ) );
} );

it( 'takes a typed key, lower-cased', function (): void {
    $this->post( kanbanRoute( 'store' ), newBoardForm( [ 'key' => ' Shop:Prod ' ] ) )->assertSessionHasNoErrors();

    expect( KanbanBoard::query()->where( 'key', 'shop:prod' )->exists() )->toBeTrue();
} );

it( 'creates a second board as not the default unless asked', function (): void {
    KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main' ] );

    $this->post( kanbanRoute( 'store' ), newBoardForm( [ 'name' => 'Returns', 'key' => 'returns' ] ) )->assertSessionHasNoErrors();

    expect( defaultBoardKeys() )->toBe( [ 'main' ] );

    $this->post( kanbanRoute( 'store' ), newBoardForm( [ 'is_default' => true ] ) )->assertSessionHasNoErrors();

    expect( defaultBoardKeys() )->toBe( [ 'production' ] );
} );

it( 'validates the new board', function (): void {
    KanbanBoard::factory()->create( [ 'key' => 'taken' ] );

    $this->post( kanbanRoute( 'store' ), newBoardForm( [ 'name' => '', 'key' => 'Not A Key!' ] ) )
        ->assertSessionHasErrors( [ 'name', 'key' ] );

    $this->post( kanbanRoute( 'store' ), newBoardForm( [ 'name' => 'Taken', 'key' => 'taken' ] ) )
        ->assertSessionHasErrors( [ 'key' ] );

    expect( KanbanBoard::query()->count() )->toBe( 1 );
} );

it( 'refuses a switched-off default board', function ( array $form ): void {
    $this->post( kanbanRoute( 'store' ), newBoardForm( $form ) )->assertSessionHasErrors( 'is_active' );

    expect( KanbanBoard::query()->count() )->toBe( 0 );
} )->with( [
    'asked to be the default'           => [ [ 'is_active' => false, 'is_default' => true ] ],
    'the first board, the box unticked' => [ [ 'is_active' => false, 'is_default' => false ] ],
] );

it( 'moves the default flag so exactly one board has it', function (): void {
    KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main' ] );
    $returns = KanbanBoard::factory()->create( [ 'key' => 'returns', 'name' => 'Returns' ] );

    $this->post( kanbanRoute( 'default', [ 'board' => $returns->id ] ) )->assertRedirect();

    expect( defaultBoardKeys() )->toBe( [ 'returns' ] )
        ->and( queuedToasts() )->toContain( 'is now the default board.' );
} );

it( 'will not make a switched-off board the default', function (): void {
    KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main' ] );
    $off = KanbanBoard::factory()->inactive()->create( [ 'key' => 'off' ] );

    $this->post( kanbanRoute( 'default', [ 'board' => $off->id ] ) )->assertRedirect();

    expect( defaultBoardKeys() )->toBe( [ 'main' ] )
        ->and( queuedToasts() )->toContain( 'the default board must be active' );
} );

it( 'reorders boards with move up and move down', function (): void {
    $a = KanbanBoard::factory()->create( [ 'key' => 'a', 'position' => 0 ] );
    KanbanBoard::factory()->create( [ 'key' => 'b', 'position' => 1 ] );
    $c = KanbanBoard::factory()->create( [ 'key' => 'c', 'position' => 2 ] );

    $this->post( kanbanRoute( 'move', [ 'board' => $c->id ] ), [ 'direction' => -1 ] )->assertRedirect();
    $this->post( kanbanRoute( 'move', [ 'board' => $a->id ] ), [ 'direction' => -1 ] )->assertRedirect();
    $this->post( kanbanRoute( 'move', [ 'board' => $a->id ] ), [ 'direction' => 5 ] )->assertRedirect();

    expect( KanbanBoard::query()->orderBy( 'position' )->pluck( 'key' )->all() )->toBe( [ 'a', 'c', 'b' ] );
} );

it( 'refuses to reorder past a board the user may not update', function (): void {
    $first  = KanbanBoard::factory()->asDefault()->create( [ 'position' => 0 ] );
    $second = KanbanBoard::factory()->create( [ 'position' => 1 ] );
    Gate::define( 'ecommerce.kanbanBoard.update', static fn ( $user, $board = null ): bool => ! ( $board instanceof KanbanBoard && $board->is( $second ) ) );

    $this->post( kanbanRoute( 'move', [ 'board' => $first->id ] ), [ 'direction' => 1 ] )->assertForbidden();

    expect( $first->fresh()->position )->toBe( 0 );
} );

it( 'deletes a board after confirmation and hands the default to the next active board', function (): void {
    $main = KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main', 'name' => 'Main', 'position' => 0 ] );
    KanbanBoard::factory()->inactive()->create( [ 'key' => 'off', 'position' => 1 ] );
    KanbanBoard::factory()->create( [ 'key' => 'returns', 'name' => 'Returns', 'position' => 2 ] );
    OrderBoardAssignment::factory()->create( [ 'board_id' => $main->id ] );

    $deletion = $this->getJson( kanbanRoute( 'deletion', [ 'board' => $main->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [
        'title'        => 'Delete "Main"?',
        'cards'        => 1,
        'cardsMessage' => '1 order is on this board right now.',
        'successor'    => '"Returns" becomes the default board.',
        'blocked'      => false,
    ] );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] )->assertRedirect();

    expect( KanbanBoard::query()->whereKey( $main->id )->exists() )->toBeFalse()
        ->and( OrderBoardAssignment::query()->where( 'board_id', $main->id )->exists() )->toBeFalse()
        ->and( defaultBoardKeys() )->toBe( [ 'returns' ] )
        ->and( queuedToasts() )->toContain( 'Board \"Main\" deleted.' );
} );

it( 'deletes once per token', function (): void {
    $board = KanbanBoard::factory()->create();
    $other = KanbanBoard::factory()->create();

    $token = $this->getJson( kanbanRoute( 'deletion', [ 'board' => $board->id ] ) )->json( 'token' );

    $this->delete( kanbanRoute( 'destroy', [ 'board' => $board->id ] ), [ 'token' => $token ] );
    $this->delete( kanbanRoute( 'destroy', [ 'board' => $other->id ] ), [ 'token' => $token ] );

    expect( KanbanBoard::query()->whereKey( $board->id )->exists() )->toBeFalse()
        ->and( KanbanBoard::query()->whereKey( $other->id )->exists() )->toBeTrue();
} );

it( 'refuses to delete the default board while every other board is switched off', function (): void {
    $main = KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main', 'position' => 0 ] );
    KanbanBoard::factory()->inactive()->create( [ 'key' => 'off', 'position' => 1 ] );

    $deletion = $this->getJson( kanbanRoute( 'deletion', [ 'board' => $main->id ] ) )->json();

    expect( $deletion )->toMatchArray( [ 'blocked' => true, 'successor' => null, 'token' => null ] );

    // A token minted before the other boards were switched off.
    $token = ActionGuard::issue( BoardsPresenter::TOKEN_CONTEXT, 'delete', $main );

    $this->delete( kanbanRoute( 'destroy', [ 'board' => $main->id ] ), [ 'token' => $token ] )->assertRedirect();

    expect( KanbanBoard::query()->whereKey( $main->id )->exists() )->toBeTrue()
        ->and( defaultBoardKeys() )->toBe( [ 'main' ] )
        ->and( queuedToasts() )->toContain( 'The default board can' );
} );

it( 'refuses to delete the default board when its successor is switched off meanwhile', function (): void {
    $main  = KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main', 'position' => 0 ] );
    $other = KanbanBoard::factory()->create( [ 'key' => 'other', 'position' => 1 ] );
    $token = ActionGuard::issue( BoardsPresenter::TOKEN_CONTEXT, 'delete', $main );
    $seen  = false;

    // Another request switches the successor off once the first check has read it.
    KanbanBoard::retrieved( static function ( KanbanBoard $board ) use ( $other, &$seen ): void {
        if ( ! $seen && $board->id === $other->id ) {
            $seen = true;
            KanbanBoard::query()->whereKey( $other->id )->update( [ 'is_active' => false ] );
        }
    } );

    $this->delete( kanbanRoute( 'destroy', [ 'board' => $main->id ] ), [ 'token' => $token ] )->assertRedirect();

    expect( KanbanBoard::query()->whereKey( $main->id )->exists() )->toBeTrue()
        ->and( defaultBoardKeys() )->toBe( [ 'main' ] )
        ->and( queuedToasts() )->toContain( 'The default board can' );
} );

it( 'refuses to make a board the default when it is switched off meanwhile', function (): void {
    KanbanBoard::factory()->asDefault()->create( [ 'key' => 'main', 'position' => 0 ] );
    $board = KanbanBoard::factory()->create( [ 'key' => 'print', 'position' => 1 ] );
    $seen  = false;

    KanbanBoard::retrieved( static function ( KanbanBoard $model ) use ( $board, &$seen ): void {
        if ( ! $seen && $model->id === $board->id ) {
            $seen = true;
            KanbanBoard::query()->whereKey( $board->id )->update( [ 'is_active' => false ] );
        }
    } );

    $this->post( kanbanRoute( 'default', [ 'board' => $board->id ] ) )->assertRedirect();

    expect( defaultBoardKeys() )->toBe( [ 'main' ] )
        ->and( queuedToasts() )->toContain( 'The board was not made the default.' );
} );

it( 'lets the last board be deleted', function (): void {
    $only = KanbanBoard::factory()->asDefault()->create();

    $deletion = $this->getJson( kanbanRoute( 'deletion', [ 'board' => $only->id ] ) )->json();

    expect( $deletion['blocked'] )->toBeFalse();

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] );

    expect( KanbanBoard::query()->count() )->toBe( 0 );
} );

it( 'answers a missing board with 404 to staff who may act and 403 to anyone else', function (): void {
    $this->getJson( kanbanRoute( 'deletion', [ 'board' => 999 ] ) )->assertNotFound();
    $this->post( kanbanRoute( 'default', [ 'board' => 999 ] ) )->assertRedirect();

    Gate::define( 'ecommerce.kanbanBoard.delete', static fn (): bool => false );

    $this->getJson( kanbanRoute( 'deletion', [ 'board' => 999 ] ) )->assertForbidden();
} );

it( 'links to the board only when a kanban satellite serves it', function (): void {
    $board = KanbanBoard::factory()->create( [ 'key' => 'prod' ] );

    expect( kanbanBoardsPage()['boards'][0]['urls']['open'] )->toBeNull();

    app( SatelliteRegistry::class )->register( [
        'package_name' => 'artisanpack-ui/ecommerce-kanban-inertia',
        'version'      => '1.0.0',
    ] );
    Route::get( 'kanban/{board}', static fn (): string => 'board' )->name( KanbanBoards::BOARD_ROUTE );
    Route::getRoutes()->refreshNameLookups();

    expect( kanbanBoardsPage()['boards'][0]['urls']['open'] )->toBe( route( KanbanBoards::BOARD_ROUTE, [ 'board' => $board->id ] ) );
} );

it( 'lets ap.ecommerceAdminInertia.kanban.boardUrl point the link elsewhere', function (): void {
    KanbanBoard::factory()->create( [ 'key' => 'prod' ] );

    addFilter( 'ap.ecommerceAdminInertia.kanban.boardUrl', static fn ( ?string $url, KanbanBoard $board ): string => 'https://example.test/boards/' . $board->key );

    expect( kanbanBoardsPage()['boards'][0]['urls']['open'] )->toBe( 'https://example.test/boards/prod' );

    removeAllFilters( 'ap.ecommerceAdminInertia.kanban.boardUrl' );
} );

it( 'keeps angle brackets in a new board name and description intact (REL-10)', function (): void {
    $this->post( kanbanRoute( 'store' ), newBoardForm( [
        'name'        => "  Spend <\$50\x07 ",
        'key'         => 'small-orders',
        'description' => 'Parcels <3 kg for O<Brien',
    ] ) )->assertSessionHasNoErrors();

    expect( KanbanBoard::query()->where( 'key', 'small-orders' )->sole() )
        ->name->toBe( 'Spend <$50' )
        ->description->toBe( 'Parcels <3 kg for O<Brien' );
} );
