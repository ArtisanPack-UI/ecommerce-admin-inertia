<?php

/**
 * Request to delete a category.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog;

use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\CategoriesPresenter;
use Illuminate\Validation\Rule;

/**
 * Deletes a category (`product.delete`) with its confirmation `token`.
 * A category with subcategories also says where they go:
 * `children_target` (`parent`, `top` or `other`) and, for `other`,
 * `children_target_id`, a category outside the one being deleted.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DeleteCategoryRequest extends CatalogRequest
{
    /**
     * The category, or null when it is already gone.
     *
     * @since 1.0.0
     *
     * @return ProductCategory|null
     */
    public function category(): ?ProductCategory
    {
        return ProductCategory::query()->find( (int) $this->route( 'category' ) );
    }

    /**
     * Whether the category has subcategories.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function hasChildren(): bool
    {
        return ProductCategory::query()->where( 'parent_id', (int) $this->route( 'category' ) )->exists();
    }

    /**
     * Whether the user may delete categories.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->viewsScreen( 'categories' ) && $this->allows( 'product.delete' );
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
        $rules = [ 'token' => [ 'required', 'string' ] ];

        if ( $this->hasChildren() ) {
            $rules['children_target']    = [ 'required', Rule::in( [ 'parent', 'top', 'other' ] ) ];
            $rules['children_target_id'] = [
                'nullable',
                'required_if:children_target,other',
                'integer',
                Rule::exists( ProductCategory::class, 'id' ),
                Rule::notIn( CategoriesPresenter::subtreeIds( (int) $this->route( 'category' ) ) ),
            ];
        }

        return $rules;
    }

    /**
     * The custom messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [ 'children_target_id.not_in' => __( 'Choose a category outside the one being deleted.' ) ];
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
        return [ 'children_target_id' => __( 'new parent' ) ];
    }
}
