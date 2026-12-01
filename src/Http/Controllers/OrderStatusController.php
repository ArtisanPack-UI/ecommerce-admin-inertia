<?php

/**
 * Order status panel controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\IncompatibleBoardSubstatusException;
use ArtisanPackUI\Ecommerce\Exceptions\InvalidOrderStatusTransitionException;
use ArtisanPackUI\Ecommerce\Exceptions\OrderNotCancellableException;
use ArtisanPackUI\Ecommerce\Exceptions\SubstatusTransitionRejectedException;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderCancellationService;
use ArtisanPackUI\Ecommerce\Services\OrderStatusMachine;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\Ecommerce\ValueObjects\OrderCancellationSummary;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\CancelOrderRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\UpdateOrderStatusRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\UpdateOrderSubstatusRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\StatusPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\StatusTransitions;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The status panel's writes (ecommerce-admin-livewire's `Orders\StatusPanel`):
 * move the order to another status, set its sub-status, and cancel it.
 *
 * Each redirects back to the order page, which reloads every panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderStatusController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Moves the order to another status through the status machine.
     *
     * @since 1.0.0
     *
     * @param  UpdateOrderStatusRequest  $request  The request.
     *
     * @throws ValidationException When the machine refuses the move.
     *
     * @return RedirectResponse
     */
    public function update( UpdateOrderStatusRequest $request ): RedirectResponse
    {
        $order  = $request->order();
        $target = (string) $request->validated( 'target_status' );
        $reason = trim( (string) $request->validated( 'reason' ) );

        try {
            app( OrderStatusMachine::class )->transition( $order, $target, $this->actorId(), '' === $reason ? null : $reason );
        } catch ( InvalidOrderStatusTransitionException $exception ) {
            throw ValidationException::withMessages( [ 'target_status' => $exception->getMessage() ] );
        }

        NavBadges::flush();
        Toasts::success( __( 'Order moved to :status.', [ 'status' => StatusTransitions::label( $target ) ] ) );

        return back( 303 );
    }

    /**
     * Sets the order's sub-status.
     *
     * @since 1.0.0
     *
     * @param  UpdateOrderSubstatusRequest  $request  The request.
     *
     * @throws ValidationException When the sub-status doesn't fit or the engine refuses it.
     *
     * @return RedirectResponse
     */
    public function substatus( UpdateOrderSubstatusRequest $request ): RedirectResponse
    {
        $order     = $request->order();
        $substatus = OrderSubstatus::query()->findOrFail( (int) $request->validated( 'substatus_id' ) );

        if ( (string) $substatus->system_status !== (string) $order->system_status ) {
            throw ValidationException::withMessages( [ 'substatus_id' => StatusTransitions::substatusMismatch( $substatus, $order ) ] );
        }

        try {
            app( OrderStatusMachine::class )->setSubstatus( $order, $substatus, $this->actorId() );
        } catch ( IncompatibleBoardSubstatusException | SubstatusTransitionRejectedException $exception ) {
            throw ValidationException::withMessages( [ 'substatus_id' => $exception->getMessage() ] );
        }

        Toasts::success( __( 'Sub-status set to ":substatus".', [ 'substatus' => $substatus->label ] ) );

        return back( 303 );
    }

    /**
     * Cancels the order, once per action token.
     *
     * @since 1.0.0
     *
     * @param  CancelOrderRequest  $request  The request.
     *
     * @throws ValidationException When the order can't be canceled.
     *
     * @return RedirectResponse
     */
    public function cancel( CancelOrderRequest $request ): RedirectResponse
    {
        $order  = $request->order();
        $reason = (string) $request->validated( 'reason' );

        try {
            $summary = ActionGuard::run(
                (string) $request->validated( 'token' ),
                StatusPanelPresenter::TOKEN_CONTEXT,
                'cancel',
                fn (): OrderCancellationSummary => app( OrderCancellationService::class )->cancel( $order, $reason, $this->actorId() ),
                $order,
            );
        } catch ( OrderNotCancellableException | InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'reason' => $exception->getMessage() ] );
        }

        if ( ! $summary instanceof OrderCancellationSummary ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success(
            __( 'Order #:number canceled.', [ 'number' => $order->order_number ] ),
            $summary->refundOwed()
                ? __( ':amount is still owed to the customer. Issue it from Refunds.', [ 'amount' => MoneyFormatter::format( $summary->refundOwedAmount, $summary->currency ) ] )
                : null,
        );

        return back( 303 );
    }
}
