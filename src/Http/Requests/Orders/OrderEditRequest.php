<?php

/**
 * Request to preview or apply an order edit.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\EcommerceAdminInertia\Orders\OrderEdits;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;

/**
 * Previews or applies an order edit, or looks up a product for one.
 *
 * Needs `update` on the order, and `order.edit-fulfilled` once fulfillment
 * has started. The draft itself is validated by
 * `Orders\OrderEdits::validatedEdit()`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrderEditRequest extends OrderRequest
{
    /**
     * Whether the user may edit the order.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $order = $this->order();

        return parent::authorize()
            && ( ! OrderEdits::fulfillmentStarted( $order ) || Authorization::allows( $this->user(), 'order.edit-fulfilled', $order ) );
    }

    /**
     * The draft sent with the request.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function draft(): array
    {
        return [
            'items'           => $this->input( 'items', [] ),
            'new_items'       => $this->input( 'new_items', [] ),
            'shipping'        => $this->input( 'shipping' ),
            'billing'         => $this->input( 'billing' ),
            'shipping_method' => $this->input( 'shipping_method' ),
        ];
    }

    /**
     * Needs `update` on the order.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function ability(): ?string
    {
        return 'update';
    }
}
