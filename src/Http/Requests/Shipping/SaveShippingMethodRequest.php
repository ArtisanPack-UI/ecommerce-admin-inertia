<?php

/**
 * Request to add or update a shipping method.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Shipping;

use ArtisanPackUI\Ecommerce\Models\ShippingMethod;
use ArtisanPackUI\Ecommerce\Models\ShippingZone;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ShippingPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Adds a method to a zone (`{zone}` in the route) or updates one
 * (`{method}`): `key` (a registered method type, or `provider:{key}` for a
 * live-rate provider), `label`, `tax_class_key`, `is_active` and `config`
 * (the type's settings; JSON text for a type without a config form).
 *
 * Methods are authorized through their zone: the user needs `update` on the
 * zone. When the zone or method is gone the bare `shippingZone.update`
 * ability is checked instead, so the controller can say it was deleted. The
 * settings are validated by the controller once the type is known good.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveShippingMethodRequest extends FormRequest
{
    /**
     * The method being updated, with its zone, or null.
     *
     * @since 1.0.0
     *
     * @return ShippingMethod|null
     */
    public function shippingMethod(): ?ShippingMethod
    {
        $id = $this->route( 'method' );

        return null === $id ? null : ShippingMethod::query()->with( 'zone' )->find( (int) $id );
    }

    /**
     * The zone the method is in, or null when it is gone.
     *
     * @since 1.0.0
     *
     * @return ShippingZone|null
     */
    public function zone(): ?ShippingZone
    {
        $id = $this->route( 'zone' );

        if ( null !== $id ) {
            return ShippingZone::query()->find( (int) $id );
        }

        return $this->shippingMethod()?->zone;
    }

    /**
     * Whether the user may change the zone's methods.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $zone = $this->zone();

        return null === $zone
            ? Authorization::allows( $this->user(), 'shippingZone.update' )
            : Gate::forUser( $this->user() )->allows( 'update', $zone );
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
            'key'           => [ 'required', 'string', 'max:120', static function ( string $attribute, mixed $value, Closure $fail ): void {
                if ( ! is_string( $value ) || ! ShippingPresenter::isKnownMethodKey( $value ) ) {
                    $fail( __( 'Choose a shipping method type.' ) );
                }
            } ],
            'label'         => [ 'required', 'string', 'max:255' ],
            'tax_class_key' => [ 'nullable', 'string', Rule::exists( TaxClass::class, 'key' ) ],
            'is_active'     => [ 'boolean' ],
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
            'key'           => __( 'type' ),
            'label'         => __( 'label' ),
            'tax_class_key' => __( 'tax class' ),
        ];
    }

    /**
     * Treats an empty tax class as none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        if ( '' === $this->input( 'tax_class_key' ) ) {
            $this->merge( [ 'tax_class_key' => null ] );
        }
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
