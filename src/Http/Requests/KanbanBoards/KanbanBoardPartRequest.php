<?php

/**
 * Base request for a kanban board's columns and automations.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\KanbanBoards;

use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A write to one of a board's columns or automations (`{board}` in the
 * route). Columns and automations are authorized through their board: the
 * user needs `update` on it. When the board is gone the bare
 * `kanbanBoard.update` ability is checked instead, so the answer doesn't
 * tell whether it exists.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class KanbanBoardPartRequest extends FormRequest
{
    /**
     * The loaded board.
     *
     * @since 1.0.0
     *
     * @var KanbanBoard|null
     */
    private ?KanbanBoard $loadedBoard = null;

    /**
     * The board, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return KanbanBoard|null
     */
    public function board(): ?KanbanBoard
    {
        return $this->loadedBoard ??= KanbanBoard::query()->find( (int) $this->route( 'board' ) );
    }

    /**
     * Whether the user may change the board.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $board = $this->board();

        return null === $board
            ? Authorization::allows( $this->user(), 'kanbanBoard.update' )
            : Gate::forUser( $this->user() )->allows( 'update', $board );
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
