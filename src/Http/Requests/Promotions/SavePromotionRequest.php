<?php

/**
 * Request to create or update a promotion.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Promotions;

use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Registries\PromotionSourceRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions\PromotionPresenter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saves a promotion's details: `name`, `key`, `description`, `source_type`,
 * `is_active`, `is_exclusive`, `priority`, `starts_at`, `ends_at` (both
 * `Y-m-d\TH:i`, in the app time zone), `usage_limit_total` and
 * `usage_limit_per_customer`, mirroring the engine's REST request. The rule
 * rows (`rules`) are validated by the controller once the details pass.
 *
 * Creating needs `promotion.create`; updating needs `update` on the
 * promotion. A promotion that still has coupon codes keeps the coupon source.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SavePromotionRequest extends FormRequest
{
    /**
     * The promotion being updated, once loaded.
     *
     * @since 1.0.0
     *
     * @var Promotion|null
     */
    private ?Promotion $loaded = null;

    /**
     * Whether the promotion was looked up.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $looked = false;

    /**
     * The promotion being updated, or null while creating (or when it is gone).
     *
     * @since 1.0.0
     *
     * @return Promotion|null
     */
    public function promotion(): ?Promotion
    {
        if ( ! $this->looked ) {
            $id           = $this->route( 'promotion' );
            $this->loaded = null === $id ? null : Promotion::query()->find( (int) $id );
            $this->looked = true;
        }

        return $this->loaded;
    }

    /**
     * Whether this request updates a promotion (rather than creating one).
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function isUpdate(): bool
    {
        return null !== $this->route( 'promotion' );
    }

    /**
     * Whether the user may save the promotion.
     *
     * A missing promotion answers 404 (before validation) to users who may
     * list promotions, and 403 to everyone else.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        if ( ! $this->isUpdate() ) {
            return $gate->allows( 'create', Promotion::class );
        }

        $promotion = $this->promotion();

        if ( null === $promotion ) {
            // 404 before validation for users who may list promotions;
            // a 403 for everyone else, so ids can't be probed.
            if ( $gate->allows( 'viewAny', Promotion::class ) ) {
                throw new NotFoundHttpException();
            }

            return false;
        }

        return $gate->allows( 'update', $promotion );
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
        $promotion  = $this->promotion();
        $hasCoupons = null !== $promotion && $promotion->coupons()->exists();
        $format     = 'date_format:' . PromotionPresenter::DATETIME_FORMAT;
        $startsAt   = $this->input( 'starts_at' );

        return [
            'name'                     => [ 'required', 'string', 'max:255' ],
            'key'                      => [ 'required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique( Promotion::class, 'key' )->ignore( $promotion?->id ) ],
            'description'              => [ 'nullable', 'string', 'max:5000' ],
            'source_type'              => [ 'required', 'string', Rule::in( app( PromotionSourceRegistry::class )->keys() ), ...( $hasCoupons ? [ Rule::in( [ Promotion::SOURCE_COUPON ] ) ] : [] ) ],
            'is_active'                => [ 'boolean' ],
            'is_exclusive'             => [ 'boolean' ],
            'priority'                 => [ 'required', 'integer', 'between:-1000000,1000000' ],
            'starts_at'                => [ 'nullable', $format ],
            'ends_at'                  => array_values( array_filter( [ 'nullable', $format, is_string( $startsAt ) && '' !== trim( $startsAt ) ? 'after:starts_at' : null ] ) ),
            'usage_limit_total'        => [ 'nullable', 'integer', 'min:1', 'max:4294967295' ],
            'usage_limit_per_customer' => [ 'nullable', 'integer', 'min:1', 'max:4294967295' ],
            'rules'                    => [ 'present', 'array' ],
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
            'key.regex'      => __( 'Use lowercase letters, numbers, and single hyphens, like black-friday-2026.' ),
            'key.unique'     => __( 'Another promotion already uses this key.' ),
            'source_type.in' => __( 'This promotion still has coupon codes. Delete them before changing the source.' ),
            'ends_at.after'  => __( 'The end must be after the start.' ),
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
            'name'                     => __( 'name' ),
            'key'                      => __( 'key' ),
            'description'              => __( 'description' ),
            'source_type'              => __( 'source' ),
            'priority'                 => __( 'priority' ),
            'starts_at'                => __( 'start' ),
            'ends_at'                  => __( 'end' ),
            'usage_limit_total'        => __( 'total use limit' ),
            'usage_limit_per_customer' => __( 'per-customer use limit' ),
        ];
    }

    /**
     * The validated details as promotion attributes.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function promotionData(): array
    {
        $date  = static fn ( mixed $value ): ?Carbon => ! is_string( $value ) || '' === trim( $value ) ? null : Carbon::createFromFormat( PromotionPresenter::DATETIME_FORMAT, $value );
        $limit = static fn ( mixed $value ): ?int => null === $value || '' === $value ? null : (int) $value;
        $text  = trim( (string) $this->validated( 'description' ) );

        return [
            'name'                     => (string) $this->validated( 'name' ),
            'key'                      => (string) $this->validated( 'key' ),
            'description'              => '' === $text ? null : $text,
            'source_type'              => (string) $this->validated( 'source_type' ),
            'is_active'                => $this->boolean( 'is_active' ),
            'is_exclusive'             => $this->boolean( 'is_exclusive' ),
            'priority'                 => (int) $this->validated( 'priority' ),
            'starts_at'                => $date( $this->validated( 'starts_at' ) ),
            'ends_at'                  => $date( $this->validated( 'ends_at' ) ),
            'usage_limit_total'        => $limit( $this->validated( 'usage_limit_total' ) ),
            'usage_limit_per_customer' => $limit( $this->validated( 'usage_limit_per_customer' ) ),
        ];
    }

    /**
     * Trims the name and description and lower-cases the key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach ( [ 'name', 'description' ] as $field ) {
            $value = $this->input( $field );

            if ( is_string( $value ) ) {
                $merge[ $field ] = trim( $value );
            }
        }

        $key = $this->input( 'key' );

        if ( is_string( $key ) ) {
            $merge['key'] = Str::lower( trim( $key ) );
        }

        $this->merge( $merge );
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
