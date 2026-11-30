<?php

/**
 * Request to add or rename a tag.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\Product;
use Illuminate\Support\Facades\Gate;

/**
 * Adds a tag (`name`, with `product.create`) or renames one (`name` and
 * `slug`, with `product.update`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveTagRequest extends CatalogRequest
{
    /**
     * Whether the user may save.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        if ( ! $this->viewsScreen( 'tags' ) ) {
            return false;
        }

        return null === $this->route( 'tag' )
            ? Gate::forUser( $this->user() )->allows( 'create', Product::class )
            : $this->allows( 'product.update' );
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
        $rules = [ 'name' => [ 'required', 'string', 'max:120' ] ];

        if ( null !== $this->route( 'tag' ) ) {
            $rules['slug'] = [ 'required', 'string', 'max:120' ];
        }

        return $rules;
    }

    /**
     * The field names in messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __( 'tag name' ),
            'slug' => __( 'slug' ),
        ];
    }
}
