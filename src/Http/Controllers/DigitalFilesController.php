<?php

/**
 * Digital files list controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\DigitalFileService;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\Catalog\SaveDigitalFileRequest;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog\DigitalFilesTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The digital files list (`EcommerceAdmin/DigitalFiles/Index`, spec §7.5):
 * create and edit files in a drawer (on a private disk path or from the
 * media library), delete, archive and export.
 *
 * The drawer's form for an existing file is `GET digital-files/{file}/edit`
 * and a product's variants are `GET digital-files/variants?product=` (both
 * JSON). Changing a saved version tells the customers who bought the file.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DigitalFilesController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The media-library context of the file choice.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MEDIA_CONTEXT = 'ecommerce-digital-files-screen';

    /**
     * The digital files list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', DigitalFile::class );

        $user = $request->user();
        $kept = $request->session()->get( DigitalFilesTable::KEPT_SESSION_KEY, [] );

        return Inertia::render( Pages::DIGITAL_FILES_INDEX, [
            'table'           => $this->resourceTable( $request )->props( TableState::fromRequest( $request ) ),
            'canCreate'       => $this->canEcommerce( 'create', DigitalFile::class ),
            'canUpdate'       => Authorization::allows( $user, 'digitalFile.update' ),
            'canDelete'       => Authorization::allows( $user, 'digitalFile.delete' ),
            'canViewProducts' => $this->canEcommerce( 'viewAny', Product::class ),
            'keptIds'         => array_values( array_map( 'intval', is_array( $kept ) ? $kept : [] ) ),
            'productPicker'   => Pickers::field( 'product' ),
            'diskOptions'     => ControlOptions::from( DigitalDisks::options() ),
            'defaults'        => self::blankForm(),
            'mediaLibrary'    => ProductMedia::libraryInstalled(),
            'mediaContext'    => self::MEDIA_CONTEXT,
            'urls'            => [
                'store'    => AdminRoutes::url( 'digital-files.store' ),
                'variants' => AdminRoutes::url( 'digital-files.variants' ),
            ],
        ] );
    }

    /**
     * Creates a file.
     *
     * @since 1.0.0
     *
     * @param  SaveDigitalFileRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function store( SaveDigitalFileRequest $request ): RedirectResponse
    {
        $file = app( DigitalFileService::class )->create( $this->attributes( $request ) );

        Toasts::success( __( 'File ":label" saved.', [ 'label' => $file->label ] ) );

        return back( 303 );
    }

    /**
     * A file's drawer form (JSON).
     *
     * @since 1.0.0
     *
     * @param  string  $file  The file id.
     *
     * @return JsonResponse
     */
    public function edit( string $file ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', DigitalFile::class );

        $model = DigitalFile::query()->with( 'variant' )->find( (int) $file );

        if ( null === $model ) {
            $this->authorizeEcommerceAbility( 'digitalFile.update' );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'update', $model );

        $productId = $model->product_id ?? $model->variant?->product_id;
        $mediaId   = null === $model->media_id ? null : (int) $model->media_id;

        return new JsonResponse( [
            'id'             => (int) $model->id,
            'values'         => [
                'product_id'         => null === $productId ? null : (int) $productId,
                'product_variant_id' => null === $model->product_variant_id ? null : (int) $model->product_variant_id,
                'label'              => (string) $model->label,
                'version'            => (string) ( $model->version ?? '' ),
                'is_streaming_only'  => (bool) $model->is_streaming_only,
                'source'             => null === $mediaId ? 'path' : 'media',
                'disk'               => (string) ( $model->disk ?? DigitalDisks::default() ),
                'path'               => (string) ( $model->path ?? '' ),
                'media_id'           => $mediaId,
                'is_archived'        => null !== $model->archived_at,
            ],
            'savedVersion'   => $model->version,
            'productPicker'  => Pickers::field( 'product', null === $productId ? [] : [ (int) $productId ] ),
            'variantOptions' => null === $productId ? [] : self::variantOptions( (int) $productId ),
            'mediaName'      => null === $mediaId ? null : ( DigitalFilesTable::mediaNames( [ $mediaId ] )[ $mediaId ] ?? null ),
            'url'            => AdminRoutes::url( 'digital-files.update', [ 'file' => $model->id ] ),
        ] );
    }

    /**
     * Saves a file. A changed version tells its buyers.
     *
     * @since 1.0.0
     *
     * @param  SaveDigitalFileRequest  $request  The request.
     *
     * @return RedirectResponse
     */
    public function update( SaveDigitalFileRequest $request ): RedirectResponse
    {
        $file = $request->digitalFile();

        abort_if( null === $file, 404 );

        $attributes = $this->attributes( $request );
        $notified   = null !== $file->version && null !== $attributes['version'] && $file->version !== $attributes['version'];
        $file       = app( DigitalFileService::class )->update( $file, $attributes );

        Toasts::success(
            __( 'File ":label" saved.', [ 'label' => $file->label ] ),
            $notified ? __( 'Customers who bought it are being told about version :version.', [ 'version' => (string) $file->version ] ) : null,
        );

        return back( 303 );
    }

    /**
     * A product's variants, for the drawer's variant choice (JSON).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request, with `product`.
     *
     * @return JsonResponse
     */
    public function variants( Request $request ): JsonResponse
    {
        $this->authorizeEcommerce( 'viewAny', DigitalFile::class );

        $product = $request->input( 'product' );

        return new JsonResponse( [
            'options' => is_numeric( $product ) ? self::variantOptions( (int) $product ) : [],
        ] );
    }

    /**
     * The digital files table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        return new DigitalFilesTable();
    }

    /**
     * The attributes a save writes: on a variant the product is left empty;
     * from the media library the disk and path are.
     *
     * @since 1.0.0
     *
     * @param  SaveDigitalFileRequest  $request  The request.
     *
     * @return array<string, mixed>
     */
    private function attributes( SaveDigitalFileRequest $request ): array
    {
        $variantId = $request->validated( 'product_variant_id' );
        $variantId = is_numeric( $variantId ) ? (int) $variantId : null;
        $media     = 'media' === $request->validated( 'source' );
        $version   = trim( sanitizeText( (string) $request->validated( 'version' ) ) );

        return [
            'product_id'         => null === $variantId ? (int) $request->validated( 'product_id' ) : null,
            'product_variant_id' => $variantId,
            'label'              => trim( sanitizeText( (string) $request->validated( 'label' ) ) ),
            'version'            => '' === $version ? null : $version,
            'is_streaming_only'  => $request->boolean( 'is_streaming_only' ),
            'is_archived'        => $request->boolean( 'is_archived' ),
            'media_id'           => $media ? (int) $request->validated( 'media_id' ) : null,
            'disk'               => $media ? null : (string) $request->validated( 'disk' ),
            'path'               => $media ? null : ltrim( (string) $request->validated( 'path' ), '/' ),
        ];
    }

    /**
     * A new file's form values.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    private static function blankForm(): array
    {
        return [
            'product_id'         => null,
            'product_variant_id' => null,
            'label'              => '',
            'version'            => '',
            'is_streaming_only'  => false,
            'source'             => 'path',
            'disk'               => DigitalDisks::default(),
            'path'               => '',
            'media_id'           => null,
            'is_archived'        => false,
        ];
    }

    /**
     * A product's variants as options: name and SKU.
     *
     * @since 1.0.0
     *
     * @param  int  $productId  The product id.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function variantOptions( int $productId ): array
    {
        return ControlOptions::from( ProductVariant::query()
            ->where( 'product_id', $productId )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get( [ 'id', 'name', 'sku' ] )
            ->map( static fn ( ProductVariant $variant ): array => [
                'id'   => (string) $variant->id,
                'name' => trim( (string) ( $variant->name ?? '' ) . ( filled( $variant->sku ) ? ' (' . $variant->sku . ')' : '' ) ) ?: __( 'Variant #:id', [ 'id' => $variant->id ] ),
            ] )
            ->all() );
    }
}
