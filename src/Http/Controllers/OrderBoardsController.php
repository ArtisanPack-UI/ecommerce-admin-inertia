<?php

/**
 * Order board assignments controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\IncompatibleBoardSubstatusException;
use ArtisanPackUI\Ecommerce\Exceptions\KanbanOperationException;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\Ecommerce\Services\KanbanRoutingService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\StoreOrderBoardRequest;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

/**
 * Puts an order on a kanban board and takes it off one, from the order
 * page's Boards card. Both need `kanbanCard.move` on the order.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderBoardsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Puts the order on a board through the routing service.
     *
     * @since 1.0.0
     *
     * @param  StoreOrderBoardRequest  $request  The request.
     *
     * @throws ValidationException When the board can't hold the order.
     *
     * @return RedirectResponse
     */
    public function store( StoreOrderBoardRequest $request ): RedirectResponse
    {
        $board = KanbanBoard::query()->findOrFail( (int) $request->validated( 'board_id' ) );

        try {
            app( KanbanRoutingService::class )->assign( $request->order(), $board, null, $this->actorId() );
        } catch ( KanbanOperationException | IncompatibleBoardSubstatusException $exception ) {
            throw ValidationException::withMessages( [ 'board_id' => $exception->getMessage() ] );
        }

        Toasts::success( __( 'Added to ":board".', [ 'board' => $board->name ] ) );

        return back( 303 );
    }

    /**
     * Takes the order off a board.
     *
     * @since 1.0.0
     *
     * @param  string  $order  The order id.
     * @param  string  $board  The board id.
     *
     * @return RedirectResponse
     */
    public function destroy( string $order, string $board ): RedirectResponse
    {
        $model = Order::query()->findOrFail( (int) $order );

        $this->authorizeEcommerce( 'view', $model );
        $this->authorizeEcommerceAbility( 'kanbanCard.move', $model );

        $boardModel = KanbanBoard::query()->find( (int) $board );
        $onBoard    = OrderBoardAssignment::query()->where( 'order_id', $model->id )->where( 'board_id', (int) $board )->whereNull( 'removed_at' )->exists();

        if ( null === $boardModel || ! $onBoard ) {
            Toasts::error( __( 'The order is not on that board.' ) );

            return back( 303 );
        }

        try {
            app( KanbanRoutingService::class )->remove( $model, $boardModel, $this->actorId() );
        } catch ( KanbanOperationException $exception ) {
            Toasts::error( __( 'The order could not be taken off ":board".', [ 'board' => $boardModel->name ] ), $exception->getMessage() );

            return back( 303 );
        }

        Toasts::success( __( 'Removed from ":board".', [ 'board' => $boardModel->name ] ) );

        return back( 303 );
    }
}
