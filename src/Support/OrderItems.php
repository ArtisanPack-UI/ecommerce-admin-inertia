<?php

/**
 * Order item and customer helpers.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;

/**
 * How the order screens name items, their options and the customer.
 *
 * Items are read from their product snapshot, so an item keeps its name
 * after the product changes or is deleted.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class OrderItems
{
    /**
     * An item's name from its snapshot, or "Item #id".
     *
     * @since 1.0.0
     *
     * @param  OrderItem  $item  The item.
     *
     * @return string
     */
    public static function name( OrderItem $item ): string
    {
        $name = data_get( $item->product_snapshot, 'name' );

        return is_string( $name ) && '' !== $name ? $name : __( 'Item #:id', [ 'id' => $item->id ] );
    }

    /**
     * An item's options as "Label: value" lines.
     *
     * @since 1.0.0
     *
     * @param  OrderItem  $item  The item.
     *
     * @return array<int, string>
     */
    public static function options( OrderItem $item ): array
    {
        $options = [];

        foreach ( (array) data_get( $item->product_snapshot, 'options', [] ) as $label => $value ) {
            if ( is_array( $value ) && isset( $value['label'], $value['value'] ) && is_scalar( $value['label'] ) ) {
                $options[] = $value['label'] . ': ' . ( is_scalar( $value['value'] ) ? $value['value'] : '' );
            } elseif ( is_scalar( $value ) && 'variant_id' !== $label ) {
                $options[] = is_string( $label ) ? $label . ': ' . $value : (string) $value;
            }
        }

        return $options;
    }

    /**
     * The customer's full name, or null for a guest or a nameless customer.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string|null
     */
    public static function customerName( Order $order ): ?string
    {
        $name = trim( ( $order->customer?->first_name ?? '' ) . ' ' . ( $order->customer?->last_name ?? '' ) );

        return '' === $name ? null : $name;
    }

    /**
     * Whether two addresses hold the same non-blank parts, in any order.
     *
     * @since 1.0.0
     *
     * @param  mixed  $billing   The billing address.
     * @param  mixed  $shipping  The shipping address.
     *
     * @return bool False when the shipping address is empty.
     */
    public static function sameAddress( mixed $billing, mixed $shipping ): bool
    {
        $normalize = static function ( mixed $address ): array {
            $parts = array_filter(
                is_array( $address ) ? $address : [],
                static fn ( mixed $value ): bool => is_scalar( $value ) && '' !== trim( (string) $value ),
            );

            $parts = array_map( static fn ( mixed $value ): string => trim( (string) $value ), $parts );
            ksort( $parts );

            return $parts;
        };

        $shippingParts = $normalize( $shipping );

        return [] !== $shippingParts && $normalize( $billing ) === $shippingParts;
    }

    /**
     * The order's items' names, keyed by item id, including items an edit
     * snapshot remembers.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order     The order, with its items.
     * @param  array<string, mixed>  $snapshot  A pre-edit snapshot.
     *
     * @return array<int, string>
     */
    public static function names( Order $order, array $snapshot = [] ): array
    {
        $names = [];

        foreach ( (array) ( $snapshot['items'] ?? [] ) as $id => $item ) {
            $name = data_get( $item, 'product_snapshot.name' );

            if ( is_string( $name ) && '' !== $name ) {
                $names[ (int) $id ] = $name;
            }
        }

        foreach ( $order->items as $item ) {
            $names[ (int) $item->id ] = self::name( $item );
        }

        return $names;
    }
}
