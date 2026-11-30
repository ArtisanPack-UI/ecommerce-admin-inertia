<?php

/**
 * Stock adjustments for the inventory screen.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\InventoryService;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reads and changes a stock row on behalf of the inventory screen.
 *
 * Quantity changes go through the engine's `InventoryService::adjust()`,
 * which locks the row, audits the change, and fires the stock hooks.
 * Settings (threshold, backorder) go through `ProductService`, so the
 * product's own write rules apply. A row whose product type is missing is
 * read-only (plan §16.6).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class StockLevels
{
    /**
     * Adjustment modes: add or remove units, or set the count.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const MODES = [ 'delta', 'set' ];

    /**
     * The product that owns a stock row.
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item  Stock row.
     *
     * @return Product|null
     */
    public static function product( InventoryItem $item ): ?Product
    {
        $stockable = $item->stockable;

        return match ( true ) {
            $stockable instanceof Product        => $stockable,
            $stockable instanceof ProductVariant => $stockable->product,
            default                              => null,
        };
    }

    /**
     * A human label for a stock row: the product name, plus the variant name.
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item  Stock row.
     *
     * @return string
     */
    public static function label( InventoryItem $item ): string
    {
        $stockable = $item->stockable;

        return $stockable instanceof Product || $stockable instanceof ProductVariant
            ? self::stockableLabel( $stockable )
            : __( 'Deleted item #:id', [ 'id' => $item->stockable_id ] );
    }

    /**
     * The SKU of a stock row's product or variant.
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item  Stock row.
     *
     * @return string
     */
    public static function sku( InventoryItem $item ): string
    {
        $stockable = $item->stockable;

        return $stockable instanceof Product || $stockable instanceof ProductVariant ? (string) ( $stockable->sku ?? '' ) : '';
    }

    /**
     * Whether a stock row may not be changed: its owner is gone or its
     * product's type is missing.
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item  Stock row.
     *
     * @return bool
     */
    public static function isReadOnly( InventoryItem $item ): bool
    {
        $product = self::product( $item );

        return null === $product || $product->typeIsMissing();
    }

    /**
     * The product or variant with a SKU. Product SKUs are checked first.
     *
     * @since 1.0.0
     *
     * @param  string  $sku  SKU.
     *
     * @return Product|ProductVariant|null
     */
    public static function findStockable( string $sku ): Product|ProductVariant|null
    {
        $sku = trim( $sku );

        if ( '' === $sku ) {
            return null;
        }

        return Product::query()->where( 'sku', $sku )->first()
            ?? ProductVariant::query()->with( 'product' )->where( 'sku', $sku )->first();
    }

    /**
     * Whether the user may adjust a product's or variant's stock
     * (`inventory.adjust`). The policy gets the stock row when there is
     * one, as the inventory screen passes it; a new product or variant has
     * none yet, so the check runs without a subject.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null         $user       User.
     * @param  Product|ProductVariant|null  $stockable  Product or variant, or null when new.
     *
     * @return bool
     */
    public static function canAdjust( ?Authenticatable $user, Product|ProductVariant|null $stockable ): bool
    {
        $item = null === $stockable || null === $stockable->getKey() ? null : self::existingItem( $stockable );

        return Authorization::allows( $user, 'inventory.adjust', $item );
    }

    /**
     * Whether a product type keeps stock of its own (digital and grouped
     * products don't).
     *
     * @since 1.0.0
     *
     * @param  string  $type  Product type key.
     *
     * @return bool
     */
    public static function typeTracksStock( string $type ): bool
    {
        return app( ProductTypeRegistry::class )->get( $type )->isInventoryTracked();
    }

    /**
     * Loads the products, variants and default-warehouse stock rows a list
     * of SKUs names, in a few queries per 500 SKUs, for
     * {@see self::preloadedStockable()} and {@see self::preloadedItem()}.
     * Without it a bulk upload costs several queries per row.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $skus  SKUs.
     *
     * @return array{products: array<string, Product>, variants: array<string, ProductVariant>, items: array<string, InventoryItem>, caseInsensitive: bool}
     */
    public static function preload( array $skus ): array
    {
        $lookup = [
            'products'        => [],
            'variants'        => [],
            'items'           => [],
            'caseInsensitive' => in_array( ( new Product() )->getConnection()->getDriverName(), [ 'mysql', 'mariadb', 'sqlsrv' ], true ),
        ];
        $skus   = array_values( array_unique( array_filter( array_map( 'trim', $skus ), static fn ( string $sku ): bool => '' !== $sku ) ) );

        foreach ( array_chunk( $skus, 500 ) as $chunk ) {
            foreach ( Product::query()->whereIn( 'sku', $chunk )->get() as $product ) {
                $lookup['products'][ self::lookupKey( (string) $product->sku, $lookup['caseInsensitive'] ) ] ??= $product;
            }

            foreach ( ProductVariant::query()->with( 'product' )->whereIn( 'sku', $chunk )->get() as $variant ) {
                $lookup['variants'][ self::lookupKey( (string) $variant->sku, $lookup['caseInsensitive'] ) ] ??= $variant;
            }
        }

        $owners = [];

        foreach ( [ ...array_values( $lookup['products'] ), ...array_values( $lookup['variants'] ) ] as $stockable ) {
            $owners[ $stockable->getMorphClass() ][] = $stockable->getKey();
        }

        foreach ( $owners as $type => $ids ) {
            foreach ( array_chunk( $ids, 500 ) as $chunk ) {
                $items = InventoryItem::query()
                    ->where( 'warehouse_id', InventoryItem::DEFAULT_WAREHOUSE )
                    ->where( 'stockable_type', $type )
                    ->whereIn( 'stockable_id', $chunk )
                    ->get();

                foreach ( $items as $item ) {
                    $lookup['items'][ $item->stockable_type . ':' . $item->stockable_id ] = $item;
                }
            }
        }

        return $lookup;
    }

    /**
     * The product (first) or variant a SKU names, from {@see self::preload()};
     * the same answer as {@see self::findStockable()}.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $lookup  Preloaded lookup.
     * @param  string                $sku     SKU.
     *
     * @return Product|ProductVariant|null
     */
    public static function preloadedStockable( array $lookup, string $sku ): Product|ProductVariant|null
    {
        $sku = trim( $sku );

        if ( '' === $sku ) {
            return null;
        }

        $key = self::lookupKey( $sku, (bool) $lookup['caseInsensitive'] );

        return $lookup['products'][ $key ] ?? $lookup['variants'][ $key ] ?? null;
    }

    /**
     * A product's or variant's default-warehouse stock row, from
     * {@see self::preload()}, or null when it has none yet.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>     $lookup     Preloaded lookup.
     * @param  Product|ProductVariant   $stockable  Product or variant.
     *
     * @return InventoryItem|null
     */
    public static function preloadedItem( array $lookup, Product|ProductVariant $stockable ): ?InventoryItem
    {
        return $lookup['items'][ $stockable->getMorphClass() . ':' . $stockable->getKey() ] ?? null;
    }

    /**
     * The existing stock row (no warehouse) of a product or variant, without
     * creating one.
     *
     * @since 1.0.0
     *
     * @param  Product|ProductVariant  $stockable  Product or variant.
     *
     * @return InventoryItem|null
     */
    public static function existingItem( Product|ProductVariant $stockable ): ?InventoryItem
    {
        return InventoryItem::query()
            ->where( 'stockable_type', $stockable->getMorphClass() )
            ->where( 'stockable_id', $stockable->getKey() )
            ->where( 'warehouse_id', InventoryItem::DEFAULT_WAREHOUSE )
            ->first();
    }

    /**
     * The label of a product or variant (see {@see self::label()}).
     *
     * @since 1.0.0
     *
     * @param  Product|ProductVariant  $stockable  Product or variant.
     *
     * @return string
     */
    public static function stockableLabel( Product|ProductVariant $stockable ): string
    {
        if ( $stockable instanceof ProductVariant ) {
            $name = trim( (string) ( $stockable->name ?? '' ) );

            return trim( (string) ( $stockable->product->name ?? '' ) . ( '' === $name ? '' : ' — ' . $name ) );
        }

        return (string) $stockable->name;
    }

    /**
     * Whether a product's or variant's stock may not be changed (its
     * product type is missing).
     *
     * @since 1.0.0
     *
     * @param  Product|ProductVariant  $stockable  Product or variant.
     *
     * @return bool
     */
    public static function stockableIsReadOnly( Product|ProductVariant $stockable ): bool
    {
        $product = $stockable instanceof Product ? $stockable : $stockable->product;

        return null === $product || $product->typeIsMissing();
    }

    /**
     * Changes the quantity on hand.
     *
     * With `set`, the delta is worked out from the locked row, so a sale
     * that lands at the same time is not overwritten silently: the count
     * ends at `$quantity` either way.
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item      Stock row.
     * @param  string         $mode      `delta` or `set`.
     * @param  int            $quantity  Units to add (negative removes), or the new count.
     * @param  string         $reason    Why (required).
     *
     * @throws ProductWriteException When the row is read-only, the reason is blank, or the count would be negative.
     *
     * @return array{item: InventoryItem, delta: int}
     */
    public static function adjust( InventoryItem $item, string $mode, int $quantity, string $reason ): array
    {
        if ( self::isReadOnly( $item ) ) {
            throw ProductWriteException::field( 'quantity', 'read-only', __( 'This item\'s product type is not installed, so its stock cannot be changed here.' ) );
        }

        if ( '' === trim( $reason ) ) {
            throw ProductWriteException::field( 'reason', 'reason-required', __( 'Give a reason for the stock change.' ) );
        }

        return DB::transaction( static function () use ( $item, $mode, $quantity, $reason ): array {
            $fresh = InventoryItem::query()->lockForUpdate()->findOrFail( $item->getKey() );
            $delta = 'set' === $mode ? $quantity - (int) $fresh->quantity_on_hand : $quantity;

            if ( 'set' === $mode && $quantity < 0 ) {
                throw ProductWriteException::field( 'quantity', 'negative', __( 'The count cannot be negative.' ) );
            }

            if ( 0 === $delta ) {
                return [ 'item' => $fresh, 'delta' => 0 ];
            }

            return [ 'item' => app( InventoryService::class )->adjust( $fresh, $delta, trim( $reason ) ), 'delta' => $delta ];
        } );
    }

    /**
     * Changes a stock row's settings (`low_stock_threshold`, `allow_backorder`,
     * `track_inventory`).
     *
     * @since 1.0.0
     *
     * @param  InventoryItem         $item      Stock row.
     * @param  array<string, mixed>  $settings  Settings to change.
     *
     * @throws ProductWriteException When the row is read-only or a value is invalid.
     *
     * @return void
     */
    public static function updateSettings( InventoryItem $item, array $settings ): void
    {
        if ( self::isReadOnly( $item ) ) {
            throw ProductWriteException::field( 'settings', 'read-only', __( 'This item\'s product type is not installed, so its stock cannot be changed here.' ) );
        }

        $settings  = array_intersect_key( $settings, array_flip( ProductService::INVENTORY_SETTINGS ) );
        $stockable = $item->stockable;
        $service   = app( ProductService::class );

        if ( InventoryItem::DEFAULT_WAREHOUSE !== (int) $item->warehouse_id ) {
            // The engine's product writes only reach the default warehouse row.
            try {
                app( InventoryService::class )->updateSettings( $item, $settings );
            } catch ( InvalidArgumentException $exception ) {
                throw ProductWriteException::field( 'settings', 'invalid', $exception->getMessage() );
            }

            return;
        }

        if ( $stockable instanceof ProductVariant ) {
            $service->updateVariant( $stockable, [ 'inventory' => $settings ] );
        } elseif ( $stockable instanceof Product ) {
            $service->update( $stockable, [ 'inventory' => $settings ] );
        }
    }

    /**
     * A SKU as a lookup key: lower-cased where the database compares
     * case-insensitively (MySQL, SQL Server), as it is otherwise.
     *
     * @since 1.0.0
     *
     * @param  string  $sku              SKU.
     * @param  bool    $caseInsensitive  Whether the database ignores case.
     *
     * @return string
     */
    private static function lookupKey( string $sku, bool $caseInsensitive ): string
    {
        return $caseInsensitive ? mb_strtolower( $sku ) : $sku;
    }
}
