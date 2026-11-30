<?php

/**
 * Base request for a promotion's coupon codes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions;

use ArtisanPackUI\Ecommerce\Models\Coupon;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\CouponsPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Loads the promotion (and, for a code's route, the coupon) the request is
 * for, and holds the code rules the coupon requests share.
 *
 * A missing promotion is a 404 for users who may list promotions and a 403
 * for anyone else, so ids can't be probed. A coupon is only found among the
 * promotion's own codes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class CouponRequest extends FormRequest
{
    /**
     * The promotion, once loaded.
     *
     * @since 1.0.0
     *
     * @var Promotion|null
     */
    private ?Promotion $loadedPromotion = null;

    /**
     * The promotion the request is for.
     *
     * @since 1.0.0
     *
     * @throws NotFoundHttpException     When it does not exist and the user may list promotions.
     * @throws AuthorizationException    When it does not exist and the user may not.
     *
     * @return Promotion
     */
    public function promotion(): Promotion
    {
        if ( null !== $this->loadedPromotion ) {
            return $this->loadedPromotion;
        }

        $promotion = Promotion::query()->find( (int) $this->route( 'promotion' ) );

        if ( null === $promotion ) {
            if ( ! $this->gate()->allows( 'viewAny', Promotion::class ) ) {
                $this->failedAuthorization();
            }

            throw new NotFoundHttpException();
        }

        return $this->loadedPromotion = $promotion;
    }

    /**
     * The promotion's coupon named by the route, or null when it is gone or
     * belongs to another promotion.
     *
     * @since 1.0.0
     *
     * @return Coupon|null
     */
    public function coupon(): ?Coupon
    {
        return Coupon::query()->where( 'promotion_id', $this->promotion()->id )->find( (int) $this->route( 'coupon' ) );
    }

    /**
     * Validation rules for one code.
     *
     * @since 1.0.0
     *
     * @param  int|null  $ignore  A coupon id the uniqueness check skips.
     *
     * @return array<int, mixed>
     */
    public static function codeRules( ?int $ignore = null ): array
    {
        return [ 'required', 'string', 'max:' . CouponsPresenter::MAX_LENGTH, 'regex:' . CouponsPresenter::CODE_PATTERN, Rule::unique( Coupon::class, 'code' )->ignore( $ignore ) ];
    }

    /**
     * Messages for the code rules.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function codeMessages(): array
    {
        return [
            '*.regex'  => __( 'Use only letters, numbers, hyphens, and underscores, starting with a letter or number.' ),
            '*.unique' => __( 'That code is already in use, on this or another promotion.' ),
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
        return self::codeMessages();
    }

    /**
     * The gate for the current user.
     *
     * @since 1.0.0
     *
     * @return GateContract
     */
    protected function gate(): GateContract
    {
        return Gate::forUser( $this->user() );
    }

    /**
     * Normalizes a code field (trimmed, upper-cased) before validation.
     *
     * @since 1.0.0
     *
     * @param  string  $field  The field.
     *
     * @return void
     */
    protected function normalizeCode( string $field ): void
    {
        $value = $this->input( $field );

        $this->merge( [ $field => is_string( $value ) ? Coupon::normalize( $value ) : $value ] );
    }

    /**
     * Answers 403 with the admin's message.
     *
     * @since 1.0.0
     *
     * @throws AuthorizationException Always.
     *
     * @return void
     */
    protected function failedAuthorization(): void
    {
        throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
    }
}
