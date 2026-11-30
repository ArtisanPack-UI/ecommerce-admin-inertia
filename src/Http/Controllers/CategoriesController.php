<?php

/**
 * Category tree controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Services\ProductCategoryService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\DeleteCategoryRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\SaveCategoryRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Catalog\CategoriesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The category tree (`EcommerceAdmin/Categories/Index`, spec §7.2): create,
 * edit (name, slug, parent, description, image, icon), delete, and reorder
 * within a parent, with each category's product count.
 *
 * - Writes go through the engine's `ProductCategoryService`, which refuses a
 *   parent that is the category itself or one of its descendants; the
 *   parent choices leave those out too.
 * - The edit form (`GET categories/{category}/edit`) and the delete
 *   confirmation (`GET categories/{category}/delete`) are JSON.
 * - Deleting a category with subcategories says where they go: up to its
 *   own parent (the engine's default), up to the top level, or under
 *   another category. The delete needs the confirmation's one-time token,
 *   and never deletes products.
 * - Reordering is "move up" / "move down", so it works by keyboard. The
 *   order in the tree is the storefront order.
 *
 * Categories have no policy of their own; the screen uses the product
 * abilities (spec §6).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class CategoriesController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The category tree.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );

        return Inertia::render( Pages::CATEGORIES_INDEX, CategoriesPresenter::present( $request->user() ) );
    }

    /**
     * Creates a category.
     *
     * @since 1.0.0
     *
     * @param  SaveCategoryRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveCategoryRequest $request ): RedirectResponse
    {
        $data = $this->attributes( $request );

        if ( '' !== trim( (string) $request->validated( 'slug' ) ) ) {
            $data['slug'] = (string) $request->validated( 'slug' );
        }

        $category = $this->write( static fn (): ProductCategory => app( ProductCategoryService::class )->create( $data ) );

        Toasts::success( __( 'Category ":name" saved.', [ 'name' => $category->name ] ) );

        return back( 303 );
    }

    /**
     * A category's edit form (JSON).
     *
     * @since 1.0.0
     *
     * @param  string  $category  The category id.
     *
     * @return JsonResponse
     */
    public function edit( string $category ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );
        $this->authorizeEcommerceAbility( 'product.update' );

        $model = ProductCategory::query()->find( (int) $category );

        abort_if( null === $model, 404 );

        return new JsonResponse( CategoriesPresenter::form( $model ) );
    }

    /**
     * Saves a category. Moving it to a new parent puts it at the end of its
     * new siblings.
     *
     * @since 1.0.0
     *
     * @param  SaveCategoryRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveCategoryRequest $request ): RedirectResponse
    {
        $category = $request->category();

        abort_if( null === $category, 404 );

        $data         = $this->attributes( $request );
        $data['slug'] = (string) $request->validated( 'slug' );

        if ( $category->parent_id !== $data['parent_id'] ) {
            $data['position'] = (int) ProductCategory::query()->where( 'parent_id', $data['parent_id'] )->max( 'position' ) + 1;
        }

        $this->write( static fn (): ProductCategory => app( ProductCategoryService::class )->update( $category, $data ) );

        Toasts::success( __( 'Category ":name" saved.', [ 'name' => $category->name ] ) );

        return back( 303 );
    }

    /**
     * Moves a category one place up (`direction` -1) or down (1) among its
     * siblings.
     *
     * @since 1.0.0
     *
     * @param  Request  $request   The request.
     * @param  string   $category  The category id.
     *
     * @return RedirectResponse
     */
    public function move( Request $request, string $category ): RedirectResponse
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );
        $this->authorizeEcommerceAbility( 'product.update' );

        $model  = ProductCategory::query()->find( (int) $category );
        $offset = (int) $request->input( 'direction' );

        if ( null === $model || ! in_array( $offset, [ -1, 1 ], true ) ) {
            return back( 303 );
        }

        $siblings = ProductCategory::query()
            ->where( 'parent_id', $model->parent_id )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->pluck( 'id' )
            ->map( static fn ( mixed $sibling ): int => (int) $sibling )
            ->all();

        $from = array_search( (int) $model->id, $siblings, true );
        $to   = false === $from ? false : $from + $offset;

        if ( false === $to || $to < 0 || $to >= count( $siblings ) ) {
            return back( 303 );
        }

        [ $siblings[ $from ], $siblings[ $to ] ] = [ $siblings[ $to ], $siblings[ $from ] ];

        app( ProductCategoryService::class )->reorder( $model->parent_id, $siblings );

        return back( 303 );
    }

    /**
     * A category's delete confirmation (JSON).
     *
     * @since 1.0.0
     *
     * @param  string  $category  The category id.
     *
     * @return JsonResponse
     */
    public function deletion( string $category ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );
        $this->authorizeEcommerceAbility( 'product.delete' );

        $model = ProductCategory::query()->find( (int) $category );

        abort_if( null === $model, 404 );

        return new JsonResponse( CategoriesPresenter::deletion( $model ) );
    }

    /**
     * Deletes a category, once per token.
     *
     * Its subcategories move to the chosen target first; its products are
     * unlinked (they stay in the catalog). An engine refusal rolls back the
     * moves and the delete.
     *
     * @since 1.0.0
     *
     * @param  DeleteCategoryRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function destroy( DeleteCategoryRequest $request ): RedirectResponse
    {
        $category = $request->category();

        if ( null === $category ) {
            return back( 303 );
        }

        $hasChildren = $request->hasChildren();
        $target      = (string) $request->validated( 'children_target', 'parent' );
        $targetId    = 'other' === $target ? (int) $request->validated( 'children_target_id' ) : null;
        $name        = (string) $category->name;

        try {
            $deleted = ActionGuard::run(
                (string) $request->validated( 'token' ),
                CategoriesPresenter::TOKEN_CONTEXT,
                'delete',
                static fn (): bool => DB::transaction( static function () use ( $category, $hasChildren, $target, $targetId ): bool {
                    $service = app( ProductCategoryService::class );

                    if ( $hasChildren && in_array( $target, [ 'top', 'other' ], true ) ) {
                        $next = (int) ProductCategory::query()->where( 'parent_id', $targetId )->max( 'position' ) + 1;

                        foreach ( ProductCategory::query()->where( 'parent_id', $category->id )->orderBy( 'position' )->orderBy( 'id' )->get() as $child ) {
                            $service->update( $child, [ 'parent_id' => $targetId, 'position' => $next++ ] );
                        }
                    }

                    $service->delete( $category );

                    return true;
                } ),
                $category,
            );
        } catch ( ProductWriteException $exception ) {
            Toasts::error( __( 'The category was not deleted.' ), (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) );

            return back( 303 );
        }

        if ( true === $deleted ) {
            Toasts::success( __( 'Category ":name" deleted.', [ 'name' => $name ] ) );
        }

        return back( 303 );
    }

    /**
     * The attributes every save writes.
     *
     * @since 1.0.0
     *
     * @param  SaveCategoryRequest  $request  The request.
     *
     * @return array<string, mixed>
     */
    private function attributes( SaveCategoryRequest $request ): array
    {
        return [
            'name'           => (string) $request->validated( 'name' ),
            'parent_id'      => self::idOrNull( $request->validated( 'parent_id' ) ),
            'description'    => (string) $request->validated( 'description' ),
            'icon'           => (string) $request->validated( 'icon' ),
            'image_media_id' => self::idOrNull( $request->validated( 'image_media_id' ) ),
        ];
    }

    /**
     * Runs an engine write, turning its refusals into field errors.
     *
     * @since 1.0.0
     *
     * @param  callable(): ProductCategory  $write  The write.
     *
     * @throws ValidationException
     *
     * @return ProductCategory
     */
    private function write( callable $write ): ProductCategory
    {
        try {
            return $write();
        } catch ( ProductWriteException $exception ) {
            $messages = [];

            foreach ( $exception->errors as $error ) {
                $messages[ (string) ( $error['field'] ?? 'name' ) ][] = (string) $error['message'];
            }

            throw ValidationException::withMessages( $messages );
        }
    }

    /**
     * A positive id, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  Input.
     *
     * @return int|null
     */
    private static function idOrNull( mixed $value ): ?int
    {
        return is_numeric( $value ) && (int) $value > 0 ? (int) $value : null;
    }
}
