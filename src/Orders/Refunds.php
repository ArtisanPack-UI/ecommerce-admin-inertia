<?php

/**
 * Order refunds for the refunds panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Orders;

use ArtisanPackUI\Ecommerce\Contracts\PaymentGateway;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderTimelineEntry;
use ArtisanPackUI\Ecommerce\Models\Refund;
use ArtisanPackUI\Ecommerce\Models\RefundItem;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What can still be refunded on an order and how a requested refund turns
 * into engine lines, as ecommerce-admin-livewire's `Orders\RefundsPanel`
 * works it out.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Refunds
{
    /**
     * How a refund is entered: per item, or as one amount.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const MODES = [ 'items', 'amount' ];

    /**
     * How much can still be refunded: the paid total less refunds, and less
     * refunds still pending.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return int Minor units.
     */
    public static function refundable( Order $order ): int
    {
        if ( ! in_array( (string) $order->payment_status, [ 'paid', 'partially_refunded' ], true ) ) {
            return 0;
        }

        $pending = (int) Refund::query()->where( 'order_id', $order->id )->where( 'status', Refund::STATUS_PENDING )->sum( 'amount' );

        return max( 0, (int) $order->total_amount - (int) $order->total_refunded_amount - $pending );
    }

    /**
     * The amount refunded on each item, counting pending and completed refunds.
     *
     * @since 1.0.0
     *
     * @param  Collection<int, \ArtisanPackUI\Ecommerce\Models\OrderItem>  $items  The items.
     *
     * @return array<int, int>
     */
    public static function refundedAmounts( Collection $items ): array
    {
        return self::refundedSums( $items, 'amount' );
    }

    /**
     * The units refunded on each item, counting pending and completed refunds.
     *
     * @since 1.0.0
     *
     * @param  Collection<int, \ArtisanPackUI\Ecommerce\Models\OrderItem>  $items  The items.
     *
     * @return array<int, int>
     */
    public static function refundedUnits( Collection $items ): array
    {
        return self::refundedSums( $items, 'quantity' );
    }

    /**
     * The order's payment gateway, or null when it has none or it isn't installed.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return PaymentGateway|null
     */
    public static function gateway( Order $order ): ?PaymentGateway
    {
        $key = (string) ( $order->payment_gateway_key ?? '' );

        if ( '' === $key ) {
            return null;
        }

        try {
            $registry = app( PaymentGatewayRegistry::class );

            return $registry->has( $key ) ? $registry->get( $key ) : null;
        } catch ( Throwable ) {
            return null;
        }
    }

    /**
     * Whether the order's gateway can refund part of an order.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return bool
     */
    public static function supportsPartial( Order $order ): bool
    {
        return (bool) self::gateway( $order )?->supportsPartialRefunds();
    }

    /**
     * Why the order can't be refunded here, or null when it can.
     *
     * @since 1.0.0
     *
     * @param  Order                $order    The order.
     * @param  PaymentGateway|null  $gateway  Its gateway.
     *
     * @return string|null
     */
    public static function gatewayProblem( Order $order, ?PaymentGateway $gateway ): ?string
    {
        $key = (string) ( $order->payment_gateway_key ?? '' );

        return match ( true ) {
            '' === $key                   => __( 'This order has no payment gateway, so it cannot be refunded here.' ),
            null === $gateway             => __( 'The payment gateway ":gateway" is not installed, so this order cannot be refunded here.', [ 'gateway' => $key ] ),
            ! $gateway->supportsRefunds() => __( ':gateway does not support refunds.', [ 'gateway' => $gateway->label() ] ),
            default                       => null,
        };
    }

    /**
     * The gateway's error for each failed refund, keyed by refund id.
     *
     * @since 1.0.0
     *
     * @param  Order                         $order    The order.
     * @param  Collection<int, Refund>  $refunds  Its refunds.
     *
     * @return array<int, string>
     */
    public static function failureMessages( Order $order, Collection $refunds ): array
    {
        if ( ! $refunds->contains( static fn ( Refund $refund ): bool => Refund::STATUS_FAILED === $refund->status ) ) {
            return [];
        }

        $messages = [];

        $entries = OrderTimelineEntry::query()
            ->where( 'order_id', $order->id )
            ->where( 'event_type', 'refund.failed' )
            ->orderBy( 'id' )
            ->get( [ 'id', 'payload' ] );

        foreach ( $entries as $entry ) {
            $payload = (array) $entry->payload;
            $error   = $payload['error'] ?? null;

            if ( isset( $payload['refund_id'] ) && is_string( $error ) && '' !== $error ) {
                $messages[ (int) $payload['refund_id'] ] = $error;
            }
        }

        return $messages;
    }

    /**
     * Validates a requested refund and turns it into the engine's lines.
     *
     * In `amount` mode the amount is spread over the items in order, each up
     * to what is left on it. In `items` mode each line takes a quantity, an
     * amount and a restock flag. Errors use the request's field names
     * (`mode`, `amount`, `reason`, `lines`, `lines.{id}.quantity`,
     * `lines.{id}.amount`) and `refund` for the refund as a whole.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order    The order.
     * @param  PaymentGateway        $gateway  Its gateway.
     * @param  array<string, mixed>  $input    `mode`, `amount`, `lines`, `reason`.
     *
     * @throws ValidationException When the refund isn't valid.
     *
     * @return array<int, array{order_item_id: int, quantity: int, amount: int, restock: bool}>
     */
    public static function validatedLines( Order $order, PaymentGateway $gateway, array $input ): array
    {
        $refundable      = self::refundable( $order );
        $items           = $order->items()->orderBy( 'id' )->get()->keyBy( 'id' );
        $refunded        = self::refundedUnits( $items );
        $refundedAmounts = self::refundedAmounts( $items );
        $money           = static fn ( int $amount ): string => MoneyFormatter::format( $amount, (string) $order->currency );
        $mode            = $input['mode'] ?? null;

        // Only lines keyed by an item id exactly as written (`1`, not `01` or
        // `1 `) are kept: the rules below are per id, so a look-alike key
        // would otherwise skip them and still cast to a real item.
        if ( isset( $input['lines'] ) && is_array( $input['lines'] ) ) {
            $input['lines'] = array_filter(
                $input['lines'],
                static fn ( mixed $line, int|string $id ): bool => (string) (int) $id === (string) $id && $items->has( (int) $id ),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        $rules = [
            'mode'   => [ 'required', Rule::in( self::MODES ) ],
            'reason' => [ 'nullable', 'string', 'max:255' ],
        ];

        if ( 'amount' === $mode ) {
            $rules['amount'] = [ 'required', 'integer', 'min:1', 'max:' . $refundable ];
        } else {
            $rules['lines'] = [ 'required', 'array' ];

            foreach ( $items as $id => $item ) {
                $remaining = max( 0, (int) $item->quantity - ( $refunded[ $id ] ?? 0 ) );

                $rules[ 'lines.' . $id . '.quantity' ] = [ 'nullable', 'integer', 'min:0', 'max:' . $remaining ];
                $rules[ 'lines.' . $id . '.amount' ]   = [ 'nullable', 'integer', 'min:0', 'max:' . min( $refundable, max( 0, (int) $item->total_amount - ( $refundedAmounts[ $id ] ?? 0 ) ) ) ];
                $rules[ 'lines.' . $id . '.restock' ]  = [ 'boolean' ];
            }
        }

        $data = Validator::make(
            $input,
            $rules,
            [
                'amount.max'           => __( 'At most :amount can still be refunded.', [ 'amount' => $money( $refundable ) ] ),
                'lines.*.quantity.max' => __( 'Only :max of this item can still be refunded.' ),
                'lines.*.amount.max'   => __( 'That is more than is left to refund on this item.' ),
            ],
            [
                'amount'           => __( 'amount' ),
                'reason'           => __( 'reason' ),
                'lines.*.quantity' => __( 'quantity' ),
                'lines.*.amount'   => __( 'amount' ),
            ],
        )->validate();

        if ( 'amount' === $mode ) {
            if ( $items->isEmpty() ) {
                throw ValidationException::withMessages( [ 'amount' => __( 'This order has no items to refund against.' ) ] );
            }

            // The engine caps each line at what is left on it, so the amount
            // is spread over the lines in order, each up to its remainder.
            $left  = (int) $data['amount'];
            $lines = [];

            foreach ( $items as $id => $item ) {
                $remaining = max( 0, (int) $item->total_amount - ( $refundedAmounts[ $id ] ?? 0 ) );
                $share     = min( $left, $remaining );

                if ( $share > 0 ) {
                    $lines[] = [ 'order_item_id' => (int) $id, 'quantity' => 0, 'amount' => $share, 'restock' => false ];
                    $left -= $share;
                }

                if ( 0 === $left ) {
                    break;
                }
            }

            if ( $left > 0 ) {
                throw ValidationException::withMessages( [ 'amount' => __( 'Only :amount can be refunded against the order\'s lines.', [ 'amount' => $money( (int) $data['amount'] - $left ) ] ) ] );
            }
        } else {
            $lines = [];

            foreach ( (array) ( $input['lines'] ?? [] ) as $id => $line ) {
                if ( ! $items->has( (int) $id ) || ! is_array( $line ) ) {
                    continue;
                }

                $quantity = (int) ( $line['quantity'] ?? 0 );
                $amount   = (int) ( $line['amount'] ?? 0 );

                if ( 0 === $amount ) {
                    if ( $quantity > 0 ) {
                        throw ValidationException::withMessages( [ 'lines.' . $id . '.amount' => __( 'Enter the amount to refund for these units.' ) ] );
                    }

                    continue;
                }

                $lines[] = [
                    'order_item_id' => (int) $id,
                    'quantity'      => $quantity,
                    'amount'        => $amount,
                    'restock'       => $quantity > 0 && filter_var( $line['restock'] ?? false, FILTER_VALIDATE_BOOLEAN ),
                ];
            }

            if ( [] === $lines ) {
                throw ValidationException::withMessages( [ 'lines' => __( 'Choose at least one item and amount to refund.' ) ] );
            }
        }

        $total = array_sum( array_column( $lines, 'amount' ) );

        if ( $total > $refundable ) {
            throw ValidationException::withMessages( [ 'refund' => __( 'The refund comes to :total, but only :amount can still be refunded.', [ 'total' => $money( $total ), 'amount' => $money( $refundable ) ] ) ] );
        }

        if ( ! $gateway->supportsPartialRefunds() && $total !== $refundable ) {
            throw ValidationException::withMessages( [ 'refund' => __( ':gateway can only refund the full remaining balance of :amount.', [ 'gateway' => $gateway->label(), 'amount' => $money( $refundable ) ] ) ] );
        }

        return $lines;
    }

    /**
     * A column's sum per item over refunds that count.
     *
     * @since 1.0.0
     *
     * @param  Collection<int, \ArtisanPackUI\Ecommerce\Models\OrderItem>  $items   The items.
     * @param  string                                                       $column  `amount` or `quantity`.
     *
     * @return array<int, int>
     */
    private static function refundedSums( Collection $items, string $column ): array
    {
        return RefundItem::query()
            ->whereIn( 'order_item_id', $items->modelKeys() )
            ->whereHas( 'refund', static fn ( $query ) => $query->counting() )
            ->selectRaw( 'order_item_id, COALESCE(SUM(' . $column . '), 0) AS refunded' )
            ->groupBy( 'order_item_id' )
            ->pluck( 'refunded', 'order_item_id' )
            ->map( static fn ( mixed $value ): int => (int) $value )
            ->all();
    }
}
