<?php

/**
 * Base request of a write to one stock row.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\InventoryItem;

/**
 * A write to the stock row in the route, with `inventory.adjust` checked
 * against that row.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class InventoryItemRequest extends CatalogRequest
{
    /**
     * The stock row, loaded once.
     *
     * @since 1.0.0
     *
     * @var false|InventoryItem|null
     */
    private InventoryItem|false|null $item = false;

    /**
     * The stock row, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return InventoryItem|null
     */
    public function item(): ?InventoryItem
    {
        if ( false === $this->item ) {
            $this->item = InventoryItem::query()->with( 'stockable' )->find( (int) $this->route( 'item' ) );
        }

        return $this->item;
    }

    /**
     * Whether the user may adjust the row.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->viewsScreen( 'inventory' ) && $this->allows( 'inventory.adjust', $this->item() );
    }
}
