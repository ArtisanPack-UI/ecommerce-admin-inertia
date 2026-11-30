<?php

/**
 * Request to rename a coupon code.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions;

use ArtisanPackUI\Ecommerce\Models\Coupon;

/**
 * Renames one of a promotion's codes (`code`, normalized).
 *
 * Needs `view` on the promotion and `update` on the coupon. A coupon that is
 * gone (or belongs to another promotion) is checked against the ability
 * alone, and the controller then changes nothing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class RenameCouponRequest extends CouponRequest
{
    /**
     * Whether the user may rename the code.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $promotion = $this->promotion();
        $coupon    = $this->coupon();

        return $this->gate()->allows( 'view', $promotion )
            && $this->gate()->allows( 'update', $coupon ?? new Coupon( [ 'promotion_id' => $promotion->id ] ) );
    }

    /**
     * The validation rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [ 'code' => self::codeRules( $this->coupon()?->id ) ];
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
        return [ 'code' => __( 'code' ) ];
    }

    /**
     * Normalizes the code.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeCode( 'code' );
    }
}
