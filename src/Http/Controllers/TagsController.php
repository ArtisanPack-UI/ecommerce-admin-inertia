<?php

/**
 * Tags list controller.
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
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Services\ProductTagService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\BulkActionRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\SaveTagRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog\TagsTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The tags list (`EcommerceAdmin/Tags/Index`, spec §7.3): add, rename in
 * the row, merge and delete (bulk), and export.
 *
 * A merge names its target in `merge_target_id`; `GET tags/merge?target=`
 * answers the confirmation for that target with a token bound to it.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class TagsController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable {
        bulk as protected runResourceBulk;
    }

    /**
     * The tags list.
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

        $user = $request->user();

        return Inertia::render( Pages::TAGS_INDEX, [
            'table'       => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
            'canCreate'   => $this->canEcommerce( 'create', Product::class ),
            'canUpdate'   => Authorization::allows( $user, 'product.update' ),
            'canDelete'   => Authorization::allows( $user, 'product.delete' ),
            'mergeTarget' => Pickers::field( 'tag' ),
            'productsUrl' => AdminRoutes::has( 'products.index' ) ? AdminRoutes::url( 'products.index' ) : null,
            'urls'        => [
                'store' => AdminRoutes::url( 'tags.store' ),
                'merge' => AdminRoutes::url( 'tags.merge' ),
            ],
        ] );
    }

    /**
     * Adds a tag.
     *
     * @since 1.0.0
     *
     * @param  SaveTagRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveTagRequest $request ): RedirectResponse
    {
        try {
            $tag = app( ProductTagService::class )->create( [ 'name' => (string) $request->validated( 'name' ) ] );
        } catch ( ProductWriteException $exception ) {
            throw ValidationException::withMessages( [ 'name' => (string) ( $exception->errors[0]['message'] ?? $exception->getMessage() ) ] );
        }

        Toasts::success( __( 'Tag ":name" added.', [ 'name' => $tag->name ] ) );

        return back( 303 );
    }

    /**
     * Renames a tag (name and slug).
     *
     * @since 1.0.0
     *
     * @param  SaveTagRequest  $request  The request.
     * @param  string          $tag      The tag id.
     *
     * @return RedirectResponse
     */
    public function update( SaveTagRequest $request, string $tag ): RedirectResponse
    {
        $model = ProductTag::query()->find( (int) $tag );

        if ( null === $model ) {
            return back( 303 );
        }

        try {
            app( ProductTagService::class )->update( $model, [ 'name' => (string) $request->validated( 'name' ), 'slug' => (string) $request->validated( 'slug' ) ] );
        } catch ( ProductWriteException $exception ) {
            $messages = [];

            foreach ( $exception->errors as $error ) {
                $messages[ 'slug' === ( $error['field'] ?? '' ) ? 'slug' : 'name' ][] = (string) $error['message'];
            }

            throw ValidationException::withMessages( $messages );
        }

        Toasts::success( __( 'Tag renamed to ":name".', [ 'name' => $model->name ] ) );

        return back( 303 );
    }

    /**
     * The merge confirmation for a target tag, with its token (JSON).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request, with `target`.
     *
     * @return JsonResponse
     */
    public function merge( Request $request ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );
        $this->authorizeEcommerceAbility( 'product.update' );

        $data   = $request->validate(
            [ 'target' => [ 'required', 'integer', Rule::exists( ProductTag::class, 'id' ) ] ],
            [],
            [ 'target' => __( 'tag to merge into' ) ],
        );
        $target = ProductTag::query()->findOrFail( (int) $data['target'] );
        $table  = $this->resourceTable( $request );

        return new JsonResponse( [
            'confirm' => TagsTable::mergeConfirmation( $target ),
            'token'   => ActionGuard::issue( $table->tokenContext(), 'bulk.' . TagsTable::MERGE, TagsTable::mergeTokenSubject( (int) $target->id ) ),
        ] );
    }

    /**
     * Runs a bulk action; a merge first checks its target.
     *
     * @since 1.0.0
     *
     * @param  BulkActionRequest  $request  The request.
     *
     * @return HttpResponse
     */
    public function bulk( BulkActionRequest $request ): HttpResponse
    {
        if ( TagsTable::MERGE === $request->input( 'action' ) ) {
            $this->authorizeEcommerce( 'viewAny', Product::class );
            $this->authorizeEcommerceAbility( 'product.update' );

            $request->validate(
                [ TagsTable::MERGE_TARGET => [ 'required', 'integer', Rule::exists( ProductTag::class, 'id' ) ] ],
                [],
                [ TagsTable::MERGE_TARGET => __( 'tag to merge into' ) ],
            );
        }

        return $this->runResourceBulk( $request );
    }

    /**
     * The tags table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new TagsTable();
    }
}
