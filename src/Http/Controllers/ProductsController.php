<?php

/**
 * Products list and form controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products\SaveProductRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products\ProductFormPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ChildrenPanel;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ProductsTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The products list (`EcommerceAdmin/Products/Index`) and the product form
 * (`EcommerceAdmin/Products/Form`), ported from ecommerce-admin-livewire's
 * `Products\Index` and `Products\Form`.
 *
 * The form posts every field to `products.store` (a new product, which then
 * opens its edit page) or `products.update` (back to the form with a toast).
 * A failed save comes back with errors under the form's field names, and
 * the engine's refusals go on the field they name, with an error toast.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ProductsController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The products list.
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

        $table     = new ProductsTable();
        $canCreate = $this->canEcommerce( 'create', Product::class );
        $canImport = $canCreate || Authorization::allows( $request->user(), 'product.update' );

        return Inertia::render( Pages::PRODUCTS_INDEX, [
            'table'       => $table->props( TableState::fromRequest( $request ) ),
            'bulkOptions' => fn (): array => $table->bulkOptionsProps(),
            'canCreate'   => $canCreate,
            'canImport'   => $canImport,
            'urls'        => [
                'create'        => $canCreate && AdminRoutes::has( 'products.create' ) ? AdminRoutes::url( 'products.create' ) : null,
                'import'        => $canImport && AdminRoutes::has( 'products.import' ) ? AdminRoutes::url( 'products.import' ) : null,
                'exportCatalog' => AdminRoutes::has( 'products.export-catalog' ) ? AdminRoutes::url( 'products.export-catalog' ) : null,
            ],
        ] );
    }

    /**
     * Downloads the filtered catalog as re-importable CSV.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return HttpResponse
     */
    public function exportCatalog( Request $request ): HttpResponse
    {
        $this->authorizeEcommerce( 'viewAny', Product::class );

        $table = new ProductsTable();

        return $table->catalogDownload( $table->filteredQuery( TableState::fromRequest( $request ) ) );
    }

    /**
     * The new-product form.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function create( Request $request ): Response
    {
        $this->authorizeEcommerce( 'create', Product::class );

        return Inertia::render( Pages::PRODUCTS_FORM, ( new ProductFormPresenter( null, $request->user() ) )->props() );
    }

    /**
     * A product's form.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $product  The product id.
     *
     * @return Response
     */
    public function edit( Request $request, string $product ): Response
    {
        $model = $this->findProduct( $product );

        $this->authorizeEcommerce( 'view', $model );

        return Inertia::render( Pages::PRODUCTS_FORM, ( new ProductFormPresenter( $model, $request->user() ) )->props() );
    }

    /**
     * Creates a product, then opens its edit page. (A new product's stock
     * needs no token, so the save always returns it.)
     *
     * @since 1.0.0
     *
     * @param  SaveProductRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveProductRequest $request ): RedirectResponse
    {
        $saved = $this->save( $request );

        if ( null === $saved ) {
            return back( 303 );
        }

        Toasts::success( __( 'Product created.' ) );

        if ( AdminRoutes::has( 'products.edit' ) ) {
            return redirect()->to( AdminRoutes::url( 'products.edit', [ 'product' => $saved->getKey() ] ), 303 );
        }

        return back( 303 );
    }

    /**
     * Saves a product.
     *
     * @since 1.0.0
     *
     * @param  SaveProductRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveProductRequest $request ): RedirectResponse
    {
        // Null: a stock change's token was spent or expired (already toasted).
        if ( null === $this->save( $request ) ) {
            return back( 303 );
        }

        Toasts::success( __( 'Product saved.' ) );

        return back( 303 );
    }

    /**
     * A product's variants as select options (JSON), for the grouped and
     * bundled panels.
     *
     * @since 1.0.0
     *
     * @param  string  $product  The product id.
     *
     * @return JsonResponse
     */
    public function variants( string $product ): JsonResponse
    {
        $model = $this->findProduct( $product );

        $this->authorizeEcommerce( 'view', $model );

        return new JsonResponse( [ 'options' => ChildrenPanel::variantOptions( [ (int) $model->getKey() ] )[ (string) $model->getKey() ] ?? [] ] );
    }

    /**
     * The products table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new ProductsTable();
    }

    /**
     * Saves the form, toasting the engine's refusal.
     *
     * @since 1.0.0
     *
     * @param  SaveProductRequest  $request  The request.
     *
     * @throws ValidationException When the engine refuses a field.
     *
     * @return Product|null Null when a stock change's token was refused.
     */
    private function save( SaveProductRequest $request ): ?Product
    {
        try {
            return $request->form()->save( $request->validated() );
        } catch ( ValidationException $exception ) {
            Toasts::error( __( 'The product was not saved.' ), (string) ( array_values( $exception->errors() )[0][0] ?? '' ) );

            throw $exception;
        }
    }

    /**
     * A product, or a 404 for users who may list products (403 for anyone
     * else, so ids can't be probed).
     *
     * @since 1.0.0
     *
     * @param  string  $id  The product id.
     *
     * @return Product
     */
    private function findProduct( string $id ): Product
    {
        $product = Product::query()->find( (int) $id );

        if ( null === $product ) {
            $this->authorizeEcommerce( 'viewAny', Product::class );

            abort( 404 );
        }

        return $product;
    }
}
