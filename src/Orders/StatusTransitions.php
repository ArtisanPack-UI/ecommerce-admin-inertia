<?php

/**
 * Order status transitions for the status panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Orders;

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderStatusMachine;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\Ecommerce\ValueObjects\OrderCancellationSummary;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Which statuses an order may move to, what a move would break, and what a
 * cancel would do, as ecommerce-admin-livewire's `Orders\StatusPanel` works
 * them out.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class StatusTransitions
{
    /**
     * The statuses the order may move to by hand.
     *
     * Cancel and failed are never offered (cancel has its own flow), and
     * refunded only to record a refund the payment already shows, for a user
     * who may refund.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<int, string>
     */
    public static function targets( Order $order ): array
    {
        $canMarkRefunded = 'refunded' === (string) $order->payment_status && Gate::forUser( auth()->user() )->allows( 'refund', $order );

        return array_values( array_filter(
            OrderStatusMachine::ALLOWED_TRANSITIONS[ (string) $order->system_status ] ?? [],
            static fn ( string $status ): bool => ! in_array( $status, [ 'cancelled', 'failed' ], true )
                && ( 'refunded' !== $status || $canMarkRefunded ),
        ) );
    }

    /**
     * The target statuses as options.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function options( Order $order ): array
    {
        return array_map(
            static fn ( string $status ): array => [ 'value' => $status, 'label' => self::label( $status ) ],
            self::targets( $order ),
        );
    }

    /**
     * The sub-statuses as options: the order status's first, then the
     * others disabled, named with their status.
     *
     * @since 1.0.0
     *
     * @param  Order                             $order        The order.
     * @param  Collection<int, OrderSubstatus>  $substatuses  Every sub-status, in order.
     *
     * @return array<int, array{value: string, label: string, disabled: bool}>
     */
    public static function substatusOptions( Order $order, Collection $substatuses ): array
    {
        $own    = [];
        $others = [];

        foreach ( $substatuses as $substatus ) {
            if ( (string) $substatus->system_status === (string) $order->system_status ) {
                $own[] = [ 'value' => (string) $substatus->id, 'label' => (string) $substatus->label, 'disabled' => false ];

                continue;
            }

            $others[] = [
                'value'    => (string) $substatus->id,
                'label'    => __( ':substatus (:status)', [ 'substatus' => $substatus->label, 'status' => self::label( (string) $substatus->system_status ) ] ),
                'disabled' => true,
            ];
        }

        return [ ...$own, ...$others ];
    }

    /**
     * The boards whose column a status would not fit.
     *
     * @since 1.0.0
     *
     * @param  Order   $order   The order, with its active board assignments.
     * @param  string  $status  The status to check.
     *
     * @return array<int, string>
     */
    public static function boardWarnings( Order $order, string $status ): array
    {
        $machine  = app( OrderStatusMachine::class );
        $proposed = ( clone $order )->forceFill( [ 'system_status' => $status ] );
        $warnings = [];

        foreach ( $order->boardAssignments as $assignment ) {
            $substatus = $assignment->substatus;

            if ( null === $substatus || $machine->isBoardAssignmentCompatible( $proposed, $substatus ) ) {
                continue;
            }

            $warnings[] = __( 'On ":board" the order sits in ":substatus", which belongs to :belongs. A :status order cannot stay there; move its card on the board.', [
                'board'     => $assignment->board?->name ?? __( 'Deleted board' ),
                'substatus' => $substatus->label,
                'belongs'   => self::label( (string) $substatus->system_status ),
                'status'    => self::label( $status ),
            ] );
        }

        return $warnings;
    }

    /**
     * Why a sub-status doesn't fit the order's status.
     *
     * @since 1.0.0
     *
     * @param  OrderSubstatus  $substatus  The sub-status.
     * @param  Order           $order      The order.
     *
     * @return string
     */
    public static function substatusMismatch( OrderSubstatus $substatus, Order $order ): string
    {
        return __( '":substatus" belongs to :belongs, but the order is :status. Pick one of the :status sub-statuses, or move the order to :belongs first.', [
            'substatus' => $substatus->label,
            'belongs'   => self::label( (string) $substatus->system_status ),
            'status'    => self::label( (string) $order->system_status ),
        ] );
    }

    /**
     * What a cancel would do, for the confirmation dialog.
     *
     * @since 1.0.0
     *
     * @param  OrderCancellationSummary  $summary  The engine's assessment.
     *
     * @return array{reservations: array<int, array{label: string, quantity: int}>, units: int, voidsPayment: bool, refundOwed: string|null}
     */
    public static function presentCancellation( OrderCancellationSummary $summary ): array
    {
        $items = InventoryItem::query()
            ->with( 'stockable' )
            ->findMany( array_column( $summary->reservations, 'inventory_item_id' ) )
            ->keyBy( 'id' );

        $reservations = array_map( static function ( array $reservation ) use ( $items ): array {
            $stockable = $items->get( $reservation['inventory_item_id'] )?->stockable;
            $name      = $stockable?->name ?? null;
            $sku       = $stockable?->sku ?? null;

            return [
                'label'    => match ( true ) {
                    is_string( $name ) && '' !== $name && is_string( $sku ) && '' !== $sku => $name . ' (' . $sku . ')',
                    is_string( $name ) && '' !== $name                                     => $name,
                    is_string( $sku ) && '' !== $sku                                       => $sku,
                    default                                                                => __( 'Inventory item #:id', [ 'id' => $reservation['inventory_item_id'] ] ),
                },
                'quantity' => (int) $reservation['quantity'],
            ];
        }, $summary->reservations );

        return [
            'reservations' => array_values( $reservations ),
            'units'        => $summary->reservedUnits(),
            'voidsPayment' => $summary->voidsPayment,
            'refundOwed'   => $summary->refundOwed() ? MoneyFormatter::format( $summary->refundOwedAmount, $summary->currency ) : null,
        ];
    }

    /**
     * A system status's label.
     *
     * @since 1.0.0
     *
     * @param  string  $status  The status.
     *
     * @return string
     */
    public static function label( string $status ): string
    {
        return StatusPresenter::present( 'system', $status )['label'];
    }
}
