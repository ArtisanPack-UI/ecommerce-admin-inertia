<?php

/**
 * Request to refund an order.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

/**
 * Refunds an order. `mode`, `amount`, `lines` and `reason` are validated
 * against the order by `Orders\Refunds::validatedLines()`; this request
 * checks `token` and `expected_total`, the total the dialog showed.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreRefundRequest extends OrderRequest
{
    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token'          => [ 'required', 'string' ],
            'expected_total' => [ 'required', 'integer', 'min:0' ],
        ];
    }

    /**
     * Needs `refund` on the order.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function ability(): ?string
    {
        return 'refund';
    }
}
