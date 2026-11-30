<?php

/**
 * Product form presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Products;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\ProductTypeWarningPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Products\ProductForm;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * The product form's props (`EcommerceAdmin/Products/Form`).
 *
 * `form` holds the starting values under the fields' names, which the
 * client posts back whole to `urls.save` (POST for a new product, PUT for a
 * saved one). The new-product form sends a type panel for every type that
 * has one (`panels`, keyed by type), since the type can still change; a
 * saved product's form sends only its own type's. `panelTypes` lists every
 * registered type: a type outside it shows the "no settings panel" notice.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ProductFormPresenter
{
    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     */
    public function __construct( private readonly ?Product $product, private readonly ?Authenticatable $user )
    {
    }

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $product  = $this->product;
        $gate     = Gate::forUser( $this->user );
        $readOnly = null !== $product && ProductForm::isReadOnly( $product, $this->user );
        $values   = ProductForm::values( $product );
        $type     = (string) $values['type'];
        $panels   = $this->panels();

        return [
            'product'        => null === $product ? null : [
                'id'      => (int) $product->getKey(),
                'name'    => (string) $product->name,
                'type'    => (string) $product->type,
                'title'   => __( 'Edit :name', [ 'name' => $product->name ] ),
                'savedAt' => null === $product->updated_at ? null : __( 'Saved :time', [ 'time' => $product->updated_at->diffForHumans() ] ),
            ],
            'title'          => null === $product ? __( 'New product' ) : __( 'Edit :name', [ 'name' => $product->name ] ),
            'form'           => $values,
            'readOnly'       => $readOnly,
            'canWrite'       => ! $readOnly && ( null === $product ? $gate->allows( 'create', Product::class ) : $gate->allows( 'update', $product ) ),
            'typeWarning'    => null === $product ? null : ProductTypeWarningPresenter::present( $product ),
            'tabs'           => ProductForm::TABS,
            'tabLabels'      => ProductForm::tabLabels( $panels[ $type ]['label'] ?? null ),
            'panels'         => (object) $panels,
            'panelTypes'     => array_keys( app( ProductTypePanelRegistry::class )->all() ),
            'options'        => [
                'types'       => self::typeOptions(),
                'statuses'    => self::options( ProductForm::statuses() ),
                'taxClasses'  => TaxClass::query()->orderBy( 'label' )->get( [ 'key', 'label' ] )->map( static fn ( TaxClass $class ): array => [ 'value' => (string) $class->key, 'label' => (string) $class->label ] )->all(),
                'weightUnits' => self::options( array_combine( ProductForm::WEIGHT_UNITS, ProductForm::WEIGHT_UNITS ) ),
                'dimUnits'    => self::options( array_combine( ProductForm::DIM_UNITS, ProductForm::DIM_UNITS ) ),
                'currencies'  => StoreCurrencies::enabled( $product ),
            ],
            'baseCurrency'   => StoreCurrencies::base(),
            'stockTypes'     => self::stockTypes(),
            'canAdjustStock' => StockLevels::canAdjust( $this->user, $product ),
            'mediaLibrary'   => ProductMedia::libraryInstalled(),
            'previews'       => $this->previews( $values ),
            'categoryPicker' => Pickers::field( 'category', $values['categoryIds'] ),
            'productPicker'  => Pickers::field( 'product', [], null === $product ? [] : [ (int) $product->getKey() ] ),
            'relationLists'  => self::relationLists( $values['relations'] ),
            'maxRelations'   => ProductForm::MAX_RELATIONS,
            'timeline'       => null === $product ? null : fn (): array => self::timeline( $product ),
            'urls'           => [
                'index'    => AdminRoutes::has( 'products.index' ) ? AdminRoutes::url( 'products.index' ) : null,
                'save'     => null === $product
                    ? AdminRoutes::url( 'products.store' )
                    : AdminRoutes::url( 'products.update', [ 'product' => $product->getKey() ] ),
                'timeline' => null !== $product && AdminRoutes::has( 'timeline.index' )
                    ? AdminRoutes::url( 'timeline.index', [ 'subjectType' => 'product', 'subject' => $product->getKey() ] )
                    : null,
            ],
        ];
    }

    /**
     * The product's timeline, with the filter and length from the query
     * string (`timeline_filter`, `timeline_limit`).
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array<string, mixed>
     */
    public static function timeline( Product $product ): array
    {
        $filter = request()->query( 'timeline_filter' );
        $limit  = request()->query( 'timeline_limit' );

        return ( new TimelinePresenter() )->present(
            $product,
            is_string( $filter ) ? $filter : 'all',
            is_numeric( $limit ) ? (int) $limit : TimelinePresenter::PAGE_SIZE,
        );
    }

    /**
     * Each linked-products list with its label, hint and products.
     *
     * @since 1.0.0
     *
     * @param  array<string, array<int, int>>  $relations  The product ids by relation type.
     *
     * @return array<int, array{type: string, label: string, hint: string, products: array<int, array{id: int, name: string, sku: string|null}>}>
     */
    public static function relationLists( array $relations ): array
    {
        $ids      = array_merge( ...array_values( array_map( static fn ( string $type ): array => array_map( 'intval', (array) ( $relations[ $type ] ?? [] ) ), ProductRelation::TYPES ) ) );
        $products = [] === $ids ? collect() : Product::query()->whereKey( array_unique( $ids ) )->get( [ 'id', 'name', 'sku' ] )->keyBy( 'id' );
        $labels   = [
            ProductRelation::UPSELL     => [ __( 'Upsells' ), __( 'Pricier or better alternatives, offered on this product\'s page.' ) ],
            ProductRelation::CROSS_SELL => [ __( 'Cross-sells' ), __( 'Products that go with this one, offered in the cart.' ) ],
            ProductRelation::RELATED    => [ __( 'Related products' ), __( 'Similar products shown alongside this one.' ) ],
        ];
        $lists    = [];

        foreach ( ProductRelation::TYPES as $type ) {
            $lists[] = [
                'type'     => $type,
                'label'    => $labels[ $type ][0] ?? $type,
                'hint'     => $labels[ $type ][1] ?? '',
                'products' => array_map( static fn ( int $id ): array => [
                    'id'   => $id,
                    'name' => (string) ( $products->get( $id )?->name ?? __( 'Product #:id', [ 'id' => $id ] ) ),
                    'sku'  => $products->get( $id )?->sku,
                ], array_map( 'intval', (array) ( $relations[ $type ] ?? [] ) ) ),
            ];
        }

        return $lists;
    }

    /**
     * The type panels the form may show, keyed by type.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    private function panels(): array
    {
        $registry = app( ProductTypePanelRegistry::class );
        $types    = null === $this->product ? array_keys( $registry->all() ) : [ (string) $this->product->type ];
        $panels   = [];

        foreach ( $types as $type ) {
            $panel = $registry->present( (string) $type, $this->product, $this->user );

            if ( null !== $panel ) {
                $panels[ (string) $type ] = $panel;
            }
        }

        return $panels;
    }

    /**
     * Image previews for the saved featured image and gallery rows (keyed by
     * row uid). Media the user may no longer view is left out.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $values  The form values.
     *
     * @return array{featured: string|null, gallery: object}
     */
    private function previews( array $values ): array
    {
        $mediaIds = [];

        foreach ( (array) $values['gallery'] as $row ) {
            if ( is_numeric( $row['media_id'] ?? null ) ) {
                $mediaIds[] = (int) $row['media_id'];
            }
        }

        if ( is_numeric( $values['featuredMediaId'] ?? null ) ) {
            $mediaIds[] = (int) $values['featuredMediaId'];
        }

        $urls    = $this->mediaPreviews( $mediaIds );
        $gallery = [];

        foreach ( (array) $values['gallery'] as $row ) {
            $url = is_numeric( $row['media_id'] ?? null ) ? ( $urls[ (int) $row['media_id'] ] ?? null ) : ProductMedia::safeUrl( $row['image_url'] ?? null );

            if ( null !== $url ) {
                $gallery[ (string) $row['uid'] ] = $url;
            }
        }

        return [
            'featured' => is_numeric( $values['featuredMediaId'] ?? null )
                ? ( $urls[ (int) $values['featuredMediaId'] ] ?? null )
                : ProductMedia::safeUrl( $values['featuredImageUrl'] ?? null ),
            'gallery'  => (object) $gallery,
        ];
    }

    /**
     * Thumbnail URLs of saved media items, by id, looked up in one batch.
     * Media the product doesn't already use is left out unless the user may
     * view it.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $mediaIds  The media ids.
     *
     * @return array<int, string>
     */
    private function mediaPreviews( array $mediaIds ): array
    {
        $mediaIds = array_values( array_unique( $mediaIds ) );

        if ( null === $this->product || [] === $mediaIds || ! function_exists( 'apGetMediaUrl' ) ) {
            return [];
        }

        $saved = $this->product->images()->whereNotNull( 'media_id' )->pluck( 'media_id' )->map( static fn ( mixed $id ): int => (int) $id )->all();

        if ( null !== $this->product->featured_image_media_id ) {
            $saved[] = (int) $this->product->featured_image_media_id;
        }

        $allowed = array_values( array_filter(
            $mediaIds,
            static fn ( int $id ): bool => in_array( $id, $saved, true ) || DigitalDisks::canViewMedia( $id ),
        ) );

        return ProductMedia::mediaUrls( $allowed );
    }

    /**
     * The installed product types.
     *
     * @since 1.0.0
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function typeOptions(): array
    {
        $options = [];

        foreach ( app( ProductTypeRegistry::class )->all() as $key => $type ) {
            $options[ (string) $key ] = $type->label();
        }

        return self::options( $options );
    }

    /**
     * The installed types that keep stock of their own.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function stockTypes(): array
    {
        $types = [];

        foreach ( app( ProductTypeRegistry::class )->all() as $key => $type ) {
            if ( $type->isInventoryTracked() ) {
                $types[] = (string) $key;
            }
        }

        return $types;
    }

    /**
     * Pairs as `{ value, label }` options.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $pairs  Value => label.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function options( array $pairs ): array
    {
        return array_values( array_map(
            static fn ( string $value, string $label ): array => [ 'value' => $value, 'label' => $label ],
            array_map( 'strval', array_keys( $pairs ) ),
            $pairs,
        ) );
    }
}
