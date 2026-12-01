<?php

/**
 * Request to add a coupon code.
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
 * Adds one code (`code`, normalized) to a promotion.
 *
 * A code changes what the promotion grants, so adding one needs `update` on
 * the promotion as well as `coupon.create`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class StoreCouponRequest extends CouponRequest
{
    /**
     * Whether the user may add codes to the promotion.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $promotion = $this->promotion();

        return $this->gate()->allows( 'create', Coupon::class ) && $this->gate()->allows( 'update', $promotion );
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
        return [ 'code' => self::codeRules() ];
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
