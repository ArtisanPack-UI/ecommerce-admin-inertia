<?php

/**
 * Order fulfillment panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Services\ShipmentService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Orders\Fulfillment;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use ArtisanPackUI\EcommerceAdminInertia\Support\ShippingMethods;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * Builds the fulfillment panel's props (ecommerce-admin-livewire's
 * `Orders\FulfillmentPanel`): the shipments, what is left to ship, the
 * create-shipment form's options and starting values, and the action tokens.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class FulfillmentPanelPresenter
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
        $order->load( 'items' );

        $canUpdate  = Gate::forUser( $user )->allows( 'update', $order );
        $shipments  = Shipment::query()->where( 'order_id', $order->id )->with( 'items' )->orderBy( 'id' )->get();
        $remaining  = app( ShipmentService::class )->remainingQuantities( $order );
        $unshipable = Fulfillment::unshippableReason( $order );
        $providers  = Fulfillment::labelProviders();
        $names      = $order->items->mapWithKeys( static fn ( $item ): array => [ (int) $item->id => OrderItems::name( $item ) ] )->all();
        $canShip    = $canUpdate && null === $unshipable && array_sum( $remaining ) > 0;
        $orderKey   = [ 'order' => $order->getKey() ];

        return [
            'badge'             => StatusBadgePresenter::present( 'fulfillment', (string) $order->fulfillment_status ),
            'unshippableReason' => $unshipable,
            'notice'            => null !== $unshipable ? null : match ( true ) {
                [] === $remaining             => __( 'Nothing on this order needs shipping.' ),
                0 === array_sum( $remaining ) => __( 'Every item has shipped.' ),
                default                       => null,
            },
            'canShip'           => $canShip,
            'canUpdate'         => $canUpdate,
            'shipments'         => $shipments->map( static fn ( Shipment $shipment ): array => self::shipment( $shipment, $names, $orderKey, $canUpdate && [] !== $providers ) )->all(),
            'remaining'         => array_map(
                static fn ( int $itemId, int $left ): array => [ 'itemId' => $itemId, 'name' => $names[ $itemId ] ?? __( 'Item #:id', [ 'id' => $itemId ] ), 'left' => $left ],
                array_keys( $remaining ),
                array_values( $remaining ),
            ),
            'methodOptions'     => array_map( static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'] ], ShippingMethods::options( $order->shipping_method_key ) ),
            'defaultMethod'     => (string) ( $order->shipping_method_key ?? '' ),
            'statusOptions'     => array_map( static fn ( string $status ): array => [ 'value' => $status, 'label' => StatusPresenter::present( 'shipment', $status )['label'] ], Shipment::STATUSES ),
            'labelProviders'    => array_map( static fn ( string $key, string $label ): array => [ 'value' => $key, 'label' => $label ], array_keys( $providers ), array_values( $providers ) ),
            'shipmentToken'     => $canShip ? ActionGuard::issue( StatusPanelPresenter::TOKEN_CONTEXT, 'shipment', $order ) : null,
            'urls'              => [
                'store' => AdminRoutes::url( 'orders.shipments.store', $orderKey ),
            ],
        ];
    }

    /**
     * One shipment.
     *
     * @since 1.0.0
     *
     * @param  Shipment               $shipment   The shipment, with its items.
     * @param  array<int, string>     $names      Item names by id.
     * @param  array<string, mixed>   $orderKey   The order route parameter.
     * @param  bool                   $canLabel   Whether labels can be bought.
     *
     * @return array<string, mixed>
     */
    private static function shipment( Shipment $shipment, array $names, array $orderKey, bool $canLabel ): array
    {
        $url       = (string) ( $shipment->tracking_url ?? '' );
        $carrier   = implode( ' · ', array_filter( [ (string) $shipment->carrier, (string) $shipment->service ], static fn ( string $part ): bool => '' !== trim( $part ) ) );
        $needLabel = $canLabel && null === $shipment->label_id;

        return [
            'id'               => (int) $shipment->id,
            'name'             => __( 'Shipment #:id', [ 'id' => $shipment->id ] ),
            'badge'            => StatusBadgePresenter::present( 'shipment', (string) $shipment->status ),
            'status'           => (string) $shipment->status,
            'labelPrinted'     => null !== $shipment->label_id,
            'carrier'          => '' === $carrier ? null : $carrier,
            'trackingNumber'   => '' === (string) ( $shipment->tracking_number ?? '' ) ? null : (string) $shipment->tracking_number,
            'trackingUrl'      => 1 === preg_match( '#^https?://#i', $url ) ? $url : null,
            'trackingUrlValue' => '' === $url ? null : $url,
            'shipped'          => null === $shipment->shipped_at ? null : LocalizedDate::format( $shipment->shipped_at ),
            'delivered'        => null === $shipment->delivered_at ? null : LocalizedDate::format( $shipment->delivered_at ),
            'items'            => $shipment->items->map( static fn ( $line ): string => __( ':item × :quantity', [
                'item'     => $names[ (int) $line->order_item_id ] ?? __( 'Item #:id', [ 'id' => $line->order_item_id ] ),
                'quantity' => $line->quantity,
            ] ) )->values()->all(),
            'labelToken'     => $needLabel ? ActionGuard::issue( StatusPanelPresenter::TOKEN_CONTEXT, 'label', $shipment ) : null,
            'urls'           => [
                'tracking' => AdminRoutes::url( 'orders.shipments.tracking', $orderKey + [ 'shipment' => $shipment->id ] ),
                'label'    => AdminRoutes::url( 'orders.shipments.label', $orderKey + [ 'shipment' => $shipment->id ] ),
            ],
        ];
    }
}
