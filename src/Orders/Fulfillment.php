<?php

/**
 * Order fulfillment for the fulfillment panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Registries\ShippingLabelProviderRegistry;
use ArtisanPackUI\Ecommerce\Services\ShipmentService;
use Illuminate\Support\Str;
use Throwable;

/**
 * Whether an order can ship and which label providers are installed, as
 * ecommerce-admin-livewire's `Orders\FulfillmentPanel` works it out.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Fulfillment
{
    /**
     * Why the order can't ship, or null when it can.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string|null
     */
    public static function unshippableReason( Order $order ): ?string
    {
        $status = (string) $order->system_status;

        $reason = match ( $status ) {
            'cancelled' => __( 'This order was canceled, so nothing more can ship.' ),
            'refunded'  => __( 'This order was refunded, so nothing more can ship.' ),
            'failed'    => __( 'This order\'s payment failed, so it cannot ship.' ),
            default     => in_array( $status, ShipmentService::UNSHIPPABLE_STATUSES, true )
                ? __( 'This order cannot ship in its current status.' )
                : null,
        };

        if ( null !== $reason || in_array( $status, ShipmentService::SHIPPABLE_STATUSES, true ) || (bool) config( 'artisanpack.ecommerce.fulfillment.allow_unpaid_shipments', false ) ) {
            return $reason;
        }

        return 'pending' === $status
            ? __( 'This order hasn’t been paid yet, so it can’t ship.' )
            : __( 'This order cannot ship in its current status.' );
    }

    /**
     * A shipment on the order, or null.
     *
     * @since 1.0.0
     *
     * @param  Order  $order       The order.
     * @param  int    $shipmentId  The shipment id.
     *
     * @return Shipment|null
     */
    public static function shipment( Order $order, int $shipmentId ): ?Shipment
    {
        return Shipment::query()->where( 'order_id', $order->id )->find( $shipmentId );
    }

    /**
     * The installed label providers, key => label.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function labelProviders(): array
    {
        try {
            $keys = app( ShippingLabelProviderRegistry::class )->keys();
        } catch ( Throwable ) {
            return [];
        }

        return array_combine( $keys, array_map( static fn ( string $key ): string => Str::headline( $key ), $keys ) ) ?: [];
    }
}
