<?php

/**
 * Request to create a shipment.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\Ecommerce\Services\ShipmentService;
use ArtisanPackUI\EcommerceAdminInertia\Support\ShippingMethods;
use Illuminate\Validation\Rule;

/**
 * Creates a shipment: `quantities` (item id => units), `method`, optional
 * `carrier`, `service`, `tracking_number`, `tracking_url`, and `token`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreShipmentRequest extends OrderRequest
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
        $order = $this->order();
        $rules = [
            'quantities'      => [ 'array' ],
            'method'          => [ 'required', 'string', Rule::in( array_column( ShippingMethods::options( $order->shipping_method_key ), 'id' ) ) ],
            'carrier'         => [ 'nullable', 'string', 'max:120' ],
            'service'         => [ 'nullable', 'string', 'max:120' ],
            'tracking_number' => [ 'nullable', 'string', 'max:255' ],
            'tracking_url'    => [ 'nullable', 'url:http,https', 'max:500' ],
            'token'           => [ 'required', 'string' ],
        ];

        foreach ( app( ShipmentService::class )->remainingQuantities( $order ) as $id => $max ) {
            $rules[ 'quantities.' . $id ] = [ 'nullable', 'integer', 'min:0', 'max:' . $max ];
        }

        return $rules;
    }

    /**
     * The validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [ 'quantities.*.max' => __( 'Only :max of this item are left to ship.' ) ];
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
            'quantities.*'    => __( 'quantity' ),
            'method'          => __( 'shipping method' ),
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
