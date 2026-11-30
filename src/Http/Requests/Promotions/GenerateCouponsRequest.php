<?php

/**
 * Request to generate coupon codes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions;

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\CouponsPresenter;
use Illuminate\Contracts\Validation\Validator;

/**
 * Generates a batch of codes: `count` (1 to
 * {@see CouponsPresenter::MAX_GENERATE}), an optional `prefix` (normalized,
 * up to 20 characters) and `length` random characters (4 to 32), the prefix
 * and length together at most {@see CouponsPresenter::MAX_LENGTH}.
 *
 * Needs `update` on the promotion as well as `coupon.create`, like adding a
 * code.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class GenerateCouponsRequest extends CouponRequest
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
        return [
            'count'  => [ 'required', 'integer', 'min:1', 'max:' . CouponsPresenter::MAX_GENERATE ],
            'prefix' => [ 'nullable', 'string', 'max:20', 'regex:/^([A-Z0-9][A-Z0-9_-]*)?$/D' ],
            'length' => [ 'required', 'integer', 'min:4', 'max:32' ],
        ];
    }

    /**
     * Checks the prefix and length fit a code together.
     *
     * @since 1.0.0
     *
     * @param  Validator  $validator  The validator.
     *
     * @return void
     */
    public function withValidator( Validator $validator ): void
    {
        $validator->after( function ( Validator $validator ): void {
            if ( $validator->errors()->isNotEmpty() ) {
                return;
            }

            if ( strlen( (string) $this->input( 'prefix', '' ) ) + (int) $this->input( 'length' ) > CouponsPresenter::MAX_LENGTH ) {
                $validator->errors()->add( 'length', __( 'The prefix and length together can be at most :max characters.', [ 'max' => CouponsPresenter::MAX_LENGTH ] ) );
            }
        } );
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
        return [ 'prefix.regex' => __( 'Use only letters, numbers, hyphens, and underscores, starting with a letter or number.' ) ];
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
            'count'  => __( 'number of codes' ),
            'prefix' => __( 'prefix' ),
            'length' => __( 'length' ),
        ];
    }

    /**
     * Normalizes the prefix.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeCode( 'prefix' );
    }
}
