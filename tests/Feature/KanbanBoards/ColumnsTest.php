<?php

declare( strict_types=1 );

use ArtisanPackUI\Ecommerce\Models\IdempotencyRecord;
use ArtisanPackUI\Ecommerce\Models\KanbanAutomation;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\ColorContrast;
use ArtisanPackUI\EcommerceAdminInertia\Support\IconChoices;
use Illuminate\Support\Facades\Gate;

require_once __DIR__ . '/helpers.php';

beforeEach( function (): void {
    grantAbilities( [ 'kanbanBoard.viewAny', 'kanbanBoard.view', 'kanbanBoard.update' ] );
    $this->actingAs( makeUser() );

    IconChoices::fake( false );

    $this->board = KanbanBoard::factory()->create();
} );

afterEach( function (): void {
    ColorContrast::fake( null );
    IconChoices::fake( null );
} );

/**
 * A column route's URL on the test board.
 *
 * @param  string                $name        Route name after `kanban-boards.columns.`.
 * @param  array<string, mixed>  $parameters  Route parameters besides the board.
 *
 * @return string
 */
function columnRoute( string $name, array $parameters = [] ): string
{
    return kanbanRoute( 'columns.' . $name, [ 'board' => test()->board->id ] + $parameters );
}

/**
 * The test board's columns section.
 *
 * @return array<string, mixed>
 */
function columnsSection(): array
{
    return kanbanBoardPage( test()->board )['columns'];
}

/**
 * A valid column form.
 *
 * @param  array<string, mixed>  $overrides  Overrides.
 *
 * @return array<string, mixed>
 */
function columnForm( array $overrides = [] ): array
{
    return $overrides + [
        'substatus_id'   => substatusId( 'in-progress' ),
        'label_override' => '',
        'color_override' => '',
        'icon_override'  => '',
        'wip_limit'      => '',
        'card_widgets'   => [],
    ];
}

it( 'lists the columns in order with card counts and WIP limits', function (): void {
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ), 'position' => 1, 'wip_limit' => 10, 'card_widgets' => [ 'total' ] ] );
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'awaiting-payment' ), 'position' => 0, 'label_override' => 'Unpaid', 'color_override' => '#3B82F6' ] );
    OrderBoardAssignment::factory()->count( 2 )->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $columns = columnsSection()['columns'];

    expect( array_column( $columns, 'label' ) )->toBe( [ 'Unpaid', 'In Progress' ] )
        ->and( array_column( $columns, 'number' ) )->toBe( [ 1, 2 ] )
        ->and( $columns[0] )->toMatchArray( [ 'substatusLabel' => '(Awaiting Payment)', 'color' => '#3B82F6', 'cardCountLabel' => '0 cards', 'widgetsLabel' => 'Card widgets: board default', 'full' => false ] )
        ->and( $columns[1] )->toMatchArray( [ 'substatusLabel' => null, 'cardCount' => 2, 'cardCountLabel' => '2 of 10 cards', 'wipLimit' => 10 ] )
        ->and( $columns[1]['widgets'] )->toBe( [ [ 'key' => 'total', 'label' => 'Total', 'available' => true ] ] );
} );

it( 'is denied without kanbanBoard.view', function (): void {
    Gate::define( 'ecommerce.kanbanBoard.view', static fn (): bool => false );

    $this->get( kanbanRoute( 'edit', [ 'board' => $this->board->id ] ) )->assertForbidden();
} );

it( 'hides the controls and refuses writes without kanbanBoard.update', function (): void {
    $column = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );
    Gate::define( 'ecommerce.kanbanBoard.update', static fn (): bool => false );

    $section = columnsSection();

    expect( $section['canUpdate'] )->toBeFalse()
        ->and( $section['urls']['store'] )->toBeNull()
        ->and( $section['columns'][0]['urls'] )->toBe( [ 'update' => null, 'move' => null, 'delete' => null ] );

    $this->post( columnRoute( 'store' ), columnForm( [ 'substatus_id' => substatusId( 'completed' ) ] ) )->assertForbidden();
    $this->put( columnRoute( 'update', [ 'column' => $column->id ] ), columnForm() )->assertForbidden();
    $this->post( columnRoute( 'move', [ 'column' => $column->id ] ), [ 'direction' => 1 ] )->assertForbidden();
    $this->getJson( columnRoute( 'deletion', [ 'column' => $column->id ] ) )->assertForbidden();
    $this->delete( columnRoute( 'destroy', [ 'column' => $column->id ] ) )->assertForbidden();

    expect( KanbanColumn::query()->count() )->toBe( 1 );
} );

it( 'adds a column with overrides, a WIP limit, and ordered card widgets', function (): void {
    $this->post( columnRoute( 'store' ), columnForm( [
        'label_override' => 'Packing',
        'color_override' => '#1e3a8a',
        'icon_override'  => 'o-archive-box',
        'wip_limit'      => '10',
        'card_widgets'   => [ 'days-in-column', 'customer' ],
    ] ) )->assertSessionHasNoErrors()->assertRedirect();

    expect( KanbanColumn::query()->where( 'board_id', $this->board->id )->sole() )
        ->substatus_id->toBe( substatusId( 'in-progress' ) )
        ->label_override->toBe( 'Packing' )
        ->color_override->toBe( '#1E3A8A' )
        ->icon_override->toBe( 'o-archive-box' )
        ->wip_limit->toBe( 10 )
        ->card_widgets->toBe( [ 'days-in-column', 'customer' ] )
        ->and( queuedToasts() )->toContain( 'Column \"Packing\" saved.' );
} );

it( 'refuses unknown, duplicate and too many widgets', function (): void {
    $this->post( columnRoute( 'store' ), columnForm( [ 'card_widgets' => [ 'nope' ] ] ) )->assertSessionHasErrors( 'card_widgets.0' );
    $this->post( columnRoute( 'store' ), columnForm( [ 'card_widgets' => [ 'total', 'total' ] ] ) )->assertSessionHasErrors( 'card_widgets.0' );
    $this->post( columnRoute( 'store' ), columnForm( [ 'card_widgets' => array_fill( 0, 13, 'total' ) ] ) )->assertSessionHasErrors( 'card_widgets' );

    expect( KanbanColumn::query()->count() )->toBe( 0 );
} );

it( 'flags a stored widget that is no longer registered', function (): void {
    $column = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ), 'card_widgets' => [ 'gone' ] ] );

    expect( columnsSection()['columns'][0]['widgets'] )->toBe( [ [ 'key' => 'gone', 'label' => 'Unavailable (gone)', 'available' => false ] ] );

    $this->put( columnRoute( 'update', [ 'column' => $column->id ] ), columnForm( [ 'card_widgets' => [ 'gone' ] ] ) )
        ->assertSessionHasErrors( 'card_widgets.0' );
} );

it( 'validates the column', function (): void {
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $this->post( columnRoute( 'store' ), columnForm( [ 'substatus_id' => '' ] ) )->assertSessionHasErrors( 'substatus_id' );
    $this->post( columnRoute( 'store' ), columnForm( [ 'color_override' => 'blue', 'wip_limit' => '0' ] ) )
        ->assertSessionHasErrors( [ 'substatus_id', 'color_override', 'wip_limit' ] );

    expect( KanbanColumn::query()->count() )->toBe( 1 );
} );

it( 'offers each sub-status once per board', function (): void {
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $section = columnsSection();

    expect( array_column( $section['substatusOptions'], 'value' ) )->not->toContain( substatusId( 'in-progress' ) )
        ->and( array_column( $section['substatusOptions'], 'label' ) )->toContain( 'Pending: Awaiting Payment' )
        ->and( array_column( $section['columns'][0]['substatusOptions'], 'value' ) )->toContain( substatusId( 'in-progress' ) );
} );

it( 'will not change the sub-status of a column with cards', function (): void {
    $column = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );
    OrderBoardAssignment::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $this->put( columnRoute( 'update', [ 'column' => $column->id ] ), columnForm( [ 'substatus_id' => substatusId( 'completed' ) ] ) )
        ->assertSessionHasErrors( 'substatus_id' );

    expect( $column->fresh()->substatus_id )->toBe( substatusId( 'in-progress' ) );
} );

it( 'says whether the contrast check and icon picker are available', function (): void {
    expect( columnsSection() )->toMatchArray( [ 'contrastCheck' => false, 'iconPicker' => false, 'iconOptions' => [] ] );

    ColorContrast::fake( true );

    expect( columnsSection()['contrastCheck'] )->toBeTrue();
} );

it( 'reorders columns', function (): void {
    $a = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'awaiting-payment' ), 'position' => 0 ] );
    $b = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ), 'position' => 1 ] );

    $this->post( columnRoute( 'move', [ 'column' => $b->id ] ), [ 'direction' => -1 ] )->assertRedirect();

    expect( KanbanColumn::query()->orderBy( 'position' )->pluck( 'id' )->all() )->toBe( [ $b->id, $a->id ] );
} );

it( 'ignores columns of other boards', function (): void {
    $other = KanbanColumn::factory()->create( [ 'substatus_id' => substatusId( 'in-progress' ), 'label_override' => 'Elsewhere' ] );

    $this->getJson( columnRoute( 'deletion', [ 'column' => $other->id ] ) )->assertNotFound();
    $this->delete( columnRoute( 'destroy', [ 'column' => $other->id ] ), [ 'token' => 'x' ] )->assertRedirect();
    $this->put( columnRoute( 'update', [ 'column' => $other->id ] ), columnForm( [ 'label_override' => 'Mine' ] ) )->assertRedirect();

    expect( $other->fresh() )->label_override->toBe( 'Elsewhere' )
        ->and( queuedToasts() )->toContain( 'This column was deleted.' );
} );

it( 'deletes an empty column and its automations after confirmation', function (): void {
    $from = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'awaiting-payment' ) ] );
    $to   = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );
    KanbanAutomation::factory()->create( [ 'board_id' => $this->board->id, 'from_column_id' => $from->id, 'to_column_id' => $to->id ] );

    $deletion = $this->getJson( columnRoute( 'deletion', [ 'column' => $to->id ] ) )->assertOk()->json();

    expect( $deletion )->toMatchArray( [
        'title'              => 'Delete "In Progress"?',
        'blocked'            => false,
        'automations'        => 1,
        'automationsMessage' => '1 automation that starts or ends in this column is deleted too.',
    ] );

    $this->delete( $deletion['url'], [ 'token' => $deletion['token'] ] )->assertRedirect();

    expect( KanbanColumn::query()->whereKey( $to->id )->exists() )->toBeFalse()
        ->and( KanbanAutomation::query()->count() )->toBe( 0 )
        ->and( queuedToasts() )->toContain( 'Column \"In Progress\" deleted.' );
} );

it( 'will not delete a column with cards', function (): void {
    $column = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );
    OrderBoardAssignment::factory()->count( 2 )->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $deletion = $this->getJson( columnRoute( 'deletion', [ 'column' => $column->id ] ) )->json();

    expect( $deletion )->toMatchArray( [ 'blocked' => true, 'token' => null, 'blockedMessage' => '2 cards are in this column. Move them to another column first.' ] );

    $token = ActionGuard::issue( BoardsPresenter::TOKEN_CONTEXT, 'delete-column', $column );

    $this->delete( columnRoute( 'destroy', [ 'column' => $column->id ] ), [ 'token' => $token ] );

    expect( KanbanColumn::query()->whereKey( $column->id )->exists() )->toBeTrue()
        ->and( queuedToasts() )->toContain( 'Move the cards out of this column before deleting it.' )
        ->and( IdempotencyRecord::query()->count() )->toBe( 0 );
} );

it( 'marks a column at its WIP limit as full', function (): void {
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ), 'wip_limit' => 2 ] );
    KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'awaiting-payment' ), 'wip_limit' => 5, 'position' => 1 ] );
    OrderBoardAssignment::factory()->count( 2 )->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    expect( array_column( columnsSection()['columns'], 'full' ) )->toBe( [ true, false ] );
} );

it( 'refuses a WIP limit below the cards already in the column, with the count', function (): void {
    $column = KanbanColumn::factory()->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ), 'wip_limit' => 10 ] );
    OrderBoardAssignment::factory()->count( 3 )->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $this->put( columnRoute( 'update', [ 'column' => $column->id ] ), columnForm( [ 'wip_limit' => 2 ] ) )
        ->assertSessionHasErrors( [ 'wip_limit' => 'The column already holds 3 cards. Set a limit of 3 or more, or move cards out first.' ] );

    expect( $column->fresh()->wip_limit )->toBe( 10 );

    $this->put( columnRoute( 'update', [ 'column' => $column->id ] ), columnForm( [ 'wip_limit' => 3 ] ) )->assertSessionHasNoErrors();

    expect( $column->fresh()->wip_limit )->toBe( 3 );
} );

it( 'counts cards already on a sub-status when a new column gets a WIP limit', function (): void {
    OrderBoardAssignment::factory()->count( 3 )->create( [ 'board_id' => $this->board->id, 'substatus_id' => substatusId( 'in-progress' ) ] );

    $this->post( columnRoute( 'store' ), columnForm( [ 'wip_limit' => 2 ] ) )->assertSessionHasErrors( 'wip_limit' );

    expect( KanbanColumn::query()->where( 'board_id', $this->board->id )->count() )->toBe( 0 );

    $this->post( columnRoute( 'store' ), columnForm( [ 'wip_limit' => 3 ] ) )->assertSessionHasNoErrors();

    expect( KanbanColumn::query()->where( 'board_id', $this->board->id )->value( 'wip_limit' ) )->toBe( 3 );
} );

it( 'keeps angle brackets in a column label override intact (REL-10)', function (): void {
    $this->post( columnRoute( 'store' ), columnForm( [ 'label_override' => '  Parcels <3 kg ' ] ) )->assertSessionHasNoErrors();

    expect( KanbanColumn::query()->where( 'board_id', $this->board->id )->sole()->label_override )->toBe( 'Parcels <3 kg' );
} );
