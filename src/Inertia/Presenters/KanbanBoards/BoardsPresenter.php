<?php

/**
 * Kanban boards list props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the kanban boards list's props (ecommerce-admin-livewire's
 * `KanbanBoards\Index`): the boards in routing order with their column and
 * card counts, and what the delete confirmation shows.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class BoardsPresenter
{
    /**
     * The action-token context of the kanban board screens.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'kanban-boards';

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user ): array
    {
        $boards = KanbanBoard::query()
            ->withCount( 'columns' )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get();

        $cards     = self::cardCounts();
        $canUpdate = Authorization::allows( $user, 'kanbanBoard.update' );
        $canDelete = Authorization::allows( $user, 'kanbanBoard.delete' );
        $editable  = AdminRoutes::has( 'kanban-boards.edit' );
        $rows      = [];

        foreach ( $boards->values() as $index => $board ) {
            $rows[] = self::board( $board, $index + 1, (int) ( $cards[ $board->id ] ?? 0 ), $canUpdate, $canDelete, $editable );
        }

        return [
            'boards'    => $rows,
            'canCreate' => Gate::forUser( $user )->allows( 'create', KanbanBoard::class ),
            'canUpdate' => $canUpdate,
            'canDelete' => $canDelete,
            'newBoard'  => [
                'name'        => '',
                'key'         => '',
                'description' => '',
                'is_active'   => true,
                'is_default'  => $boards->isEmpty(),
            ],
            'urls'      => [
                'store' => AdminRoutes::url( 'kanban-boards.store' ),
            ],
        ];
    }

    /**
     * What the delete confirmation shows for a board, with its token.
     *
     * The token is left out while deleting the board would leave the store
     * without an active default.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board  The board.
     *
     * @return array<string, mixed>
     */
    public static function deletion( KanbanBoard $board ): array
    {
        $cards     = (int) ( self::cardCounts()[ $board->id ] ?? 0 );
        $blocked   = KanbanBoards::deleteLeavesNoActiveDefault( $board );
        $successor = ! $blocked && $board->is_default ? KanbanBoards::successor( $board ) : null;

        return [
            'id'             => (int) $board->id,
            'title'          => __( 'Delete ":name"?', [ 'name' => $board->name ] ),
            'body'           => __( 'Its columns and automations are deleted. Orders stay as they are, but lose their card on this board. This cannot be undone.' ),
            'cards'          => $cards,
            'cardsMessage'   => 0 === $cards ? null : trans_choice( ':count order is on this board right now.|:count orders are on this board right now.', $cards, [ 'count' => $cards ] ),
            'successor'      => null === $successor ? null : __( '":name" becomes the default board.', [ 'name' => $successor->name ] ),
            'blocked'        => $blocked,
            'blockedMessage' => $blocked
                ? __( 'This is the default board and every other board is switched off. Switch on another board first, so it can become the default.' )
                : null,
            'confirmLabel' => __( 'Delete board' ),
            'token'        => $blocked ? null : ActionGuard::issue( self::TOKEN_CONTEXT, 'delete', $board ),
            'url'          => AdminRoutes::url( 'kanban-boards.destroy', [ 'board' => $board->id ] ),
        ];
    }

    /**
     * Active card counts by board id.
     *
     * @since 1.0.0
     *
     * @return array<int, int>
     */
    public static function cardCounts(): array
    {
        return array_map( 'intval', OrderBoardAssignment::query()
            ->active()
            ->groupBy( 'board_id' )
            ->select( 'board_id', DB::raw( 'COUNT(*) as aggregate' ) )
            ->pluck( 'aggregate', 'board_id' )
            ->all() );
    }

    /**
     * One board row.
     *
     * @since 1.0.0
     *
     * @param  KanbanBoard  $board      The board, with its column count.
     * @param  int          $number     Its place in routing order, from 1.
     * @param  int          $cards      Its active cards.
     * @param  bool         $canUpdate  Whether the user may change boards.
     * @param  bool         $canDelete  Whether the user may delete boards.
     * @param  bool         $editable   Whether the edit route is registered.
     *
     * @return array<string, mixed>
     */
    private static function board( KanbanBoard $board, int $number, int $cards, bool $canUpdate, bool $canDelete, bool $editable ): array
    {
        $name    = (string) $board->name;
        $columns = (int) $board->columns_count;
        $open    = KanbanBoards::boardUrl( $board );

        return [
            'id'               => (int) $board->id,
            'number'           => $number,
            'name'             => $name,
            'key'              => (string) $board->key,
            'description'      => '' === (string) $board->description ? null : (string) $board->description,
            'active'           => (bool) $board->is_active,
            'default'          => (bool) $board->is_default,
            'hasRoutingRules'  => $board->hasRoutingRules(),
            'columnCount'      => $columns,
            'columnCountLabel' => trans_choice( ':count column|:count columns', $columns, [ 'count' => $columns ] ),
            'cardCount'        => $cards,
            'cardCountLabel'   => trans_choice( ':count card|:count cards', $cards, [ 'count' => $cards ] ),
            'labels'           => [
                'up'          => __( 'Move :name up', [ 'name' => $name ] ),
                'down'        => __( 'Move :name down', [ 'name' => $name ] ),
                'edit'        => __( 'Edit :name', [ 'name' => $name ] ),
                'delete'      => __( 'Delete :name', [ 'name' => $name ] ),
                'makeDefault' => __( 'Make default: :name', [ 'name' => $name ] ),
                'open'        => __( 'Open board: :name', [ 'name' => $name ] ),
            ],
            'urls'             => [
                'edit'        => $editable ? AdminRoutes::url( 'kanban-boards.edit', [ 'board' => $board->id ] ) : null,
                'open'        => $open,
                // Offered on switched-on boards only: the default must be active.
                'makeDefault' => $canUpdate && $board->is_active && ! $board->is_default
                    ? AdminRoutes::url( 'kanban-boards.default', [ 'board' => $board->id ] )
                    : null,
                'move'        => $canUpdate ? AdminRoutes::url( 'kanban-boards.move', [ 'board' => $board->id ] ) : null,
                'delete'      => $canDelete ? AdminRoutes::url( 'kanban-boards.deletion', [ 'board' => $board->id ] ) : null,
            ],
        ];
    }
}
