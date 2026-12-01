<?php

/**
 * Digital files table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables\Catalog;

use ArtisanPackUI\Ecommerce\Exceptions\DigitalFileInUseException;
use ArtisanPackUI\Ecommerce\Models\DigitalFile;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\DigitalFileService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Queries\DigitalFilesQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * The digital files list (spec §7.5): the product (or variant) each file
 * belongs to, its label, version, location and status, with Delete,
 * Archive and Export as bulk actions.
 *
 * Deleting never removes a file customers bought: those are kept, their
 * ids flashed under {@see self::KEPT_SESSION_KEY} so the page can offer to
 * archive them instead.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DigitalFilesTable extends ResourceTable
{
    /**
     * The session key the kept files' ids are flashed under.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEPT_SESSION_KEY = 'ecommerce-admin-inertia.digital-files.kept';

    /**
     * The media library's file names, by media id, for the listed rows.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $mediaNames = [];

    /**
     * The screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'digital-files';
    }

    /**
     * The media library file names the user may see, by media id.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $ids  Media ids.
     *
     * @return array<int, string>
     */
    public static function mediaNames( array $ids ): array
    {
        $model = DigitalFile::MEDIA_MODEL;
        $ids   = array_values( array_unique( $ids ) );

        if ( [] === $ids || ! class_exists( $model ) ) {
            return [];
        }

        $names = [];

        foreach ( $model::query()->whereKey( $ids )->get() as $media ) {
            $name = (string) ( $media->getAttribute( 'file_name' ) ?? '' );

            if ( '' !== $name && Gate::allows( 'view', $media ) ) {
                $names[ (int) $media->getKey() ] = $name;
            }
        }

        return $names;
    }

    /**
     * The product a file belongs to, through its variant when it is on one.
     *
     * @since 1.0.0
     *
     * @param  DigitalFile  $file  The file.
     *
     * @return int|null
     */
    public static function ownerProductId( DigitalFile $file ): ?int
    {
        $product = null !== $file->variant ? $file->variant->product : $file->product;

        return null === $product ? null : (int) $product->getKey();
    }

    /**
     * Where a file lives: `disk:path`, or its media library item.
     *
     * @since 1.0.0
     *
     * @param  DigitalFile  $file  The file.
     *
     * @return string
     */
    public static function location( DigitalFile $file ): string
    {
        return null === $file->media_id
            ? (string) ( $file->disk ?? DigitalDisks::default() ) . ':' . (string) $file->path
            : __( 'Media library file #:id', [ 'id' => $file->media_id ] );
    }

    /**
     * What a file belongs to: the product, or "product — variant".
     *
     * @since 1.0.0
     *
     * @param  DigitalFile  $file  The file.
     *
     * @return string
     */
    public static function owner( DigitalFile $file ): string
    {
        if ( null !== $file->variant ) {
            $variant = trim( (string) ( $file->variant->name ?? '' ) );

            return trim( (string) ( $file->variant->product?->name ?? '' ) . ' — ' . ( '' === $variant ? '#' . $file->variant->id : $variant ) );
        }

        return (string) ( $file->product?->name ?? __( 'Deleted product' ) );
    }

    /**
     * Deletes the selected files the user may delete; files customers
     * bought are kept and flashed for the archive offer.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected files.
     *
     * @return string|null
     */
    public function deleteSelection( Builder $selection ): ?string
    {
        $service = app( DigitalFileService::class );
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $gate    = Gate::forUser( $this->user() );
        $deleted = 0;
        $kept    = [];
        $denied  = 0;

        foreach ( DigitalFile::query()->whereKey( $ids )->get() as $file ) {
            if ( ! $gate->allows( 'delete', $file ) ) {
                ++$denied;

                continue;
            }

            try {
                $service->delete( $file );
                ++$deleted;
            } catch ( DigitalFileInUseException ) {
                $kept[] = (int) $file->id;
            }
        }

        if ( [] !== $kept ) {
            session()->flash( self::KEPT_SESSION_KEY, $kept );
        }

        $summary = trans_choice( ':count file deleted.|:count files deleted.', $deleted, [ 'count' => $deleted ] );

        if ( [] !== $kept ) {
            $summary .= ' ' . trans_choice( ':count file has buyers and was kept. Archive it instead.|:count files have buyers and were kept. Archive them instead.', count( $kept ), [ 'count' => count( $kept ) ] );
        }

        return self::withDeniedNote( $summary, $denied );
    }

    /**
     * Archives the selected files the user may change.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected files.
     *
     * @return string|null
     */
    public function archiveSelection( Builder $selection ): ?string
    {
        $service  = app( DigitalFileService::class );
        $gate     = Gate::forUser( $this->user() );
        $archived = 0;
        $skipped  = 0;

        foreach ( DigitalFile::query()->whereKey( ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all() )->get() as $file ) {
            if ( ! $gate->allows( 'update', $file ) ) {
                ++$skipped;

                continue;
            }

            $service->update( $file, [ 'is_archived' => true ] );
            ++$archived;
        }

        $summary = trans_choice( ':count file archived.|:count files archived.', $archived, [ 'count' => $archived ] );

        if ( $skipped > 0 ) {
            $summary .= ' ' . trans_choice( ':count file skipped: you may not change it.|:count files skipped: you may not change them.', $skipped, [ 'count' => $skipped ] );
        }

        return $summary;
    }

    /**
     * The rows on the page, with their media names loaded in one query.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    protected function paginate( TableState $state ): LengthAwarePaginator
    {
        $rows = parent::paginate( $state );

        $this->mediaNames = self::mediaNames( array_values( array_map(
            'intval',
            array_filter( array_map( static fn ( Model $row ): mixed => $row->getAttribute( 'media_id' ), $rows->items() ), 'is_numeric' ),
        ) ) );

        return $rows;
    }

    /**
     * The query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new DigitalFilesQuery();
    }

    /**
     * The ability that opens the table.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'digitalFile.viewAny';
    }

    /**
     * The caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Digital files' );
    }

    /**
     * The route-name base.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'digital-files';
    }

    /**
     * A row's name: its label.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The file.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getAttribute( 'label' );
    }

    /**
     * The columns.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $user         = $this->user();
        $gate         = Gate::forUser( $user );
        $linkProducts = $gate->allows( 'viewAny', Product::class ) && AdminRoutes::has( 'products.edit' );
        $canUpdate    = Authorization::allows( $user, 'digitalFile.update' );
        $canDelete    = Authorization::allows( $user, 'digitalFile.delete' );

        return [
            [
                'key'       => 'product',
                'label'     => __( 'Product' ),
                'component' => 'digitalFileProduct',
                'value'     => static function ( DigitalFile $file ) use ( $linkProducts ): array {
                    $productId = self::ownerProductId( $file );

                    return [
                        'label'   => self::owner( $file ),
                        'url'     => null !== $productId && $linkProducts ? AdminRoutes::url( 'products.edit', [ 'product' => $productId ] ) : null,
                        'deleted' => null === $productId,
                    ];
                },
                'export'    => static fn ( DigitalFile $file ): string => self::owner( $file ),
            ],
            [
                'key'      => 'label',
                'label'    => __( 'Label' ),
                'sortable' => true,
            ],
            [
                'key'      => 'version',
                'label'    => __( 'Version' ),
                'sortable' => true,
                'value'    => static fn ( DigitalFile $file ): string => (string) ( $file->version ?? '' ),
            ],
            [
                'key'    => 'file',
                'label'  => __( 'File' ),
                'value'  => fn ( DigitalFile $file ): string => null === $file->media_id || ! isset( $this->mediaNames[ (int) $file->media_id ] )
                    ? self::location( $file )
                    : __( 'Media library' ) . ' · ' . $this->mediaNames[ (int) $file->media_id ],
                'export' => static fn ( DigitalFile $file ): string => self::location( $file ),
            ],
            [
                'key'        => 'status',
                'label'      => __( 'Status' ),
                'component'  => 'digitalFileStatus',
                'exportable' => false,
                'value'      => static fn ( DigitalFile $file ): array => match ( true ) {
                    null !== $file->archived_at => [ 'status' => 'archived', 'label' => __( 'Archived' ) ],
                    $file->is_streaming_only    => [ 'status' => 'streaming', 'label' => __( 'Streaming only' ) ],
                    default                     => [ 'status' => 'offered', 'label' => __( 'Offered' ) ],
                },
            ],
            [
                'key'    => 'archived',
                'label'  => __( 'Archived' ),
                'listed' => false,
                'value'  => static fn ( DigitalFile $file ): string => null === $file->archived_at ? __( 'No' ) : __( 'Yes' ),
                'export' => static fn ( DigitalFile $file ): int => null === $file->archived_at ? 0 : 1,
            ],
            [
                'key'    => 'streaming',
                'label'  => __( 'Streaming only' ),
                'listed' => false,
                'value'  => static fn ( DigitalFile $file ): string => $file->is_streaming_only ? __( 'Yes' ) : __( 'No' ),
                'export' => static fn ( DigitalFile $file ): int => $file->is_streaming_only ? 1 : 0,
            ],
            [
                'key'      => 'updated',
                'label'    => __( 'Updated' ),
                'sortable' => true,
                'value'    => static fn ( DigitalFile $file ): string => null === $file->updated_at ? '' : LocalizedDate::format( $file->updated_at ),
                'export'   => static fn ( DigitalFile $file ): string => $file->updated_at?->format( DATE_ATOM ) ?? '',
            ],
            [
                'key'         => 'actions',
                'label'       => __( 'Actions' ),
                'labelHidden' => true,
                'component'   => 'digitalFileActions',
                'exportable'  => false,
                'value'       => static fn ( DigitalFile $file ): array => [
                    'editUrl'   => $canUpdate ? AdminRoutes::url( 'digital-files.edit', [ 'file' => $file->getKey() ] ) : null,
                    'deletable' => $canDelete,
                    'labels'    => [
                        'edit'   => __( 'Edit :label', [ 'label' => $file->label ] ),
                        'delete' => __( 'Delete :label', [ 'label' => $file->label ] ),
                    ],
                ],
            ],
        ];
    }

    /**
     * The filters: product and streaming only.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [ 'key' => 'product', 'label' => __( 'Product' ), 'type' => 'select', 'options' => self::productOptions() ],
            [ 'key' => 'streaming', 'label' => __( 'Streaming only' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions: Delete, Archive and Export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => 'delete',
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'digitalFile.delete',
                'confirm' => __( 'Delete the selected files? Files customers already bought are kept, and you can archive them instead.' ),
                'handler' => fn ( Builder $selection ): ?string => $this->deleteSelection( $selection ),
            ],
            [
                'key'     => 'archive',
                'label'   => __( 'Archive' ),
                'icon'    => 'archive',
                'ability' => 'digitalFile.update',
                'handler' => fn ( Builder $selection ): ?string => $this->archiveSelection( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * The products that own a file, for the product filter.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function productOptions(): array
    {
        return Product::query()
            ->where( static function ( Builder $owner ): void {
                $owner->whereIn( 'id', DigitalFile::query()->select( 'product_id' )->whereNotNull( 'product_id' ) )
                    ->orWhereIn( 'id', ProductVariant::query()->select( 'product_id' )->whereIn( 'id', DigitalFile::query()->select( 'product_variant_id' )->whereNotNull( 'product_variant_id' ) ) );
            } )
            ->orderBy( 'name' )
            ->get( [ 'id', 'name' ] )
            ->map( static fn ( Product $product ): array => [ 'id' => (string) $product->id, 'name' => (string) $product->name ] )
            ->all();
    }
}
