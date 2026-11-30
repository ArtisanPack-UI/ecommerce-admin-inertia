<?php

/**
 * Inventory table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog;

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ProductTypeWarningPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\InventoryQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use Illuminate\Database\Eloquent\Model;

/**
 * The inventory list (spec §7.4): stock for every tracked product and
 * variant, with on hand, reserved and available, Low stock and Out of stock
 * flags, the low-stock threshold and backorders (both edited in the row),
 * and the Adjust action. Stock of a product whose type is not installed is
 * read only.
 *
 * Every control checks `inventory.adjust` against the stock row itself.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class InventoryTable extends ResourceTable
{
    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'inventory';
    }

    /**
     * Whether the user may change a stock row (read-only rows never).
     *
     * @since 1.0.0
     *
     * @param  InventoryItem  $item  The stock row.
     *
     * @return bool
     */
    public function canAdjust( InventoryItem $item ): bool
    {
        return ! StockLevels::isReadOnly( $item ) && Authorization::allows( $this->user(), 'inventory.adjust', $item );
    }

    /**
     * The query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new InventoryQuery();
    }

    /**
     * The ability that opens the table.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'inventory.viewAny';
    }

    /**
     * The caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Inventory' );
    }

    /**
     * The route-name base.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'inventory';
    }

    /**
     * A row's name: the product, and the variant's name.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The stock row.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return $row instanceof InventoryItem ? StockLevels::label( $row ) : (string) $row->getKey();
    }

    /**
     * The columns.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        return [
            [
                'key'       => 'item',
                'label'     => __( 'Product' ),
                'component' => 'inventoryItem',
                'value'     => static function ( InventoryItem $item ): array {
                    $product = StockLevels::product( $item );
                    $variant = $item->stockable instanceof ProductVariant ? trim( (string) ( $item->stockable->name ?? '' ) ) : '';

                    return [
                        'name'     => null === $product ? StockLevels::label( $item ) : (string) $product->name,
                        'url'      => null !== $product && AdminRoutes::has( 'products.edit' ) ? AdminRoutes::url( 'products.edit', [ 'product' => $product->getKey() ] ) : null,
                        'variant'  => '' === $variant ? null : $variant,
                        'readOnly' => null === $product ? null : ProductTypeWarningPresenter::present( $product ),
                        'tracked'  => (bool) $item->track_inventory,
                    ];
                },
                'export'    => static fn ( InventoryItem $item ): string => StockLevels::label( $item ),
            ],
            [
                'key'   => 'sku',
                'label' => __( 'SKU' ),
                'value' => static fn ( InventoryItem $item ): string => StockLevels::sku( $item ),
            ],
            [
                'key'      => 'on_hand',
                'label'    => __( 'On hand' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( InventoryItem $item ): int => (int) $item->quantity_on_hand,
            ],
            [
                'key'      => 'reserved',
                'label'    => __( 'Reserved' ),
                'sortable' => true,
                'numeric'  => true,
                'value'    => static fn ( InventoryItem $item ): int => (int) $item->quantity_reserved,
            ],
            [
                'key'       => 'available',
                'label'     => __( 'Available' ),
                'sortable'  => true,
                'numeric'   => true,
                'component' => 'inventoryAvailable',
                'value'     => static function ( InventoryItem $item ): array {
                    $available = $item->availableQuantity();

                    return [
                        'available' => $available,
                        'stock'     => match ( true ) {
                            $item->track_inventory && $available <= 0                                                                 => 'out',
                            $item->track_inventory && null !== $item->low_stock_threshold && $available <= $item->low_stock_threshold => 'low',
                            default                                                                                                   => null,
                        },
                    ];
                },
                'export'    => static fn ( InventoryItem $item ): int => $item->availableQuantity(),
            ],
            [
                'key'       => 'threshold',
                'label'     => __( 'Low-stock threshold' ),
                'sortable'  => true,
                'component' => 'inventoryThreshold',
                'value'     => fn ( InventoryItem $item ): array => [
                    'threshold' => null === $item->low_stock_threshold ? null : (int) $item->low_stock_threshold,
                    'url'       => $this->canAdjust( $item ) ? AdminRoutes::url( 'inventory.threshold', [ 'item' => $item->getKey() ] ) : null,
                    'labels'    => [
                        'field' => __( 'Low-stock threshold of :item', [ 'item' => StockLevels::label( $item ) ] ),
                        'edit'  => __( 'Edit the low-stock threshold of :item', [ 'item' => StockLevels::label( $item ) ] ),
                    ],
                ],
                'export'    => static fn ( InventoryItem $item ): string => null === $item->low_stock_threshold ? '' : (string) $item->low_stock_threshold,
            ],
            [
                'key'       => 'backorder',
                'label'     => __( 'Backorders' ),
                'component' => 'inventoryBackorder',
                'value'     => fn ( InventoryItem $item ): array => [
                    'allowed' => (bool) $item->allow_backorder,
                    'url'     => $this->canAdjust( $item ) ? AdminRoutes::url( 'inventory.backorder', [ 'item' => $item->getKey() ] ) : null,
                    'label'   => __( 'backorders of :item', [ 'item' => StockLevels::label( $item ) ] ),
                ],
                'export'    => static fn ( InventoryItem $item ): int => $item->allow_backorder ? 1 : 0,
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'component'   => 'inventoryActions',
                'exportable'  => false,
                'value'       => fn ( InventoryItem $item ): array => [
                    'adjustUrl' => $this->canAdjust( $item ) ? AdminRoutes::url( 'inventory.adjustment', [ 'item' => $item->getKey() ] ) : null,
                    'label'     => __( 'Adjust stock of :item', [ 'item' => StockLevels::label( $item ) ] ),
                ],
            ],
        ];
    }

    /**
     * The filters: stock state and tracked.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [
                'key'     => 'stock',
                'label'   => __( 'Stock' ),
                'type'    => 'select',
                'options' => [
                    [ 'id' => 'low', 'name' => __( 'Low stock' ) ],
                    [ 'id' => 'out', 'name' => __( 'Out of stock' ) ],
                    [ 'id' => 'reorder', 'name' => __( 'At or below threshold' ) ],
                ],
            ],
            [ 'key' => 'tracked', 'label' => __( 'Tracked' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions: Export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [ $this->exportBulkAction() ];
    }
}
