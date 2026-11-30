<?php

/**
 * Product import request.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The base of the product import's write requests: the import screen is
 * for users who may create products or update them (`product.update`), as
 * in ecommerce-admin-livewire.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class ProductImportRequest extends FormRequest
{
    /**
     * Whether the user may import products.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return Gate::forUser( $this->user() )->allows( 'create', Product::class ) || Authorization::allows( $this->user(), 'product.update' );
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
