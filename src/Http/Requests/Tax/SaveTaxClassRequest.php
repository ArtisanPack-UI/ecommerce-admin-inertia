<?php

/**
 * Request to add or relabel a tax class.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Tax;

use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adds a class (`key`, `label`) or relabels one (`{class}`: `label`; the
 * key is fixed once created, since products, rates and shipping methods
 * refer to it).
 *
 * Adding needs `create` on tax classes; relabelling needs `update` on the
 * class, or the bare `taxRate.update` ability when it was deleted meanwhile.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveTaxClassRequest extends FormRequest
{
    /**
     * The class being relabelled, or null.
     *
     * @since 1.0.0
     *
     * @return TaxClass|null
     */
    public function taxClass(): ?TaxClass
    {
        $id = $this->route( 'class' );

        return null === $id ? null : TaxClass::query()->find( (int) $id );
    }

    /**
     * Whether the user may save the class.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $gate = Gate::forUser( $this->user() );

        if ( ! $this->isUpdate() ) {
            return $gate->allows( 'create', TaxClass::class );
        }

        $class = $this->taxClass();

        return null === $class ? Authorization::allows( $this->user(), 'taxRate.update' ) : $gate->allows( 'update', $class );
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
        $rules = [ 'label' => [ 'required', 'string', 'max:120' ] ];

        if ( ! $this->isUpdate() ) {
            $rules['key'] = [ 'required', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique( TaxClass::class, 'key' ) ];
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
        return [
            'key.regex'  => __( 'Use lowercase letters, numbers, and single hyphens, like "reduced-rate".' ),
            'key.unique' => __( 'A tax class with this key already exists.' ),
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
        return [ 'key' => __( 'key' ), 'label' => __( 'label' ) ];
    }

    /**
     * Lower-cases and trims a new class's key.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $key = $this->input( 'key' );

        if ( ! $this->isUpdate() && is_string( $key ) ) {
            $this->merge( [ 'key' => Str::lower( trim( $key ) ) ] );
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

    /**
     * Whether the request relabels an existing class.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private function isUpdate(): bool
    {
        return null !== $this->route( 'class' );
    }
}
