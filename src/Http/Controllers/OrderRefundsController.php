<?php

/**
 * Order refunds panel controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\RefundNotAllowedException;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Services\RefundService;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders\StoreRefundRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\StatusPanelPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\Refunds;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Issues a refund from the refunds panel (ecommerce-admin-livewire's
 * `Orders\RefundsPanel`). Needs `refund` on the order.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderRefundsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * Refunds the order, once per action token.
     *
     * The refund's total must equal `expected_total`, the total the dialog
     * showed, so a change made elsewhere meanwhile is never refunded unseen.
     *
     * @since 1.0.0
     *
     * @param  StoreRefundRequest  $request  The request.
     *
     * @throws ValidationException When the refund isn't valid or the engine refuses it.
     *
     * @return RedirectResponse
     */
    public function store( StoreRefundRequest $request ): RedirectResponse
    {
        $order   = $request->order();
        $gateway = Refunds::gateway( $order );

        if ( null === $gateway || ! $gateway->supportsRefunds() ) {
            throw ValidationException::withMessages( [ 'refund' => Refunds::gatewayProblem( $order, $gateway ) ?? __( 'This order cannot be refunded.' ) ] );
        }

        $lines = Refunds::validatedLines( $order, $gateway, $request->only( [ 'mode', 'amount', 'lines', 'reason' ] ) );

        if ( array_sum( array_column( $lines, 'amount' ) ) !== (int) $request->validated( 'expected_total' ) ) {
            throw ValidationException::withMessages( [ 'refund' => __( 'The amount changed. Check it and confirm again.' ) ] );
        }

        $reason = trim( (string) $request->input( 'reason' ) );

        try {
            $refund = ActionGuard::run(
                (string) $request->validated( 'token' ),
                StatusPanelPresenter::TOKEN_CONTEXT,
                'refund',
                fn (): Refund => app( RefundService::class )->issue( $order, $lines, $this->actorId(), '' === $reason ? null : $reason ),
                $order,
            );
        } catch ( RefundNotAllowedException | InvalidArgumentException $exception ) {
            throw ValidationException::withMessages( [ 'refund' => $exception->getMessage() ] );
        }

        if ( ! $refund instanceof Refund ) {
            return back( 303 );
        }

        NavBadges::flush();
        Toasts::success( __( 'Refunded :amount.', [ 'amount' => MoneyFormatter::format( (int) $refund->amount, (string) $refund->currency ) ] ) );

        return back( 303 );
    }
}
