<?php

/**
 * Request to set an order's sub-status.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use Illuminate\Validation\Rule;

/**
 * Sets an order's sub-status (`substatus_id`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateOrderSubstatusRequest extends OrderRequest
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
        return [ 'substatus_id' => [ 'required', 'integer', Rule::exists( OrderSubstatus::class, 'id' ) ] ];
    }

    /**
     * The attribute names.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [ 'substatus_id' => __( 'sub-status' ) ];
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
