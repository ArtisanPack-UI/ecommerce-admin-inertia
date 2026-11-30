<?php

/**
 * Order edits for the edit panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Orders;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Models\Shipment;
use ArtisanPackUI\Ecommerce\Services\ProductPriceResolver;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\Ecommerce\Support\TaxLabel;
use ArtisanPackUI\EcommerceAdminInertia\Support\ShippingMethods;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Turns an edit draft into the engine's edit, and describes edits, as
 * ecommerce-admin-livewire's `Orders\EditPanel` does.
 *
 * The React and Vue editors keep the draft on the client and send it whole
 * to the preview and apply routes:
 *
 * - `items`: `{ [itemId]: { quantity, remove, variant_id } }` for every item on the order;
 * - `new_items`: `[ { product_id, variant_id, quantity } ]`;
 * - `shipping` and `billing`: every field in {@see self::ADDRESS_FIELDS};
 * - `shipping_method`: a shipping method key, or empty.
 *
 * Prices of added and replaced lines always come from the server.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class OrderEdits
{
    /**
     * The address fields an edit can change.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const ADDRESS_FIELDS = [ 'first_name', 'last_name', 'company', 'phone', 'address1', 'address2', 'city', 'region', 'postal_code', 'country_code' ];

    /**
     * Why the order can't be edited at all, or null.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string|null
     */
    public static function blockedReason( Order $order ): ?string
    {
        if ( Shipment::query()->where( 'order_id', $order->id )->whereNotNull( 'label_id' )->exists() ) {
            return __( 'A shipping label has been printed for this order, so it can no longer be edited. Void the label first.' );
        }

        if ( in_array( (string) $order->system_status, [ 'cancelled', 'refunded', 'failed' ], true ) ) {
            return __( 'This order is :status and can no longer be edited.', [ 'status' => StatusPresenter::present( 'system', (string) $order->system_status )['label'] ] );
        }

        return null;
    }

    /**
     * Whether fulfillment has started (only addresses can change then).
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return bool
     */
    public static function fulfillmentStarted( Order $order ): bool
    {
        return 'unfulfilled' !== (string) $order->fulfillment_status;
    }

    /**
     * The order's address as an editor draft: every field, blanks as null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $address  The stored address.
     *
     * @return array<string, string|null>
     */
    public static function addressDraft( mixed $address ): array
    {
        $address = is_array( $address ) ? $address : [];
        $draft   = [];

        foreach ( self::ADDRESS_FIELDS as $field ) {
            $value           = $address[ $field ] ?? null;
            $draft[ $field ] = is_scalar( $value ) && '' !== (string) $value ? (string) $value : null;
        }

        return $draft;
    }

    /**
     * The editor's starting draft for the order.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array{items: array<string, array{quantity: int, remove: bool, variant_id: int|null}>, new_items: array<int, mixed>, shipping: array<string, string|null>, billing: array<string, string|null>, shipping_method: string}
     */
    public static function draft( Order $order ): array
    {
        $items = [];

        foreach ( $order->items->sortBy( 'id' ) as $item ) {
            $items[ (string) $item->id ] = [
                'quantity'   => (int) $item->quantity,
                'remove'     => false,
                'variant_id' => null === $item->product_variant_id ? null : (int) $item->product_variant_id,
            ];
        }

        return [
            'items'           => $items,
            'new_items'       => [],
            'shipping'        => self::addressDraft( $order->shipping_address ),
            'billing'         => self::addressDraft( $order->billing_address ),
            'shipping_method' => (string) ( $order->shipping_method_key ?? '' ),
        ];
    }

    /**
     * Validates a draft and builds the engine's edit from it.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  array<string, mixed>  $draft  The draft (see the class docs).
     *
     * @throws ValidationException When the draft is invalid or changes nothing.
     *
     * @return array<string, mixed> The edit for `OrderEditService`.
     */
    public static function validatedEdit( Order $order, array $draft ): array
    {
        if ( ! self::isFullAddressDraft( $draft['shipping'] ?? null ) || ! self::isFullAddressDraft( $draft['billing'] ?? null ) ) {
            throw ValidationException::withMessages( [ 'edit' => __( 'Open the editor before saving changes.' ) ] );
        }

        $rules = [
            'items'              => [ 'array' ],
            'items.*.quantity'   => [ 'required', 'integer', 'min:1', 'max:9999' ],
            'items.*.remove'     => [ 'boolean' ],
            'items.*.variant_id' => [ 'nullable', 'integer' ],
            'new_items'          => [ 'array' ],
            'shipping_method'    => [ 'nullable', 'string', Rule::in( array_column( ShippingMethods::options( $order->shipping_method_key ), 'id' ) ) ],
            'shipping'           => [ 'array' ],
            'billing'            => [ 'array' ],
        ];

        foreach ( [ 'shipping', 'billing' ] as $address ) {
            foreach ( self::ADDRESS_FIELDS as $field ) {
                $rules[ $address . '.' . $field ] = 'country_code' === $field ? [ 'nullable', 'string', 'size:2' ] : [ 'nullable', 'string', 'max:255' ];
            }
        }

        Validator::make( $draft, $rules, [], [ 'items.*.quantity' => __( 'quantity' ), 'shipping_method' => __( 'shipping method' ) ] )->validate();

        $edit  = [];
        $items = $order->items()->orderBy( 'id' )->get()->keyBy( 'id' );

        foreach ( [ 'shipping' => 'shipping_address', 'billing' => 'billing_address' ] as $property => $column ) {
            $address = self::mergedAddress( $order->{$column}, (array) $draft[ $property ] );

            if ( $address !== self::mergedAddress( $order->{$column}, self::addressDraft( $order->{$column} ) ) ) {
                $edit[ $column ] = $address;
            }
        }

        if ( ! self::fulfillmentStarted( $order ) ) {
            $method = trim( (string) ( $draft['shipping_method'] ?? '' ) );

            if ( $method !== (string) ( $order->shipping_method_key ?? '' ) ) {
                $edit['shipping_method_key'] = '' === $method ? null : $method;
            }

            $remove = [];
            $change = [];
            $add    = [];

            foreach ( (array) ( $draft['items'] ?? [] ) as $id => $line ) {
                $item = $items->get( (int) $id );

                if ( null === $item || ! is_array( $line ) ) {
                    continue;
                }

                $quantity  = (int) ( $line['quantity'] ?? 0 );
                $variantId = is_numeric( $line['variant_id'] ?? null ) ? (int) $line['variant_id'] : null;

                if ( filter_var( $line['remove'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
                    $remove[] = (int) $id;

                    continue;
                }

                if ( $variantId !== ( null === $item->product_variant_id ? null : (int) $item->product_variant_id ) ) {
                    $replacement = self::replacementLine( $order, $item, $variantId, $quantity );

                    if ( null === $replacement ) {
                        throw ValidationException::withMessages( [ 'items.' . $id . '.variant_id' => __( 'That variant has no price in :currency.', [ 'currency' => $order->currency ] ) ] );
                    }

                    $remove[] = (int) $id;
                    $add[]    = $replacement;

                    continue;
                }

                if ( $quantity !== (int) $item->quantity ) {
                    $change[ (int) $id ] = [ 'quantity' => $quantity ];
                }
            }

            foreach ( array_values( (array) ( $draft['new_items'] ?? [] ) ) as $index => $chosen ) {
                $line = self::resolveNewItem( $order, is_array( $chosen ) ? $chosen : [] );

                if ( null === $line ) {
                    throw ValidationException::withMessages( [ 'new_items.' . $index => __( 'An added product is no longer available at a price in :currency. Remove it and add it again.', [ 'currency' => $order->currency ] ) ] );
                }

                $add[] = self::engineLine( $order, $line );
            }

            if ( [] !== $remove && count( $remove ) === $items->count() && [] === $add ) {
                throw ValidationException::withMessages( [ 'items' => __( 'An order needs at least one item. Cancel the order instead.' ) ] );
            }

            $edit['items'] = array_filter( [ 'remove' => $remove, 'change' => $change, 'add' => $add ] );

            if ( [] === $edit['items'] ) {
                unset( $edit['items'] );
            }
        }

        if ( [] === $edit ) {
            throw ValidationException::withMessages( [ 'edit' => __( 'Nothing has changed yet.' ) ] );
        }

        return $edit;
    }

    /**
     * A tamper-evident hash of an edit, tying an apply to its preview.
     *
     * Keyed with the app key, so a client can't compute one for an edit it
     * never previewed.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  array<string, mixed>  $edit   The edit.
     *
     * @return string
     */
    public static function editHash( Order $order, array $edit ): string
    {
        return hash_hmac( 'sha256', $order->getKey() . '|' . json_encode( $edit ), 'ecommerce-admin-order-edit-preview|' . config( 'app.key' ) );
    }

    /**
     * A product to add, priced in the order's currency, or null when it has no price.
     *
     * @since 1.0.0
     *
     * @param  Order                $order     The order.
     * @param  Product              $product   The product.
     * @param  ProductVariant|null  $variant   The variant.
     * @param  int                  $quantity  The quantity.
     *
     * @return array{product_id: int, variant_id: int|null, quantity: int, unit_price_amount: int, snapshot: array<string, mixed>}|null
     */
    public static function newLine( Order $order, Product $product, ?ProductVariant $variant, int $quantity ): ?array
    {
        try {
            $price = app( ProductPriceResolver::class )->resolve( $variant ?? $product, (string) $order->currency );
        } catch ( Throwable ) {
            $price = null;
        }

        if ( null === $price ) {
            return null;
        }

        return [
            'product_id'        => (int) $product->id,
            'variant_id'        => null === $variant ? null : (int) $variant->id,
            'quantity'          => $quantity,
            'unit_price_amount' => (int) $price->getAmount(),
            'snapshot'          => [
                'type'    => (string) $product->type,
                'name'    => (string) $product->name,
                'sku'     => $variant?->sku ?? $product->sku,
                'options' => null === $variant ? [] : self::variantSnapshotOptions( $variant ),
            ],
        ];
    }

    /**
     * An added item from the draft, priced, or null when it is no longer
     * available (inactive, a variant of another product, a bad quantity, or
     * no price).
     *
     * @since 1.0.0
     *
     * @param  Order                 $order   The order.
     * @param  array<string, mixed>  $chosen  `{ product_id, variant_id, quantity }`.
     *
     * @return array<string, mixed>|null
     */
    public static function resolveNewItem( Order $order, array $chosen ): ?array
    {
        $quantity = is_numeric( $chosen['quantity'] ?? null ) ? (int) $chosen['quantity'] : 0;
        $product  = is_numeric( $chosen['product_id'] ?? null ) ? Product::query()->where( 'status', 'active' )->find( (int) $chosen['product_id'] ) : null;
        $variant  = is_numeric( $chosen['variant_id'] ?? null )
            ? ProductVariant::query()->where( 'product_id', $product?->id )->find( (int) $chosen['variant_id'] )
            : null;

        if ( null === $product || $quantity < 1 || $quantity > 9999 || ( is_numeric( $chosen['variant_id'] ?? null ) && null === $variant ) ) {
            return null;
        }

        if ( ! Gate::forUser( auth()->user() )->allows( 'view', $product ) ) {
            abort( 403, __( 'You are not allowed to do that.' ) );
        }

        return self::newLine( $order, $product, $variant, $quantity );
    }

    /**
     * How an added line is shown in the editor.
     *
     * @since 1.0.0
     *
     * @param  Order                      $order  The order.
     * @param  array<string, mixed>|null  $line   A resolved line, or null when unavailable.
     *
     * @return array{available: bool, name: string|null, options: string, quantity: int, unitPrice: string|null}
     */
    public static function presentNewLine( Order $order, ?array $line ): array
    {
        if ( null === $line ) {
            return [ 'available' => false, 'name' => null, 'options' => '', 'quantity' => 0, 'unitPrice' => null ];
        }

        $options = (array) ( $line['snapshot']['options'] ?? [] );

        return [
            'available' => true,
            'name'      => (string) ( $line['snapshot']['name'] ?? '' ),
            'options'   => implode( ', ', array_map( static fn ( mixed $label, mixed $value ): string => $label . ': ' . $value, array_keys( $options ), $options ) ),
            'quantity'  => (int) $line['quantity'],
            'unitPrice' => MoneyFormatter::format( (int) $line['unit_price_amount'], (string) $order->currency ),
        ];
    }

    /**
     * The variants of each item's product, for items whose product has more than one.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order, with its items.
     *
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public static function variantOptions( Order $order ): array
    {
        $productIds = $order->items->pluck( 'product_id' )->filter()->unique()->values()->all();
        $variants   = ProductVariant::query()->whereIn( 'product_id', $productIds )->orderBy( 'position' )->orderBy( 'id' )->get()->groupBy( 'product_id' );
        $options    = [];

        foreach ( $order->items as $item ) {
            $list = $variants->get( $item->product_id );

            if ( null !== $list && $list->count() > 1 ) {
                $options[ (string) $item->id ] = $list->map( self::variantOption( ... ) )->values()->all();
            }
        }

        return $options;
    }

    /**
     * A product's variants as options.
     *
     * @since 1.0.0
     *
     * @param  int  $productId  The product id.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public static function productVariantOptions( int $productId ): array
    {
        return ProductVariant::query()
            ->where( 'product_id', $productId )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get()
            ->map( self::variantOption( ... ) )
            ->all();
    }

    /**
     * An edit diff as readable lines.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $diff      The engine's diff.
     * @param  array<int, string>    $names     Item names by id.
     * @param  string                $currency  The order's currency.
     *
     * @return array<int, string>
     */
    public static function describeDiff( array $diff, array $names, string $currency ): array
    {
        $lines  = [];
        $money  = static fn ( mixed $amount ): string => MoneyFormatter::format( (int) $amount, $currency );
        $nameOf = static function ( array $item ) use ( $names ): string {
            $name = data_get( $item, 'product_snapshot.name' );

            return is_string( $name ) && '' !== $name ? $name : ( $names[ (int) ( $item['id'] ?? 0 ) ] ?? __( 'Item #:id', [ 'id' => $item['id'] ?? '?' ] ) );
        };

        foreach ( (array) ( $diff['fields'] ?? [] ) as $field => $change ) {
            $lines[] = match ( $field ) {
                'shipping_address'    => __( 'Shipping address changed.' ),
                'billing_address'     => __( 'Billing address changed.' ),
                'shipping_method_key' => __( 'Shipping method: :before → :after', [ 'before' => ShippingMethods::label( $change['before'] ?? null ), 'after' => ShippingMethods::label( $change['after'] ?? null ) ] ),
                'email'               => __( 'Email changed.' ),
                'phone'               => __( 'Phone changed.' ),
                'customer_note'       => __( 'Customer note changed.' ),
                default               => __( ':field changed.', [ 'field' => Str::headline( (string) $field ) ] ),
            };
        }

        foreach ( (array) data_get( $diff, 'items.added', [] ) as $item ) {
            $lines[] = __( 'Added :item × :quantity', [ 'item' => $nameOf( (array) $item ), 'quantity' => (int) ( $item['quantity'] ?? 0 ) ] );
        }

        foreach ( (array) data_get( $diff, 'items.removed', [] ) as $item ) {
            $lines[] = __( 'Removed :item × :quantity', [ 'item' => $nameOf( (array) $item ), 'quantity' => (int) ( $item['quantity'] ?? 0 ) ] );
        }

        foreach ( (array) data_get( $diff, 'items.changed', [] ) as $id => $changes ) {
            $name = $names[ (int) $id ] ?? __( 'Item #:id', [ 'id' => $id ] );

            foreach ( (array) $changes as $key => $change ) {
                $before = $change['before'] ?? null;
                $after  = $change['after'] ?? null;

                $line = match ( $key ) {
                    'quantity'          => __( ':item: quantity :before → :after', [ 'item' => $name, 'before' => (int) $before, 'after' => (int) $after ] ),
                    'unit_price_amount' => __( ':item: unit price :before → :after', [ 'item' => $name, 'before' => $money( $before ), 'after' => $money( $after ) ] ),
                    'tax_amount'        => __( ':item: tax :before → :after', [ 'item' => $name, 'before' => $money( $before ), 'after' => $money( $after ) ] ),
                    'discount_amount'   => __( ':item: discount :before → :after', [ 'item' => $name, 'before' => $money( $before ), 'after' => $money( $after ) ] ),
                    'shipping_amount'   => __( ':item: shipping :before → :after', [ 'item' => $name, 'before' => $money( $before ), 'after' => $money( $after ) ] ),
                    default             => null,
                };

                if ( null !== $line ) {
                    $lines[] = $line;
                }
            }
        }

        $before = (array) data_get( $diff, 'totals.before', [] );
        $after  = (array) data_get( $diff, 'totals.after', [] );

        foreach ( [ 'subtotal_amount' => __( 'Subtotal' ), 'discount_amount' => __( 'Discount' ), 'shipping_amount' => __( 'Shipping' ), 'tax_amount' => TaxLabel::for(), 'total_amount' => __( 'Total' ) ] as $key => $label ) {
            if ( array_key_exists( $key, $before ) && (int) $before[ $key ] !== (int) ( $after[ $key ] ?? 0 ) ) {
                $lines[] = __( ':label: :before → :after', [ 'label' => $label, 'before' => $money( $before[ $key ] ), 'after' => $money( $after[ $key ] ?? 0 ) ] );
            }
        }

        return $lines;
    }

    /**
     * Whether a draft address carries exactly the editable fields.
     *
     * @since 1.0.0
     *
     * @param  mixed  $draft  The draft address.
     *
     * @return bool
     */
    private static function isFullAddressDraft( mixed $draft ): bool
    {
        if ( ! is_array( $draft ) ) {
            return false;
        }

        $keys     = array_keys( $draft );
        $expected = self::ADDRESS_FIELDS;

        sort( $keys );
        sort( $expected );

        return $keys === $expected;
    }

    /**
     * The stored address with the draft's fields applied.
     *
     * @since 1.0.0
     *
     * @param  mixed                 $stored  The stored address.
     * @param  array<string, mixed>  $draft   The draft.
     *
     * @return array<string, mixed>
     */
    private static function mergedAddress( mixed $stored, array $draft ): array
    {
        $address = is_array( $stored ) ? $stored : [];

        foreach ( self::ADDRESS_FIELDS as $field ) {
            $value = $draft[ $field ] ?? null;
            $value = is_string( $value ) ? trim( $value ) : $value;

            $address[ $field ] = null === $value || '' === $value ? null : ( 'country_code' === $field ? strtoupper( (string) $value ) : (string) $value );
        }

        return $address;
    }

    /**
     * The line replacing an item with another variant, or null.
     *
     * @since 1.0.0
     *
     * @param  Order      $order      The order.
     * @param  OrderItem  $item       The item.
     * @param  int|null   $variantId  The new variant.
     * @param  int        $quantity   The quantity.
     *
     * @return array<string, mixed>|null
     */
    private static function replacementLine( Order $order, OrderItem $item, ?int $variantId, int $quantity ): ?array
    {
        $product = null === $item->product_id ? null : Product::query()->find( $item->product_id );
        $variant = null === $variantId ? null : ProductVariant::query()->where( 'product_id', $item->product_id )->find( $variantId );

        if ( null === $product || ( null !== $variantId && null === $variant ) ) {
            return null;
        }

        $line = self::newLine( $order, $product, $variant, $quantity );

        return null === $line ? null : self::engineLine( $order, $line );
    }

    /**
     * A resolved line in the engine's shape.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  array<string, mixed>  $line   The resolved line.
     *
     * @return array<string, mixed>
     */
    private static function engineLine( Order $order, array $line ): array
    {
        return array_filter( [
            'product_id'          => (int) $line['product_id'],
            'product_variant_id'  => $line['variant_id'] ?? null,
            'quantity'            => (int) $line['quantity'],
            'unit_price_amount'   => (int) $line['unit_price_amount'],
            'unit_price_currency' => (string) $order->currency,
            'product_snapshot'    => (array) $line['snapshot'],
        ], static fn ( mixed $value ): bool => null !== $value );
    }

    /**
     * A variant's options for its snapshot (attribute label => value label).
     *
     * @since 1.0.0
     *
     * @param  ProductVariant  $variant  The variant.
     *
     * @return array<string, string>
     */
    private static function variantSnapshotOptions( ProductVariant $variant ): array
    {
        $options = [];

        foreach ( $variant->optionValues()->with( [ 'attribute', 'value' ] )->get() as $option ) {
            $label = $option->attribute?->label;
            $value = $option->value?->label ?? $option->value?->value;

            if ( is_string( $label ) && is_string( $value ) ) {
                $options[ $label ] = $value;
            }
        }

        return $options;
    }

    /**
     * A variant as an option.
     *
     * @since 1.0.0
     *
     * @param  ProductVariant  $variant  The variant.
     *
     * @return array{value: string, label: string}
     */
    private static function variantOption( ProductVariant $variant ): array
    {
        return [ 'value' => (string) $variant->id, 'label' => (string) ( $variant->name ?: $variant->sku ?: __( 'Variant #:id', [ 'id' => $variant->id ] ) ) ];
    }
}
