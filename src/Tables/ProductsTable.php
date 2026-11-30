<?php

/**
 * Products table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Products\ProductForm;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ProductsQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\MinorUnits;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductCsv;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * The products list (spec §6.2), ported from ecommerce-admin-livewire's
 * `Products\Index`.
 *
 * Columns, filters, sorting and bulk actions match the Livewire table. The
 * image, name, type, status, price, stock and featured cells send what each
 * Livewire cell drew (see the `-core` `ProductsTableCells` type). The
 * add/remove category and tag bulk actions take `category_id` or `tag_id`
 * with the bulk request; their choices are in the page's `bulkOptions`.
 * Writes skip products whose type is not installed (read-only) and products
 * the user may not change, and say so in the toast.
 *
 * "Export catalog CSV" downloads ProductCsv's re-importable catalog, one row
 * per product or variant. Like the table export, a cut-short download
 * carries {@see ResourceTable::TRUNCATED_HEADER}.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ProductsTable extends ResourceTable
{
    /**
     * The bulk actions drawn beside the category and tag selects.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const INLINE_BULK_ACTIONS = [ 'add-category', 'remove-category', 'add-tag', 'remove-tag' ];

    /**
     * The catalog export bulk action.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const EXPORT_CATALOG = 'export-catalog';

    /**
     * The page's thumbnails, keyed by product id.
     *
     * @since 1.0.0
     *
     * @var array<int, array{url: string, alt: string}|null>
     */
    private array $thumbnails = [];

    /**
     * The table's screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'products';
    }

    /**
     * The category and tag choices for the inline bulk actions.
     *
     * @since 1.0.0
     *
     * @return array{categories: array<int, array{value: string, label: string}>, tags: array<int, array{value: string, label: string}>, inlineActions: array<int, string>}
     */
    public function bulkOptionsProps(): array
    {
        $options = static fn ( array $pairs ): array => array_map(
            static fn ( array $option ): array => [ 'value' => $option['id'], 'label' => $option['name'] ],
            $pairs,
        );

        return [
            'categories'    => $options( self::categoryOptions() ),
            'tags'          => $options( self::tagOptions() ),
            'inlineActions' => self::INLINE_BULK_ACTIONS,
        ];
    }

    /**
     * Downloads the catalog CSV for some products.
     *
     * @since 1.0.0
     *
     * @param  Builder  $products  The products.
     *
     * @return Response
     */
    public function catalogDownload( Builder $products ): Response
    {
        $limit = max( 1, (int) config( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 10_000 ) );
        $rows  = [];
        $cut   = false;

        foreach ( ProductCsv::exportRows( $products ) as $row ) {
            if ( count( $rows ) > $limit ) {
                $cut = true;

                break;
            }

            $rows[] = $row;
        }

        $headers = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="products-catalog-' . Carbon::now()->format( 'Y-m-d-His' ) . '.csv"',
        ];

        if ( $cut ) {
            $headers[ self::TRUNCATED_HEADER ] = (string) $limit;
        }

        return response( Csv::build( (array) array_shift( $rows ), $rows ), 200, $headers );
    }

    /**
     * Publishes or archives the selection.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected products.
     * @param  string   $status     `active` or `archived`.
     *
     * @return string
     */
    public function setStatus( Builder $selection, string $status ): string
    {
        $service = app( ProductService::class );

        [ $changed, $skipped, $failed, $denied ] = $this->eachEditable( $selection, static function ( Product $product ) use ( $service, $status ): void {
            if ( $status !== $product->status ) {
                $service->update( $product, [ 'status' => $status ] );
            }
        } );

        return self::summary(
            'active' === $status
                ? trans_choice( ':count product published.|:count products published.', $changed, [ 'count' => $changed ] )
                : trans_choice( ':count product archived.|:count products archived.', $changed, [ 'count' => $changed ] ),
            $skipped,
            $failed,
            $denied,
        );
    }

    /**
     * Marks the selection featured or not.
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected products.
     * @param  bool     $featured   Whether to feature them.
     *
     * @return string
     */
    public function setFeatured( Builder $selection, bool $featured ): string
    {
        $service = app( ProductService::class );

        [ $changed, $skipped, $failed, $denied ] = $this->eachEditable( $selection, static function ( Product $product ) use ( $service, $featured ): void {
            if ( $featured !== (bool) $product->is_featured ) {
                $service->update( $product, [ 'is_featured' => $featured ] );
            }
        } );

        return self::summary(
            $featured
                ? trans_choice( ':count product marked featured.|:count products marked featured.', $changed, [ 'count' => $changed ] )
                : trans_choice( ':count product removed from featured.|:count products removed from featured.', $changed, [ 'count' => $changed ] ),
            $skipped,
            $failed,
            $denied,
        );
    }

    /**
     * Deletes the selection (needs the confirmation token).
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected products.
     *
     * @return string
     */
    public function deleteSelection( Builder $selection ): string
    {
        $service = app( ProductService::class );
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $gate    = Gate::forUser( $this->user() );
        $deleted = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $ids, $service, $gate, &$deleted, &$denied ): void {
            foreach ( array_chunk( $ids, 200 ) as $chunk ) {
                foreach ( Product::query()->whereKey( $chunk )->get() as $product ) {
                    if ( ! $gate->allows( 'delete', $product ) ) {
                        ++$denied;

                        continue;
                    }

                    $service->delete( $product );
                    ++$deleted;
                }
            }
        } );

        return self::summary( trans_choice( ':count product deleted.|:count products deleted.', $deleted, [ 'count' => $deleted ] ), 0, 0, $denied );
    }

    /**
     * Adds a category to the selection or removes it (`category_id`).
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected products.
     * @param  string   $mode       `attach` or `detach`.
     *
     * @return string
     */
    public function changeCategory( Builder $selection, string $mode ): string
    {
        $data = Validator::make(
            [ 'category_id' => request()->input( 'category_id' ) ],
            [ 'category_id' => [ 'required', 'integer', Rule::exists( ProductCategory::class, 'id' ) ] ],
            [],
            [ 'category_id' => __( 'category' ) ],
        )->validate();

        $category = ProductCategory::query()->findOrFail( (int) $data['category_id'] );
        $service  = app( ProductService::class );

        [ $changed, $skipped, $failed, $denied ] = $this->eachEditable( $selection, static fn ( Product $product ) => $service->setCategories( $product, [ $category->id ], $mode ) );

        return self::summary(
            'attach' === $mode
                ? trans_choice( 'Added ":category" to :count product.|Added ":category" to :count products.', $changed, [ 'count' => $changed, 'category' => $category->name ] )
                : trans_choice( 'Removed ":category" from :count product.|Removed ":category" from :count products.', $changed, [ 'count' => $changed, 'category' => $category->name ] ),
            $skipped,
            $failed,
            $denied,
        );
    }

    /**
     * Adds a tag to the selection or removes it (`tag_id`).
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected products.
     * @param  string   $mode       `attach` or `detach`.
     *
     * @return string
     */
    public function changeTag( Builder $selection, string $mode ): string
    {
        $data = Validator::make(
            [ 'tag_id' => request()->input( 'tag_id' ) ],
            [ 'tag_id' => [ 'required', 'integer', Rule::exists( ProductTag::class, 'id' ) ] ],
            [],
            [ 'tag_id' => __( 'tag' ) ],
        )->validate();

        $tag     = ProductTag::query()->findOrFail( (int) $data['tag_id'] );
        $service = app( ProductService::class );

        [ $changed, $skipped, $failed, $denied ] = $this->eachEditable( $selection, static fn ( Product $product ) => $service->setTags( $product, [ $tag->id ], $mode ) );

        return self::summary(
            'attach' === $mode
                ? trans_choice( 'Tagged :count product ":tag".|Tagged :count products ":tag".', $changed, [ 'count' => $changed, 'tag' => $tag->name ] )
                : trans_choice( 'Removed ":tag" from :count product.|Removed ":tag" from :count products.', $changed, [ 'count' => $changed, 'tag' => $tag->name ] ),
            $skipped,
            $failed,
            $denied,
        );
    }

    /**
     * The products query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new ProductsQuery();
    }

    /**
     * The ability the table needs.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'product.viewAny';
    }

    /**
     * The table caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Products' );
    }

    /**
     * Where the bulk and export routes live.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'products';
    }

    /**
     * A row's accessible name: the product name.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The product.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getAttribute( 'name' );
    }

    /**
     * Extra row data: the edit URL.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The product.
     *
     * @return array{url: string|null}
     */
    protected function rowData( Model $row ): array
    {
        return [ 'url' => self::editUrl( $row ) ];
    }

    /**
     * The page of products, with their thumbnails resolved at once.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The table state.
     *
     * @return LengthAwarePaginator
     */
    protected function paginate( TableState $state ): LengthAwarePaginator
    {
        $rows             = parent::paginate( $state );
        $this->thumbnails = ProductMedia::featuredMany( $rows->items() );

        return $rows;
    }

    /**
     * The columns, as in the Livewire products table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        $currency = ProductsQuery::baseCurrency();

        return [
            [
                'key'         => 'image',
                'label'       => __( 'Image' ),
                'labelHidden' => true,
                'component'   => 'productThumb',
                'exportable'  => false,
                'value'       => function ( Product $product ): array {
                    $image = array_key_exists( (int) $product->id, $this->thumbnails ) ? $this->thumbnails[ (int) $product->id ] : ProductMedia::featured( $product );

                    return [
                        'url'   => $image['url'] ?? null,
                        'alt'   => (string) $product->name,
                        'label' => __( ':product: no image', [ 'product' => $product->name ] ),
                    ];
                },
            ],
            [
                'key'       => 'name',
                'label'     => __( 'Product' ),
                'sortable'  => true,
                'component' => 'productName',
                'value'     => static fn ( Product $product ): array => [
                    'name'     => (string) $product->name,
                    'url'      => self::editUrl( $product ),
                    'variants' => (int) $product->variants_count > 0
                        ? trans_choice( ':count variant|:count variants', (int) $product->variants_count, [ 'count' => (int) $product->variants_count ] )
                        : null,
                    'sku'      => (int) $product->variants_count > 0 || null === $product->sku || '' === (string) $product->sku ? null : (string) $product->sku,
                ],
                'export'    => static fn ( Product $product ): string => (string) $product->name,
            ],
            [
                'key'    => 'sku',
                'label'  => __( 'SKU' ),
                'listed' => false,
                'value'  => static fn ( Product $product ): string => (string) ( $product->sku ?? '' ),
            ],
            [
                'key'       => 'type',
                'label'     => __( 'Type' ),
                'sortable'  => true,
                'component' => 'productType',
                'value'     => static function ( Product $product ): array {
                    $label = ProductForm::typeLabel( (string) $product->type );

                    return [
                        'type'    => (string) $product->type,
                        'label'   => $label ?? __( 'Missing type' ),
                        'missing' => null === $label,
                        'warning' => null === $label ? $product->typeWarning() : null,
                    ];
                },
                'export'    => static fn ( Product $product ): string => ProductForm::typeLabel( (string) $product->type ) ?? (string) $product->type,
            ],
            [
                'key'       => 'status',
                'label'     => __( 'Status' ),
                'sortable'  => true,
                'component' => 'productStatus',
                'value'     => static fn ( Product $product ): array => [
                    'value' => (string) $product->status,
                    'label' => ProductForm::statusLabel( (string) $product->status ),
                    'color' => match ( (string) $product->status ) {
                        'active'   => 'success',
                        'archived' => 'warning',
                        default    => 'neutral',
                    },
                ],
                'export'    => static fn ( Product $product ): string => ProductForm::statusLabel( (string) $product->status ),
            ],
            [
                'key'       => 'price',
                'label'     => __( 'Price (:currency)', [ 'currency' => $currency ] ),
                'numeric'   => true,
                'component' => 'productPrice',
                'value'     => static function ( Product $product ) use ( $currency ): array {
                    $range = ProductsQuery::priceRange( $product );

                    return [
                        'min'   => null === $range['min'] ? null : MoneyPresenter::present( (int) $range['min'], $currency ),
                        'max'   => null === $range['max'] ? null : MoneyPresenter::present( (int) $range['max'], $currency ),
                        'range' => null !== $range['min'] && $range['min'] !== $range['max'],
                        'empty' => null === $range['min'] ? __( 'No price' ) : null,
                    ];
                },
                'export'    => static function ( Product $product ) use ( $currency ): string {
                    $range = ProductsQuery::priceRange( $product );

                    if ( null === $range['min'] ) {
                        return '';
                    }

                    $min = MinorUnits::toMajor( $range['min'], $currency );

                    return $range['min'] === $range['max'] ? $min : $min . ' - ' . MinorUnits::toMajor( (int) $range['max'], $currency );
                },
            ],
            [
                'key'       => 'stock',
                'label'     => __( 'Stock' ),
                'sortable'  => true,
                'numeric'   => true,
                'component' => 'productStock',
                'value'     => static fn ( Product $product ): array => [
                    'tracked'    => (int) $product->stock_tracked > 0,
                    'available'  => (int) $product->stock_available,
                    'outOfStock' => (int) $product->stock_tracked > 0 && (int) $product->stock_available <= 0,
                    'label'      => (int) $product->stock_tracked > 0 ? ( (int) $product->stock_available > 0 ? (string) (int) $product->stock_available : __( 'Out of stock' ) ) : __( 'Not tracked' ),
                ],
                'export'    => static fn ( Product $product ): string => (int) $product->stock_tracked > 0 ? (string) (int) $product->stock_available : '',
            ],
            [
                'key'         => 'featured',
                'label'       => __( 'Featured' ),
                'labelHidden' => true,
                'component'   => 'productFeatured',
                'value'       => static fn ( Product $product ): array => [
                    'featured' => (bool) $product->is_featured,
                    'label'    => $product->is_featured ? __( 'Featured' ) : __( 'Not featured' ),
                ],
                'export'      => static fn ( Product $product ): int => $product->is_featured ? 1 : 0,
            ],
            [
                'key'    => 'position',
                'label'  => __( 'Position' ),
                'listed' => false,
                'value'  => static fn ( Product $product ): string => (string) (int) $product->position,
            ],
            [
                'key'    => 'categories',
                'label'  => __( 'Categories' ),
                'listed' => false,
                'value'  => static fn ( Product $product ): string => $product->categories->pluck( 'name' )->implode( ', ' ),
            ],
            [
                'key'    => 'updated',
                'label'  => __( 'Updated' ),
                'listed' => false,
                'value'  => static fn ( Product $product ): string => null === $product->updated_at ? '' : LocalizedDate::format( $product->updated_at ),
                'export' => static fn ( Product $product ): string => $product->updated_at?->format( DATE_ATOM ) ?? '',
            ],
        ];
    }

    /**
     * The filters, as in the Livewire products table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [ 'key' => 'type', 'label' => __( 'Type' ), 'type' => 'select', 'options' => self::typeOptions() ],
            [ 'key' => 'status', 'label' => __( 'Status' ), 'type' => 'select', 'options' => self::options( ProductForm::statuses() ) ],
            [ 'key' => 'category', 'label' => __( 'Category' ), 'type' => 'select', 'options' => self::categoryOptions() ],
            [
                'key'     => 'stock',
                'label'   => __( 'Stock' ),
                'type'    => 'select',
                'options' => self::options( [
                    'in'        => __( 'In stock' ),
                    'low'       => __( 'Low stock' ),
                    'out'       => __( 'Out of stock' ),
                    'untracked' => __( 'Not tracked' ),
                ] ),
            ],
            [ 'key' => 'tag', 'label' => __( 'Tag' ), 'type' => 'select', 'options' => self::tagOptions() ],
            [ 'key' => 'featured', 'label' => __( 'Featured' ), 'type' => 'boolean' ],
        ];
    }

    /**
     * The bulk actions, as in the Livewire products table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => 'publish',
                'label'   => __( 'Publish' ),
                'icon'    => 'check',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->setStatus( $selection, 'active' ),
            ],
            [
                'key'     => 'archive',
                'label'   => __( 'Archive' ),
                'icon'    => 'archive',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->setStatus( $selection, 'archived' ),
            ],
            [
                'key'     => 'feature',
                'label'   => __( 'Mark featured' ),
                'icon'    => 'star',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->setFeatured( $selection, true ),
            ],
            [
                'key'     => 'unfeature',
                'label'   => __( 'Remove from featured' ),
                'icon'    => 'circle-minus',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->setFeatured( $selection, false ),
            ],
            [
                'key'     => 'add-category',
                'label'   => __( 'Add category' ),
                'icon'    => 'folder-plus',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->changeCategory( $selection, 'attach' ),
            ],
            [
                'key'     => 'remove-category',
                'label'   => __( 'Remove category' ),
                'icon'    => 'folder-minus',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->changeCategory( $selection, 'detach' ),
            ],
            [
                'key'     => 'add-tag',
                'label'   => __( 'Add tag' ),
                'icon'    => 'tag',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->changeTag( $selection, 'attach' ),
            ],
            [
                'key'     => 'remove-tag',
                'label'   => __( 'Remove tag' ),
                'icon'    => 'circle-x',
                'ability' => 'product.update',
                'handler' => fn ( Builder $selection ): string => $this->changeTag( $selection, 'detach' ),
            ],
            [
                'key'     => 'delete',
                'label'   => __( 'Delete' ),
                'icon'    => 'trash',
                'ability' => 'product.delete',
                'confirm' => __( 'Delete the selected products? Their variants, prices, and stock go with them. Past orders keep their copy of each product.' ),
                'handler' => fn ( Builder $selection ): string => $this->deleteSelection( $selection ),
            ],
            [
                'key'      => self::EXPORT_CATALOG,
                'label'    => __( 'Export catalog CSV' ),
                'icon'     => 'download',
                'download' => true,
                'handler'  => fn ( Builder $selection ): Response => $this->catalogDownload( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * Runs a write on each product the user may change, skipping read-only
     * ones and counting refusals.
     *
     * @since 1.0.0
     *
     * @param  Builder   $selection  The selected products.
     * @param  callable  $write      Takes a product.
     *
     * @return array{0: int, 1: int, 2: int, 3: int} Changed, skipped (read-only), failed, and denied.
     */
    protected function eachEditable( Builder $selection, callable $write ): array
    {
        // Collect ids first: the write can take rows out of the filter.
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $gate    = Gate::forUser( $this->user() );
        $changed = 0;
        $skipped = 0;
        $failed  = 0;
        $denied  = 0;

        DB::transaction( static function () use ( $ids, $gate, $write, &$changed, &$skipped, &$failed, &$denied ): void {
            foreach ( array_chunk( $ids, 200 ) as $chunk ) {
                foreach ( Product::query()->whereKey( $chunk )->get() as $product ) {
                    if ( $product->typeIsMissing() ) {
                        ++$skipped;

                        continue;
                    }

                    if ( ! $gate->allows( 'update', $product ) ) {
                        ++$denied;

                        continue;
                    }

                    try {
                        $write( $product );
                        ++$changed;
                    } catch ( ProductWriteException ) {
                        ++$failed;
                    }
                }
            }
        } );

        return [ $changed, $skipped, $failed, $denied ];
    }

    /**
     * A write's toast: the result plus what was skipped, refused or failed.
     *
     * @since 1.0.0
     *
     * @param  string  $message  The result.
     * @param  int     $skipped  Read-only products skipped.
     * @param  int     $failed   Products the engine refused.
     * @param  int     $denied   Products the user may not change.
     *
     * @return string
     */
    protected static function summary( string $message, int $skipped, int $failed = 0, int $denied = 0 ): string
    {
        if ( $denied > 0 ) {
            $message .= ' ' . trans_choice( ':count product skipped: you may not change it.|:count products skipped: you may not change them.', $denied, [ 'count' => $denied ] );
        }

        if ( $skipped > 0 ) {
            $message .= ' ' . trans_choice( ':count read-only product was skipped.|:count read-only products were skipped.', $skipped, [ 'count' => $skipped ] );
        }

        if ( $failed > 0 ) {
            $message .= ' ' . trans_choice( ':count product could not be changed.|:count products could not be changed.', $failed, [ 'count' => $failed ] );
        }

        return $message;
    }

    /**
     * A product's edit URL, or null without the route.
     *
     * @since 1.0.0
     *
     * @param  Model  $product  The product.
     *
     * @return string|null
     */
    private static function editUrl( Model $product ): ?string
    {
        return AdminRoutes::has( 'products.edit' ) ? AdminRoutes::url( 'products.edit', [ 'product' => $product->getKey() ] ) : null;
    }

    /**
     * Pairs as `{ id, name }` options.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $pairs  Value => label.
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function options( array $pairs ): array
    {
        return array_values( array_map(
            static fn ( string $id, string $name ): array => [ 'id' => $id, 'name' => $name ],
            array_map( 'strval', array_keys( $pairs ) ),
            $pairs,
        ) );
    }

    /**
     * The installed types, plus any type a product still has.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function typeOptions(): array
    {
        $options = [];

        foreach ( app( ProductTypeRegistry::class )->all() as $key => $type ) {
            $options[ (string) $key ] = $type->label();
        }

        foreach ( Product::query()->distinct()->pluck( 'type' ) as $key ) {
            $options[ (string) $key ] ??= __( ':type (missing)', [ 'type' => $key ] );
        }

        return self::options( $options );
    }

    /**
     * The categories.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function categoryOptions(): array
    {
        return ProductCategory::query()
            ->orderBy( 'name' )
            ->get( [ 'id', 'name' ] )
            ->map( static fn ( ProductCategory $category ): array => [ 'id' => (string) $category->id, 'name' => (string) $category->name ] )
            ->all();
    }

    /**
     * The tags.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function tagOptions(): array
    {
        return ProductTag::query()
            ->orderBy( 'name' )
            ->get( [ 'id', 'name' ] )
            ->map( static fn ( ProductTag $tag): array => [ 'id' => (string) $tag->id, 'name' => (string) $tag->name ] )
            ->all();
    }
}
