<?php

/**
 * Product import controller.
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
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products\CheckProductImportRequest;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Products\UploadProductImportRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products\ProductImportPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductImports;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * The product CSV import (`EcommerceAdmin/Products/Import`), ported from
 * ecommerce-admin-livewire's `Products\Import`: upload → match columns →
 * dry run → apply on the queue → progress.
 *
 * The screen opens the import named by the `import` query parameter, or
 * else the user's latest unfinished one (unless `fresh` asks for the upload
 * step, as after a discard). Every write names its import in the
 * URL and sends the user back to it. Applying needs the one-shot token the
 * check step's props carry, so a double submit queues the job once. Imports
 * belong to the user who uploaded them; another user's id is treated as
 * missing.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ProductImportsController extends Controller
{
    use AuthorizesEcommerce;

    /**
     * The import screen.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        $this->authorizeScreen( $request );

        $id    = $request->query( 'import' );
        $state = is_string( $id ) ? $this->state( $request, $id ) : null;

        // `fresh` (after a discard) opens the upload step, as Livewire's reset did.
        if ( null === $state && ! $request->boolean( 'fresh' ) ) {
            $state = ProductImports::latestUnfinishedFor( $request->user()?->getAuthIdentifier() );
        }

        return Inertia::render( Pages::PRODUCTS_IMPORT, ProductImportPresenter::present( $state, $request->user() ) );
    }

    /**
     * Stores an uploaded CSV and guesses its column mapping.
     *
     * @since 1.0.0
     *
     * @param  UploadProductImportRequest  $request  The request.
     *
     * @throws ValidationException When the file can't be imported.
     *
     * @return RedirectResponse
     */
    public function upload( UploadProductImportRequest $request ): RedirectResponse
    {
        $file   = $request->file( 'csv' );
        $userId = (string) $request->user()?->getAuthIdentifier();
        $state  = null;

        $error = Csv::withLocalUpload( $file, static function ( string $path ) use ( $file, $userId, &$state ): ?string {
            $read = Csv::read( $path, 1 );
            $max  = ProductImportPresenter::maxRows();

            if ( [] === $read['headers'] || 0 === $read['total'] ) {
                return __( 'The file has no rows.' );
            }

            if ( $read['total'] > $max ) {
                return trans_choice( 'The file has more than :count row.|The file has more than :count rows.', $max, [ 'count' => $max ] );
            }

            if ( count( $read['headers'] ) !== count( array_unique( $read['headers'] ) ) ) {
                return __( 'Two columns in the file have the same header.' );
            }

            $state           = ProductImports::create( $userId, $path, $file->getClientOriginalName(), $read['headers'], $read['total'] );
            $state['sample'] = ProductImportPresenter::sampleRow( $read['headers'], (array) ( $read['rows'][0] ?? [] ) );
            $state           = ProductImports::save( $state );

            return null;
        } );

        if ( null !== $error ) {
            throw ValidationException::withMessages( [ 'csv' => $error ] );
        }

        return $this->toImport( (array) $state );
    }

    /**
     * Saves the mapping and dry-runs the file.
     *
     * @since 1.0.0
     *
     * @param  CheckProductImportRequest  $request  The request.
     * @param  string                     $import   The import id.
     *
     * @throws ValidationException When the mapping is unusable.
     *
     * @return RedirectResponse
     */
    public function check( CheckProductImportRequest $request, string $import ): RedirectResponse
    {
        $state = $this->findOrFail( $request, $import );

        if ( ! in_array( $state['status'], [ 'mapping', 'checked' ], true ) ) {
            return $this->toImport( $state );
        }

        $positional = (array) $request->validated( 'mapping', [] );
        $mapping    = [];

        foreach ( (array) $state['headers'] as $index => $header ) {
            $mapping[ (string) $header ] = (string) ( $positional[ $index ] ?? '' );
        }

        $used = array_values( array_filter( $mapping ) );

        if ( count( $used ) !== count( array_unique( $used ) ) ) {
            throw ValidationException::withMessages( [ 'mapping' => __( 'Each column can be mapped from only one header.' ) ] );
        }

        if ( [] === array_intersect( $used, ProductImportPresenter::KEY_COLUMNS ) ) {
            throw ValidationException::withMessages( [ 'mapping' => __( 'Map at least one of SKU, slug, name, or variant SKU so rows can be matched.' ) ] );
        }

        $state['mapping'] = $mapping;
        $state['message'] = null;
        $state['report']  = ProductImports::withSource( $state, static function ( string $path ) use ( $mapping ): array {
            $context = [];
            $rows    = [];
            $counts  = [ 'create' => 0, 'update' => 0, 'error' => 0 ];
            $read    = Csv::read( $path, ProductImportPresenter::maxRows() )['rows'];

            ProductCsv::preload( array_map( static fn ( array $row ): array => ProductImports::mapRow( $row, $mapping ), $read ), $context );

            foreach ( $read as $row ) {
                $result = ProductCsv::check( ProductImports::mapRow( $row, $mapping ), $context );
                $kind   = 'error' === $result['action'] ? 'error' : ( str_starts_with( $result['action'], 'create' ) ? 'create' : 'update' );

                ++$counts[ $kind ];
                $rows[] = [ 'line' => (int) $row['__line'] ] + $result;
            }

            return [ 'counts' => $counts, 'rows' => $rows ];
        } );
        $state['status']  = 'checked';

        return $this->toImport( self::saveChecked( $state ) );
    }

    /**
     * Goes back from the dry run to the column matching.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return RedirectResponse
     */
    public function editMapping( Request $request, string $import ): RedirectResponse
    {
        $state = $this->findOrFail( $request, $import );

        if ( 'checked' === $state['status'] ) {
            $state['status'] = 'mapping';
            $state['report'] = null;
            $state           = ProductImports::save( $state );
        }

        return $this->toImport( $state );
    }

    /**
     * Queues the checked import (needs the apply token).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return RedirectResponse
     */
    public function apply( Request $request, string $import ): RedirectResponse
    {
        $state = $this->findOrFail( $request, $import );

        if ( 'checked' === $state['status'] ) {
            ActionGuard::run(
                (string) $request->input( 'token' ),
                ProductImportPresenter::TOKEN_CONTEXT,
                'apply',
                static fn (): array => ProductImports::dispatch( $state ),
                (string) $state['id'],
            );
        }

        return $this->toImport( $state );
    }

    /**
     * Resumes a stopped import from the next row (needs the resume token,
     * so a double submit queues it once).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return RedirectResponse
     */
    public function resume( Request $request, string $import ): RedirectResponse
    {
        $state = $this->findOrFail( $request, $import );

        if ( 'failed' === $state['status'] && $state['processed'] < $state['total'] && ProductImports::hasSource( $state ) ) {
            ActionGuard::run(
                (string) $request->input( 'token' ),
                ProductImportPresenter::TOKEN_CONTEXT,
                'resume',
                static fn (): array => ProductImports::dispatch( $state ),
                (string) $state['id'],
            );
        }

        return $this->toImport( $state );
    }

    /**
     * Discards an import that isn't running, with its file.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return RedirectResponse
     */
    public function discard( Request $request, string $import ): RedirectResponse
    {
        $this->authorizeScreen( $request );

        $state = $this->state( $request, $import );

        if ( null !== $state && ! in_array( $state['status'], ProductImports::ACTIVE, true ) ) {
            ProductImports::delete( $state );
        }

        return redirect()->to( AdminRoutes::url( 'products.import', [ 'fresh' => 1 ] ), 303 );
    }

    /**
     * Downloads the failed rows as CSV.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return HttpResponse
     */
    public function errors( Request $request, string $import ): HttpResponse
    {
        $state = $this->findOrFail( $request, $import );

        return response( ProductImports::errorsCsv( $state ), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="product-import-errors-' . substr( (string) $state['id'], 0, 8 ) . '.csv"',
        ] );
    }

    /**
     * Downloads the sample file.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return HttpResponse
     */
    public function sample( Request $request ): HttpResponse
    {
        $this->authorizeScreen( $request );

        return response( (string) file_get_contents( dirname( __DIR__, 3 ) . '/resources/samples/products-import-sample.csv' ), 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products-import-sample.csv"',
        ] );
    }

    /**
     * The import's progress (JSON), polled while it runs.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $import   The import id.
     *
     * @return JsonResponse
     */
    public function progress( Request $request, string $import ): JsonResponse
    {
        return new JsonResponse( ProductImportPresenter::poll( $this->findOrFail( $request, $import ) ) );
    }

    /**
     * Answers 403 unless the user may create or update products.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return void
     */
    private function authorizeScreen( Request $request ): void
    {
        if ( ! $this->canEcommerce( 'create', Product::class ) && ! Authorization::allows( $request->user(), 'product.update' ) ) {
            $this->denyEcommerce();
        }
    }

    /**
     * The user's import, failed if its worker died, or null.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $id       The import id.
     *
     * @return array<string, mixed>|null
     */
    private function state( Request $request, string $id ): ?array
    {
        $state = ProductImports::findFor( $id, $request->user()?->getAuthIdentifier() );

        return null === $state ? null : ProductImports::failIfAbandoned( $state );
    }

    /**
     * The user's import, or a 404.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $id       The import id.
     *
     * @return array<string, mixed>
     */
    private function findOrFail( Request $request, string $id ): array
    {
        $this->authorizeScreen( $request );

        $state = $this->state( $request, $id );

        abort_if( null === $state, 404 );

        return $state;
    }

    /**
     * Back to an import's screen.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The import.
     *
     * @return RedirectResponse
     */
    private function toImport( array $state ): RedirectResponse
    {
        return redirect()->to( AdminRoutes::url( 'products.import', [ 'import' => (string) $state['id'] ] ), 303 );
    }

    /**
     * Saves a dry run's result, unless the import moved on while the dry
     * run was going (applied from another tab, say): the state is re-read
     * under the import's lock and kept when it is no longer at the mapping
     * or checked step.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  The checked state.
     *
     * @return array<string, mixed> The saved state, or the newer one.
     */
    private static function saveChecked( array $state ): array
    {
        $lock = Cache::lock( ProductImports::lockKey( (string) $state['id'] ), 10 );

        if ( ! $lock->get() ) {
            return ProductImports::find( (string) $state['id'] ) ?? $state;
        }

        try {
            $current = ProductImports::find( (string) $state['id'] );

            if ( null === $current || ! in_array( $current['status'], [ 'mapping', 'checked' ], true ) ) {
                return $current ?? $state;
            }

            return ProductImports::save( $state );
        } finally {
            $lock->release();
        }
    }
}
