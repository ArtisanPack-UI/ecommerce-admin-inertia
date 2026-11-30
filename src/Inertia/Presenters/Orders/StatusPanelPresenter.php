<?php

/**
 * Order status panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderCancellationService;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\StatusTransitions;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the status panel's props (ecommerce-admin-livewire's
 * `Orders\StatusPanel`): the badges, the statuses the order may move to with
 * the board warnings each would raise, the sub-statuses, and the cancel
 * summary and its action token.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class StatusPanelPresenter
{
    /**
     * The action-token context of the order page's writes.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'orders.show';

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
        $order->load( [ 'substatus', 'boardAssignments' => static fn ( $query ) => $query->whereNull( 'removed_at' )->with( [ 'board', 'substatus' ] ) ] );

        $gate        = Gate::forUser( $user );
        $canUpdate   = $gate->allows( 'update', $order );
        $canCancel   = $gate->allows( 'cancel', $order );
        $assessment  = $canCancel ? app( OrderCancellationService::class )->assess( $order ) : null;
        $cancellable = $canCancel && null !== $assessment && $assessment->cancellable;
        $substatuses = OrderSubstatus::query()->orderBy( 'system_status' )->orderBy( 'position' )->orderBy( 'id' )->get();
        $options     = $canUpdate ? StatusTransitions::options( $order ) : [];
        $warnings    = [];

        foreach ( $options as $option ) {
            $warnings[ $option['value'] ] = StatusTransitions::boardWarnings( $order, $option['value'] );
        }

        return [
            'badges'            => self::badges( $order ),
            'canUpdate'         => $canUpdate,
            'canCancel'         => $cancellable,
            'statusOptions'     => $options,
            'targetWarnings'    => (object) $warnings,
            'terminalMessage'   => $canUpdate && [] === $options
                ? __( 'This order is :status and cannot move to another status.', [ 'status' => StatusTransitions::label( (string) $order->system_status ) ] )
                : null,
            'substatusOptions'  => $canUpdate ? StatusTransitions::substatusOptions( $order, $substatuses ) : [],
            'hasOtherSubstatus' => $substatuses->contains( static fn ( OrderSubstatus $substatus ): bool => (string) $substatus->system_status !== (string) $order->system_status ),
            'substatusWarning'  => null !== $order->substatus && (string) $order->substatus->system_status !== (string) $order->system_status
                ? StatusTransitions::substatusMismatch( $order->substatus, $order )
                : null,
            'boardWarnings'     => StatusTransitions::boardWarnings( $order, (string) $order->system_status ),
            'cancellation'      => $cancellable ? [
                'title' => __( 'Cancel order #:number?', [ 'number' => $order->order_number ] ),
                ...StatusTransitions::presentCancellation( $assessment ),
            ] : null,
            'cancelToken'       => $cancellable ? ActionGuard::issue( self::TOKEN_CONTEXT, 'cancel', $order ) : null,
            'urls'              => [
                'status'    => AdminRoutes::url( 'orders.status.update', [ 'order' => $order->getKey() ] ),
                'substatus' => AdminRoutes::url( 'orders.substatus.update', [ 'order' => $order->getKey() ] ),
                'cancel'    => AdminRoutes::url( 'orders.cancel', [ 'order' => $order->getKey() ] ),
            ],
        ];
    }

    /**
     * The order's status badges: status, sub-status, payment and fulfillment.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its sub-status.
     *
     * @return array{system: array<string, mixed>|null, substatus: array<string, mixed>|null, payment: array<string, mixed>|null, fulfillment: array<string, mixed>|null}
     */
    public static function badges( Order $order ): array
    {
        return [
            'system'      => StatusBadgePresenter::present( 'system', (string) $order->system_status ),
            'substatus'   => StatusBadgePresenter::substatus( $order->substatus ),
            'payment'     => StatusBadgePresenter::present( 'payment', (string) $order->payment_status ),
            'fulfillment' => StatusBadgePresenter::present( 'fulfillment', (string) $order->fulfillment_status ),
        ];
    }
}
