<?php

/**
 * Order refunds panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\Refunds;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use ArtisanPackUI\EcommerceAdminInertia\Support\UserNames;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the refunds panel's props (ecommerce-admin-livewire's
 * `Orders\RefundsPanel`): the history, what is refundable, and each item's
 * remaining units and amount so the client can pre-fill a line's amount
 * as Livewire's `updatedLines()` did (see `refundLineAmount()` in
 * `@artisanpack-ui/ecommerce-admin-core`).
 *
 * `open` is true when the page was opened with `?action=refund` and a refund
 * can be made, so the dialog starts open.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class RefundsPanelPresenter
{
    /**
     * The panel's props.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  Authenticatable|null  $user   The current user.
     *
     * @return array<string, mixed>
     */
    public static function present( Order $order, ?Authenticatable $user ): array
    {
        $currency   = (string) $order->currency;
        $items      = $order->items()->orderBy( 'id' )->get();
        $refunds    = Refund::query()->where( 'order_id', $order->id )->with( 'items' )->orderByDesc( 'id' )->get();
        $gateway    = Refunds::gateway( $order );
        $mayRefund  = Gate::forUser( $user )->allows( 'refund', $order );
        $problem    = Refunds::gatewayProblem( $order, $gateway );
        $refundable = Refunds::refundable( $order );
        $canRefund  = $mayRefund && null === $problem && $refundable > 0;
        $partial    = null !== $gateway && Refunds::supportsPartial( $order );
        $issuers    = UserNames::for( $refunds->pluck( 'issued_by_user_id' )->all() );
        $names      = $items->mapWithKeys( static fn ( OrderItem $item ): array => [ (int) $item->id => OrderItems::name( $item ) ] )->all();
        $units      = Refunds::refundedUnits( $items );
        $amounts    = Refunds::refundedAmounts( $items );
        $failures   = Refunds::failureMessages( $order, $refunds );

        return [
            'currency'          => $currency,
            'refundable'        => MoneyPresenter::present( $refundable, $currency ),
            'canRefund'         => $canRefund,
            'refundProblem'     => $mayRefund ? $problem : null,
            'supportsPartial'   => $partial,
            'fullOnlyMessage'   => __( 'This order\'s payment gateway can only refund the full remaining balance, so partial refunds are not available.' ),
            'open'              => $canRefund && 'refund' === request()->query( 'action' ),
            'defaultMode'       => $partial ? 'items' : 'amount',
            'title'             => __( 'Refund order #:number', [ 'number' => $order->order_number ] ),
            'description'       => __( 'Up to :amount can be refunded.', [ 'amount' => MoneyFormatter::format( $refundable, $currency ) ] ) . ' ' . __( 'Amounts are in :currency.', [ 'currency' => $currency ] ),
            'fullBalanceLabel'  => __( 'Use the full remaining balance (:amount)', [ 'amount' => MoneyFormatter::format( $refundable, $currency ) ] ),
            'items'             => $items->map( static function ( OrderItem $item ) use ( $names, $units, $amounts ): array {
                $remaining = max( 0, (int) $item->quantity - ( $units[ (int) $item->id ] ?? 0 ) );

                return [
                    'id'              => (int) $item->id,
                    'name'            => $names[ (int) $item->id ],
                    'quantity'        => (int) $item->quantity,
                    'remainingUnits'  => $remaining,
                    'totalAmount'     => (int) $item->total_amount,
                    'remainingAmount' => max( 0, (int) $item->total_amount - ( $amounts[ (int) $item->id ] ?? 0 ) ),
                    'leftLabel'       => trans_choice( ':count of :total left to refund|:count of :total left to refund', $remaining, [ 'count' => $remaining, 'total' => (int) $item->quantity ] ),
                ];
            } )->values()->all(),
            'refunds'           => $refunds->map( static fn ( Refund $refund ): array => [
                'id'               => (int) $refund->id,
                'date'             => null === $refund->created_at ? null : [ 'iso' => $refund->created_at->toIso8601String(), 'label' => LocalizedDate::format( $refund->created_at ) ],
                'amount'           => MoneyPresenter::present( (int) $refund->amount, (string) $refund->currency ),
                'status'           => (string) $refund->status,
                'statusLabel'      => match ( $refund->status ) {
                    Refund::STATUS_PENDING => __( 'Pending' ),
                    Refund::STATUS_FAILED  => __( 'Failed' ),
                    default                => __( 'Refunded' ),
                },
                'statusColor'      => match ( $refund->status ) {
                    Refund::STATUS_PENDING => 'warning',
                    Refund::STATUS_FAILED  => 'error',
                    default                => 'success',
                },
                'reason'           => filled( $refund->reason ) ? (string) $refund->reason : null,
                'lines'            => $refund->items->map( static function ( $line ) use ( $names ): string {
                    if ( (int) $line->quantity <= 0 ) {
                        return __( 'Amount only' );
                    }

                    $label = __( ':item × :quantity', [ 'item' => $names[ (int) $line->order_item_id ] ?? __( 'Item #:id', [ 'id' => $line->order_item_id ] ), 'quantity' => $line->quantity ] );

                    return $line->restock ? $label . ' ' . __( '(restocked)' ) : $label;
                } )->values()->all(),
                'error'            => Refund::STATUS_FAILED === $refund->status && isset( $failures[ (int) $refund->id ] )
                    ? __( 'Gateway: :error', [ 'error' => $failures[ (int) $refund->id ] ] )
                    : null,
                'issuedBy'         => UserNames::label( null === $refund->issued_by_user_id ? null : (int) $refund->issued_by_user_id, $issuers ),
                'gatewayReference' => filled( $refund->gateway_reference ) ? (string) $refund->gateway_reference : null,
            ] )->values()->all(),
            'refundToken'       => $canRefund ? ActionGuard::issue( StatusPanelPresenter::TOKEN_CONTEXT, 'refund', $order ) : null,
            'urls'              => [
                'store' => AdminRoutes::url( 'orders.refunds.store', [ 'order' => $order->getKey() ] ),
            ],
        ];
    }
}
