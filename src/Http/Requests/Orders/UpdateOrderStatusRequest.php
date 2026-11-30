<?php

/**
 * Request to move an order to another status.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Orders;

use ArtisanPackUI\EcommerceAdminInertia\Orders\StatusTransitions;
use Illuminate\Validation\Rule;

/**
 * Moves an order to another status (`target_status`, optional `reason`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class UpdateOrderStatusRequest extends OrderRequest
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
            'target_status' => [ 'required', 'string', Rule::in( StatusTransitions::targets( $this->order() ) ) ],
            'reason'        => [ 'nullable', 'string', 'max:500' ],
        ];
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
        return [
            'target_status.in' => __( 'The order cannot move to that status from :status.', [ 'status' => StatusTransitions::label( (string) $this->order()->system_status ) ] ),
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
        return [ 'target_status' => __( 'status' ), 'reason' => __( 'reason' ) ];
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
