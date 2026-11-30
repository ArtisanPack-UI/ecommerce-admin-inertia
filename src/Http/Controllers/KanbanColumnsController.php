<?php

/**
 * Kanban board columns controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards\SaveKanbanColumnRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\BoardsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards\ColumnsPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A board's columns (ecommerce-admin-livewire's `KanbanBoards\Columns`):
 * one column per order sub-status, added, edited, moved left and right,
 * and deleted.
 *
 * - A column's sub-status can't change, and the column can't be deleted,
 *   while cards sit in it. Deleting a column also deletes the automations
 *   that start or end in it; the confirmation says how many.
 * - A WIP limit below the cards the column already holds is refused with
 *   the current count.
 *
 * Every action is authorized through the board (`update`), as in Livewire.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class KanbanColumnsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Adds a column to a board.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanColumnRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveKanbanColumnRequest $request ): RedirectResponse
    {
        $board = $request->board();

        abort_if( null === $board, 404 );

        $data = $this->attributes( $request, $board );

        $data['position'] = (int) KanbanColumn::query()->where( 'board_id', $board->id )->max( 'position' ) + 1;

        $column = $board->columns()->create( $data );

        Toasts::success( __( 'Column ":name" saved.', [ 'name' => $column->load( 'substatus' )->displayLabel() ] ) );

        return back( 303 );
    }

    /**
     * Updates a column. One deleted meanwhile is not recreated.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanColumnRequest  $request  The request.
     *
     * @throws ValidationException When the sub-status changes while the column holds cards.
     *
     * @return RedirectResponse
     */
    public function update( SaveKanbanColumnRequest $request ): RedirectResponse
    {
        $board = $request->board();

        abort_if( null === $board, 404 );

        $column = $request->column();

        if ( null === $column ) {
            Toasts::warning( __( 'This column was deleted.' ), __( 'Someone deleted it while you were editing, so your changes were not saved.' ) );

            return back( 303 );
        }

        $attributes = $this->attributes( $request, $board );

        // Check and save on the locked row, as the engine's column service
        // does, so a card placed meanwhile can't be left on the old
        // sub-status.
        $column = DB::transaction( static function () use ( $column, $attributes ): KanbanColumn {
            $locked = KanbanColumn::query()->whereKey( $column->id )->lockForUpdate()->first() ?? $column;

            if ( (int) $attributes['substatus_id'] !== (int) $locked->substatus_id && $locked->cardCount() > 0 ) {
                throw ValidationException::withMessages( [ 'substatus_id' => __( 'Move the cards out of this column before changing its sub-status.' ) ] );
            }

            $locked->fill( $attributes )->save();

            return $locked;
        } );

        Toasts::success( __( 'Column ":name" saved.', [ 'name' => $column->load( 'substatus' )->displayLabel() ] ) );

        return back( 303 );
    }

    /**
     * Moves a column one place left (`direction` -1) or right (1).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `direction`.
     * @param  string   $board    The board id.
     * @param  string   $column   The column id.
     *
     * @return RedirectResponse
     */
    public function move( Request $request, string $board, string $column ): RedirectResponse
    {
        $model = $this->find( $board, $column );

        if ( null === $model ) {
            return back( 303 );
        }

        $ids = KanbanColumn::query()->where( 'board_id', $model->board_id )->orderBy( 'position' )->orderBy( 'id' )->pluck( 'id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();

        $order = KanbanBoards::swap( $ids, (int) $model->id, (int) $request->input( 'direction' ) );

        if ( null !== $order ) {
            KanbanBoards::writePositions( KanbanColumn::class, $order );
        }

        return back( 303 );
    }

    /**
     * What the delete confirmation shows, with its action token.
     *
     * @since 1.0.0
     *
     * @param  string  $board   The board id.
     * @param  string  $column  The column id.
     *
     * @return JsonResponse
     */
    public function deletion( string $board, string $column ): JsonResponse
    {
        $model = $this->find( $board, $column );

        abort_if( null === $model, 404 );

        return new JsonResponse( ColumnsPresenter::deletion( $model ) );
    }

    /**
     * Deletes an empty column and the automations that start or end in it,
     * once per action token. A column that holds cards (checked again under
     * a lock) is kept, and the token released.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request: `token`.
     * @param  string   $board    The board id.
     * @param  string   $column   The column id.
     *
     * @return RedirectResponse
     */
    public function destroy( Request $request, string $board, string $column ): RedirectResponse
    {
        $model = $this->find( $board, $column );

        if ( null === $model ) {
            return back( 303 );
        }

        if ( $model->cardCount() > 0 ) {
            Toasts::error( __( 'The column was not deleted.' ), __( 'Move the cards out of this column before deleting it.' ) );

            return back( 303 );
        }

        $label = $model->load( 'substatus' )->displayLabel();

        try {
            $deleted = ActionGuard::run( (string) $request->input( 'token' ), BoardsPresenter::TOKEN_CONTEXT, 'delete-column', static fn (): bool => DB::transaction( static function () use ( $model ): bool {
                $locked = KanbanColumn::query()->lockForUpdate()->find( $model->id );

                if ( null === $locked ) {
                    return false;
                }

                if ( $locked->cardCount() > 0 ) {
                    throw new DomainException( 'The column still has cards.' );
                }

                $locked->delete();

                return true;
            } ), $model );
        } catch ( DomainException ) {
            Toasts::error( __( 'The column was not deleted.' ), __( 'Move the cards out of this column before deleting it.' ) );

            return back( 303 );
        }

        if ( true === $deleted ) {
            Toasts::success( __( 'Column ":name" deleted.', [ 'name' => $label ] ) );
        }

        return back( 303 );
    }

    /**
     * The column attributes to write.
     *
     * @since 1.0.0
     *
     * @param  SaveKanbanColumnRequest  $request  The validated request.
     * @param  KanbanBoard              $board    The board.
     *
     * @throws ValidationException When the WIP limit is below the cards the column already holds.
     *
     * @return array{substatus_id: int, label_override: string|null, color_override: string|null, icon_override: string|null, wip_limit: int|null, card_widgets: array<int, string>}
     */
    private function attributes( SaveKanbanColumnRequest $request, KanbanBoard $board ): array
    {
        $substatus = (int) $request->validated( 'substatus_id' );
        $limit     = $request->validated( 'wip_limit' );
        $label     = (string) $request->validated( 'label_override' );
        $color     = (string) $request->validated( 'color_override' );
        $icon      = (string) $request->validated( 'icon_override' );

        if ( null !== $limit ) {
            $cards = OrderBoardAssignment::query()
                ->active()
                ->where( 'board_id', $board->id )
                ->where( 'substatus_id', $substatus )
                ->count();

            if ( (int) $limit < $cards ) {
                throw ValidationException::withMessages( [ 'wip_limit' => trans_choice(
                    'The column already holds :count card. Set a limit of :count or more, or move it out first.|The column already holds :count cards. Set a limit of :count or more, or move cards out first.',
                    $cards,
                    [ 'count' => $cards ],
                ) ] );
            }
        }

        return [
            'substatus_id'   => $substatus,
            'label_override' => '' === $label ? null : $label,
            'color_override' => '' === $color ? null : $color,
            'icon_override'  => '' === $icon ? null : $icon,
            'wip_limit'      => null === $limit ? null : (int) $limit,
            'card_widgets'   => array_values( array_map( 'strval', (array) $request->validated( 'card_widgets', [] ) ) ),
        ];
    }

    /**
     * A column of a board the user may change, or null when either is gone.
     *
     * A missing board is authorized by the `kanbanBoard.update` ability
     * alone, so the answer is the same 403 whether or not it exists.
     *
     * @since 1.0.0
     *
     * @param  string  $board   The board id.
     * @param  string  $column  The column id.
     *
     * @return KanbanColumn|null
     */
    private function find( string $board, string $column ): ?KanbanColumn
    {
        $model = KanbanBoard::query()->find( (int) $board );

        if ( null === $model ) {
            $this->authorizeEcommerceAbility( 'kanbanBoard.update' );

            return null;
        }

        $this->authorizeEcommerce( 'update', $model );

        return KanbanColumn::query()->where( 'board_id', $model->id )->find( (int) $column );
    }
}
