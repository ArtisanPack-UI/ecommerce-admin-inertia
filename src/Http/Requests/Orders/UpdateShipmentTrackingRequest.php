<?php

/**
 * Request to update a shipment's tracking.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\Ecommerce\Models\Shipment;
use Illuminate\Validation\Rule;

/**
 * Updates a shipment's `status`, `tracking_number` and `tracking_url`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateShipmentTrackingRequest extends OrderRequest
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
            'status'          => [ 'required', Rule::in( Shipment::STATUSES ) ],
            'tracking_number' => [ 'nullable', 'string', 'max:255' ],
            'tracking_url'    => [ 'nullable', 'url:http,https', 'max:500' ],
        ];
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
        return [
            'status'          => __( 'status' ),
            'tracking_number' => __( 'tracking number' ),
            'tracking_url'    => __( 'tracking link' ),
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
