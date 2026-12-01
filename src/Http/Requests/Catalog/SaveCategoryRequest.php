<?php

/**
 * Request to create or edit a category.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Creates (`product.create`) or edits (`product.update`) a category:
 * `name`, `slug`, `parent_id`, `description`, `icon` and `image_media_id`.
 *
 * The image must be the category's saved one or a media item the user may
 * view. The engine refuses a parent below the category itself.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SaveCategoryRequest extends CatalogRequest
{
    /**
     * The category being edited, or null when creating (or when it was
     * deleted meanwhile).
     *
     * @since 1.0.0
     *
     * @return ProductCategory|null
     */
    public function category(): ?ProductCategory
    {
        $id = $this->route( 'category' );

        return null === $id ? null : ProductCategory::query()->find( (int) $id );
    }

    /**
     * Whether the user may save.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        if ( ! $this->viewsScreen( 'categories' ) ) {
            return false;
        }

        return null === $this->route( 'category' )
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
        return [
            'name'           => [ 'required', 'string', 'max:255' ],
            'slug'           => [ 'nullable', 'string', 'max:255' ],
            'parent_id'      => [ 'nullable', 'integer', Rule::exists( ProductCategory::class, 'id' ) ],
            'description'    => [ 'nullable', 'string', 'max:5000' ],
            'icon'           => [ 'nullable', 'string', 'max:80' ],
            'image_media_id' => [ 'nullable', 'integer', 'min:1', DigitalDisks::viewableMedia( [ $this->category()?->image_media_id ] ) ],
        ];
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
            'name'           => __( 'name' ),
            'slug'           => __( 'slug' ),
            'parent_id'      => __( 'parent' ),
            'description'    => __( 'description' ),
            'icon'           => __( 'icon' ),
            'image_media_id' => __( 'image' ),
        ];
    }
}
