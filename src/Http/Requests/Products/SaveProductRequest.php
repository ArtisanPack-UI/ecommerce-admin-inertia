<?php

/**
 * Save product request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Products\ProductForm;
use ArtisanPackUI\EcommerceAdminInertia\Support\Html;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator as ValidatorFacade;
use Illuminate\Validation\Validator;

/**
 * Validates the product form (`POST products`, `PUT products/{product}`).
 *
 * A new product needs `product.create`; a saved one needs the `update`
 * policy and a type that is still installed (a missing type's product is
 * read-only). A product id that doesn't exist is a 404 for users who may
 * list products and a 403 for anyone else. The fields are
 * {@see ProductForm}'s; the type panel's state (`panelState`) is checked
 * with its panel's rules, its errors under `panelState.*`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveProductRequest extends FormRequest
{
    /**
     * The product loaded from the route.
     *
     * @since 1.0.0
     *
     * @var Product|null
     */
    private ?Product $loaded = null;

    /**
     * The product being saved, or null for a new one.
     *
     * @since 1.0.0
     *
     * @return Product|null
     */
    public function product(): ?Product
    {
        $id = $this->route( 'product' );

        if ( null === $id ) {
            return null;
        }

        if ( null === $this->loaded ) {
            $this->loaded = Product::query()->find( (int) $id );

            if ( null === $this->loaded ) {
                if ( ! Gate::forUser( $this->user() )->allows( 'viewAny', Product::class ) ) {
                    throw new AuthorizationException( __( 'You are not allowed to do that.' ) );
                }

                abort( 404 );
            }
        }

        return $this->loaded;
    }

    /**
     * The form.
     *
     * @since 1.0.0
     *
     * @return ProductForm
     */
    public function form(): ProductForm
    {
        return new ProductForm( $this->product(), $this->all() );
    }

    /**
     * Whether the user may save the product.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $product = $this->product();
        $gate    = Gate::forUser( $this->user() );

        if ( null === $product ) {
            return $gate->allows( 'create', Product::class );
        }

        return ! ProductForm::isReadOnly( $product, $this->user() );
    }

    /**
     * The rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->form()->rules();
    }

    /**
     * The messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ProductForm::messages();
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
        return ProductForm::attributes();
    }

    /**
     * Checks the type panel's state with the panel's rules.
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
            $panelClass = $this->form()->panelClass();

            if ( null === $panelClass ) {
                return;
            }

            $state = $this->input( 'panelState' );
            $state = is_array( $state ) ? $state : [];
            $panel = ValidatorFacade::make( $state, $panelClass::rules( $state, $this->product() ), [], $panelClass::validationAttributes() );

            foreach ( $panel->errors()->messages() as $field => $messages ) {
                foreach ( $messages as $message ) {
                    $validator->errors()->add( 'panelState.' . $field, $message );
                }
            }
        } );
    }

    /**
     * Cleans the description's HTML before it is measured.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $description = $this->input( 'description' );

        if ( is_string( $description ) ) {
            $this->merge( [ 'description' => Html::clean( $description ) ] );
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
