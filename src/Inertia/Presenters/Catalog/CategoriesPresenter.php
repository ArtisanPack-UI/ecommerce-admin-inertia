<?php

/**
 * Category tree presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The props of the category tree (`EcommerceAdmin/Categories/Index`), its
 * edit form and its delete confirmation (spec §7.2).
 *
 * Categories have no policy of their own; the screen uses the product
 * abilities (spec §6).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class CategoriesPresenter
{
    /**
     * The context the delete tokens are scoped to.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TOKEN_CONTEXT = 'categories';

    /**
     * The media-library context of the category image.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MEDIA_CONTEXT = 'ecommerce-category-image';

    /**
     * How deep the tree is walked.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_DEPTH = 50;

    /**
     * The page props (typed as `CategoriesPageProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The signed-in user.
     *
     * @return array<string, mixed>
     */
    public static function present( ?Authenticatable $user ): array
    {
        $categories = self::categories();
        $byParent   = self::byParent( $categories );
        $canUpdate  = Authorization::allows( $user, 'product.update' );
        $canDelete  = Authorization::allows( $user, 'product.delete' );

        return [
            'tree'          => array_map( static fn ( array $row ): array => self::row( $row, $canUpdate, $canDelete ), self::flatten( $byParent, '0', 0 ) ),
            'total'         => $categories->count(),
            'canCreate'     => Gate::forUser( $user )->allows( 'create', Product::class ),
            'canUpdate'     => $canUpdate,
            'canDelete'     => $canDelete,
            'parentOptions' => self::options( $byParent, [] ),
            'mediaLibrary'  => ProductMedia::libraryInstalled(),
            'mediaContext'  => self::MEDIA_CONTEXT,
            'urls'          => [
                'store' => AdminRoutes::url( 'categories.store' ),
            ],
        ];
    }

    /**
     * A category's edit form (typed as `CategoryForm` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  ProductCategory  $category  The category.
     *
     * @return array<string, mixed>
     */
    public static function form( ProductCategory $category ): array
    {
        $byParent = self::byParent( self::categories() );
        $mediaId  = null === $category->image_media_id ? null : (int) $category->image_media_id;

        return [
            'id'            => (int) $category->id,
            'values'        => [
                'name'           => (string) $category->name,
                'slug'           => (string) $category->slug,
                'parent_id'      => null === $category->parent_id ? null : (int) $category->parent_id,
                'description'    => (string) ( $category->description ?? '' ),
                'icon'           => (string) ( $category->icon ?? '' ),
                'image_media_id' => $mediaId,
            ],
            'parentOptions' => self::options( $byParent, self::subtreeIds( (int) $category->id ) ),
            'imageUrl'      => ProductMedia::mediaUrl( $mediaId ),
            'url'           => AdminRoutes::url( 'categories.update', [ 'category' => $category->id ] ),
        ];
    }

    /**
     * A category's delete confirmation (typed as `CategoryDeletion` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  ProductCategory  $category  The category.
     *
     * @return array<string, mixed>
     */
    public static function deletion( ProductCategory $category ): array
    {
        $byParent = self::byParent( self::categories() );
        $children = count( $byParent->get( (string) $category->id, [] ) );
        $parent   = null === $category->parent_id ? null : ProductCategory::query()->find( $category->parent_id );

        return [
            'id'            => (int) $category->id,
            'title'         => __( 'Delete ":name"?', [ 'name' => $category->name ] ),
            'children'      => $children,
            'parent'        => null === $parent ? null : [ 'id' => (int) $parent->id, 'name' => (string) $parent->name ],
            'targetOptions' => 0 === $children ? [] : self::options( $byParent, self::subtreeIds( (int) $category->id ) ),
            'focusAfter'    => self::focusAfterDelete( $category ),
            'token'         => ActionGuard::issue( self::TOKEN_CONTEXT, 'delete', $category ),
            'url'           => AdminRoutes::url( 'categories.destroy', [ 'category' => $category->id ] ),
        ];
    }

    /**
     * The category and every category below it.
     *
     * @since 1.0.0
     *
     * @param  int  $id  Category id.
     *
     * @return array<int, int>
     */
    public static function subtreeIds( int $id ): array
    {
        $parents = DB::table( ( new ProductCategory() )->getTable() )->pluck( 'parent_id', 'id' );
        $ids     = [ $id ];

        for ( $i = 0; $i < count( $ids ); $i++ ) {
            foreach ( $parents as $child => $parent ) {
                if ( (int) $parent === $ids[ $i ] && ! in_array( (int) $child, $ids, true ) ) {
                    $ids[] = (int) $child;
                }
            }
        }

        return $ids;
    }

    /**
     * The row that takes focus once a category is deleted: the sibling
     * before it, else its parent, else the sibling after it.
     *
     * @since 1.0.0
     *
     * @param  ProductCategory  $category  The category being deleted.
     *
     * @return int|null Null when the tree will be empty.
     */
    public static function focusAfterDelete( ProductCategory $category ): ?int
    {
        $siblings = ProductCategory::query()
            ->where( 'parent_id', $category->parent_id )
            ->whereKeyNot( $category->id )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get( [ 'id', 'position' ] );

        $before = $siblings->filter( static fn ( ProductCategory $sibling ): bool => $sibling->position < $category->position || ( $sibling->position === $category->position && $sibling->id < $category->id ) )->last();
        $id     = $before?->id ?? $category->parent_id ?? $siblings->first()?->id;

        return null === $id ? null : (int) $id;
    }

    /**
     * Every category with its product count, in tree order.
     *
     * @since 1.0.0
     *
     * @return Collection<int, ProductCategory>
     */
    private static function categories(): Collection
    {
        return ProductCategory::query()
            ->withCount( 'products' )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get( [ 'id', 'parent_id', 'name', 'slug', 'icon', 'image_media_id', 'position' ] );
    }

    /**
     * Categories grouped by parent id (`0` for the top level).
     *
     * @since 1.0.0
     *
     * @param  Collection<int, ProductCategory>  $categories  The categories.
     *
     * @return Collection<string, Collection<int, ProductCategory>>
     */
    private static function byParent( Collection $categories ): Collection
    {
        return $categories->groupBy( static fn ( ProductCategory $category ): string => (string) ( $category->parent_id ?? 0 ) );
    }

    /**
     * A tree row.
     *
     * @since 1.0.0
     *
     * @param  array{category: ProductCategory, depth: int, first: bool, last: bool, children: int, position: int, siblings: int}  $row        The row.
     * @param  bool                                                                                                                  $canUpdate  Whether the user may edit and move.
     * @param  bool                                                                                                                  $canDelete  Whether the user may delete.
     *
     * @return array<string, mixed>
     */
    private static function row( array $row, bool $canUpdate, bool $canDelete ): array
    {
        $category = $row['category'];
        $id       = (int) $category->id;
        $name     = (string) $category->name;
        $products = (int) $category->products_count;

        return [
            'id'            => $id,
            'parentId'      => null === $category->parent_id ? null : (int) $category->parent_id,
            'name'          => $name,
            'slug'          => (string) $category->slug,
            'icon'          => '' === (string) $category->icon ? null : (string) $category->icon,
            'depth'         => $row['depth'],
            'indent'        => min( $row['depth'], 8 ),
            'first'         => $row['first'],
            'last'          => $row['last'],
            'position'      => $row['position'],
            'siblings'      => $row['siblings'],
            'children'      => $row['children'],
            'childrenLabel' => 0 === $row['children'] ? null : trans_choice( ':count subcategory|:count subcategories', $row['children'], [ 'count' => $row['children'] ] ),
            'products'      => $products,
            'productsLabel' => trans_choice( ':count product|:count products', $products, [ 'count' => $products ] ),
            'labels'        => [
                'add'    => __( 'Add a subcategory to :name', [ 'name' => $name ] ),
                'up'     => __( 'Move :name up', [ 'name' => $name ] ),
                'down'   => __( 'Move :name down', [ 'name' => $name ] ),
                'edit'   => __( 'Edit :name', [ 'name' => $name ] ),
                'delete' => __( 'Delete :name', [ 'name' => $name ] ),
            ],
            'urls'          => [
                'edit'   => $canUpdate ? AdminRoutes::url( 'categories.edit', [ 'category' => $id ] ) : null,
                'move'   => $canUpdate ? AdminRoutes::url( 'categories.move', [ 'category' => $id ] ) : null,
                'delete' => $canDelete ? AdminRoutes::url( 'categories.deletion', [ 'category' => $id ] ) : null,
            ],
        ];
    }

    /**
     * The tree as a flat, depth-annotated list in display order.
     *
     * @since 1.0.0
     *
     * @param  Collection<string, Collection<int, ProductCategory>>  $byParent  Categories grouped by parent id.
     * @param  string                                                $parent    Parent key.
     * @param  int                                                   $depth     Depth of the parent's children.
     *
     * @return array<int, array{category: ProductCategory, depth: int, first: bool, last: bool, children: int, position: int, siblings: int}>
     */
    private static function flatten( Collection $byParent, string $parent, int $depth ): array
    {
        $rows     = [];
        $siblings = $byParent->get( $parent, collect() )->values();
        $count    = $siblings->count();

        foreach ( $siblings as $index => $category ) {
            $rows[] = [
                'category' => $category,
                'depth'    => $depth,
                'first'    => 0 === $index,
                'last'     => $count - 1 === $index,
                'children' => count( $byParent->get( (string) $category->id, [] ) ),
                'position' => $index + 1,
                'siblings' => $count,
            ];

            if ( $depth < self::MAX_DEPTH ) {
                array_push( $rows, ...self::flatten( $byParent, (string) $category->id, $depth + 1 ) );
            }
        }

        return $rows;
    }

    /**
     * Options for a parent choice: every category in tree order with its
     * depth shown, minus `$excluded`.
     *
     * @since 1.0.0
     *
     * @param  Collection<string, Collection<int, ProductCategory>>  $byParent  Categories grouped by parent id.
     * @param  array<int, int>                                       $excluded  Ids to leave out.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function options( Collection $byParent, array $excluded ): array
    {
        $options = [];

        foreach ( self::flatten( $byParent, '0', 0 ) as $row ) {
            if ( ! in_array( (int) $row['category']->id, $excluded, true ) ) {
                $options[] = [
                    'value' => (string) $row['category']->id,
                    'label' => str_repeat( '— ', $row['depth'] ) . $row['category']->name,
                ];
            }
        }

        return $options;
    }
}
