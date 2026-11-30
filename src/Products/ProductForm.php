<?php

/**
 * Product form.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Products;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductCategory;
use ArtisanPackUI\Ecommerce\Models\ProductImage;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductRelation;
use ArtisanPackUI\Ecommerce\Models\ProductTag;
use ArtisanPackUI\Ecommerce\Models\TaxClass;
use ArtisanPackUI\Ecommerce\Registries\ProductTypeRegistry;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\Ecommerce\Services\ProductTagService;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\Html;
use ArtisanPackUI\EcommerceAdminInertia\Support\RowKeys;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The product create/edit form (spec §6.2): its fields, rules and save,
 * ported from ecommerce-admin-livewire's `Products\Form`.
 *
 * The form's fields keep the Livewire component's property names (`name`,
 * `shortDescription`, `prices.0.price_amount`, `panelState.variants.0.sku`,
 * …), so validation errors come back under the same keys and
 * {@see self::tabFor()} puts each on its tab. {@see self::values()} gives
 * the client its starting values; the client posts them all back.
 *
 * Stock is a delta: the client sends back `quantityLoaded`, the quantity the
 * page opened with, and the save applies `quantity - quantityLoaded`, so a
 * sale made meanwhile isn't overwritten. Changing a saved product's stock
 * needs a reason and `inventory.adjust`; without that ability the stock
 * fields are ignored. A save that changes stock (the product's or a
 * variant's) also spends the one-time `stockToken` the page was given,
 * which is signed over the quantities the page opened with: a replayed
 * save can't apply the change twice, and a forged `quantityLoaded` or
 * `stock_loaded` can't choose the change. After a save the client takes
 * the fresh values (and token) from the reloaded page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ProductForm
{
    /**
     * The context of the one-time token a stock change spends.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const STOCK_TOKEN_CONTEXT = 'products.form';

    /**
     * The form's tabs, in order.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const TABS = [ 'general', 'pricing', 'inventory', 'shipping', 'tax', 'organization', 'linked', 'media', 'panel', 'activity' ];

    /**
     * Most products in each linked-products list.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_RELATIONS = 50;

    /**
     * The weight units.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const WEIGHT_UNITS = [ 'g', 'kg', 'oz', 'lb' ];

    /**
     * The dimension units.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const DIM_UNITS = [ 'mm', 'cm', 'in' ];

    /**
     * The service's price rows, mapped to the form's row index.
     *
     * @since 1.0.0
     *
     * @var array<int, int>
     */
    private array $priceRowIndex = [];

    /**
     * Creates the form.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  array<string, mixed>  $data     The submitted fields.
     */
    public function __construct( private readonly ?Product $product, private readonly array $data )
    {
    }

    /**
     * The product statuses.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function statuses(): array
    {
        return [
            'draft'    => __( 'Draft' ),
            'active'   => __( 'Active' ),
            'archived' => __( 'Archived' ),
        ];
    }

    /**
     * A status's label.
     *
     * @since 1.0.0
     *
     * @param  string  $status  The status.
     *
     * @return string
     */
    public static function statusLabel( string $status ): string
    {
        return self::statuses()[ $status ] ?? $status;
    }

    /**
     * A product type's label, or null when the type is not installed.
     *
     * @since 1.0.0
     *
     * @param  string  $type  The type key.
     *
     * @return string|null
     */
    public static function typeLabel( string $type ): ?string
    {
        $registry = app( ProductTypeRegistry::class );

        return $registry->has( $type ) ? $registry->get( $type )->label() : null;
    }

    /**
     * The tab labels.
     *
     * @since 1.0.0
     *
     * @param  string|null  $panelLabel  The type panel's label.
     *
     * @return array<string, string>
     */
    public static function tabLabels( ?string $panelLabel = null ): array
    {
        return [
            'general'      => __( 'General' ),
            'pricing'      => __( 'Pricing' ),
            'inventory'    => __( 'Inventory' ),
            'shipping'     => __( 'Shipping' ),
            'tax'          => __( 'Tax' ),
            'organization' => __( 'Organization' ),
            'linked'       => __( 'Linked products' ),
            'media'        => __( 'Media' ),
            'panel'        => $panelLabel ?? __( 'Type settings' ),
            'activity'     => __( 'Activity' ),
        ];
    }

    /**
     * The tab a field is on.
     *
     * @since 1.0.0
     *
     * @param  string  $field  The field, such as `prices.0.price_amount`.
     *
     * @return string
     */
    public static function tabFor( string $field ): string
    {
        $root = Str::before( $field, '.' );

        return match ( $root ) {
            'prices'                                                                                                                             => 'pricing',
            'sku', 'barcode', 'trackInventory', 'quantity', 'quantityLoaded', 'stockReason', 'stockToken', 'allowBackorder', 'lowStockThreshold' => 'inventory',
            'weight', 'weightUnit', 'length', 'width', 'height', 'dimUnit'                                                                       => 'shipping',
            'isTaxable', 'taxClassKey'                                                                                                           => 'tax',
            'categoryIds', 'tagNames', 'isFeatured', 'catalogPosition'                                                                           => 'organization',
            'relations'                                                                                                                          => 'linked',
            'featuredMediaId', 'featuredImageUrl', 'gallery'                                                                                     => 'media',
            'panelState'                                                                                                                         => 'panel',
            default                                                                                                                              => 'general',
        };
    }

    /**
     * The tabs that have errors, in tab order.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $fields  The fields with errors.
     *
     * @return array<int, string>
     */
    public static function errorTabs( array $fields ): array
    {
        $tabs = array_unique( array_map( static fn ( string $field ): string => self::tabFor( $field ), $fields ) );

        return array_values( array_intersect( self::TABS, $tabs ) );
    }

    /**
     * The form field a product service error belongs to.
     *
     * @since 1.0.0
     *
     * @param  string           $field          The service's field, such as `inventory.quantity`.
     * @param  array<int, int>  $priceRowIndex  The service's price rows mapped to the form's.
     *
     * @return string
     */
    public static function formField( string $field, array $priceRowIndex = [] ): string
    {
        // The service numbers only the non-empty price rows it was sent.
        if ( 1 === preg_match( '/^prices\.(\d+)\.(.+)$/', $field, $matches ) ) {
            return 'prices.' . ( $priceRowIndex[ (int) $matches[1] ] ?? (int) $matches[1] ) . '.' . $matches[2];
        }

        if ( str_starts_with( $field, 'panelState.' ) || str_starts_with( $field, 'prices.' ) || str_starts_with( $field, 'relations' ) ) {
            return $field;
        }

        if ( str_starts_with( $field, 'images.' ) ) {
            return 'gallery.' . Str::after( $field, 'images.' );
        }

        return match ( $field ) {
            'name'                          => 'name',
            'slug'                          => 'slug',
            'type'                          => 'type',
            'status'                        => 'status',
            'sku'                           => 'sku',
            'tax_class_key'                 => 'taxClassKey',
            'featured_image_url'            => 'featuredImageUrl',
            'category_ids'                  => 'categoryIds',
            'tag_ids'                       => 'tagNames',
            'is_featured'                   => 'isFeatured',
            'position'                      => 'catalogPosition',
            'short_description'             => 'shortDescription',
            'description'                   => 'description',
            'published_at'                  => 'publishedAt',
            'barcode'                       => 'barcode',
            'weight'                        => 'weight',
            'weight_unit'                   => 'weightUnit',
            'length'                        => 'length',
            'width'                         => 'width',
            'height'                        => 'height',
            'dim_unit'                      => 'dimUnit',
            'is_taxable'                    => 'isTaxable',
            'featured_image_media_id'       => 'featuredMediaId',
            'stock_adjustment.reason'       => 'stockReason',
            'stock_adjustment.quantity'     => 'quantity',
            'inventory.quantity'            => 'quantity',
            'inventory.track_inventory'     => 'trackInventory',
            'inventory.allow_backorder'     => 'allowBackorder',
            'inventory.low_stock_threshold' => 'lowStockThreshold',
            default                         => 'name',
        };
    }

    /**
     * Whether a product opens read-only: its type is not installed, or the
     * user may not update it.
     *
     * @since 1.0.0
     *
     * @param  Product               $product  The product.
     * @param  Authenticatable|null  $user     The user.
     *
     * @return bool
     */
    public static function isReadOnly( Product $product, ?Authenticatable $user ): bool
    {
        return $product->typeIsMissing() || ! Gate::forUser( $user )->allows( 'update', $product );
    }

    /**
     * The form's starting values: a new product's defaults, or a product's
     * saved values.
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  The product, or null when creating.
     *
     * @return array<string, mixed>
     */
    public static function values( ?Product $product ): array
    {
        if ( null === $product ) {
            return [
                'name'              => '',
                'slug'              => '',
                'type'              => 'simple',
                'shortDescription'  => '',
                'description'       => '',
                'status'            => 'draft',
                'publishedAt'       => '',
                'prices'            => array_map( static fn ( string $currency ): array => self::priceRow( $currency, null, false ), StoreCurrencies::enabled( null ) ),
                'sku'               => '',
                'barcode'           => '',
                'trackInventory'    => true,
                'quantity'          => 0,
                'quantityLoaded'    => 0,
                'stockReason'       => '',
                'stockToken'        => null,
                'allowBackorder'    => false,
                'lowStockThreshold' => null,
                'weight'            => null,
                'weightUnit'        => '',
                'length'            => null,
                'width'             => null,
                'height'            => null,
                'dimUnit'           => '',
                'isTaxable'         => true,
                'taxClassKey'       => '',
                'categoryIds'       => [],
                'tagNames'          => [],
                'isFeatured'        => false,
                'catalogPosition'   => 0,
                'featuredMediaId'   => null,
                'featuredImageUrl'  => '',
                'gallery'           => [],
                'relations'         => self::emptyRelations(),
                'panelState'        => self::panelState( 'simple', null ),
            ];
        }

        $stock = InventoryItem::query()
            ->where( 'stockable_type', $product->getMorphClass() )
            ->where( 'stockable_id', $product->id )
            ->where( 'warehouse_id', InventoryItem::DEFAULT_WAREHOUSE )
            ->first();

        $relations = self::emptyRelations();

        foreach ( $product->productRelations()->get( [ 'type', 'related_product_id', 'position' ] ) as $relation ) {
            if ( isset( $relations[ $relation->type ] ) ) {
                $relations[ $relation->type ][] = (int) $relation->related_product_id;
            }
        }

        $values = [
            'name'              => (string) $product->name,
            'slug'              => (string) $product->slug,
            'type'              => (string) $product->type,
            'shortDescription'  => (string) ( $product->short_description ?? '' ),
            'description'       => (string) ( $product->description ?? '' ),
            'status'            => (string) $product->status,
            'publishedAt'       => $product->published_at?->format( 'Y-m-d\TH:i' ) ?? '',
            'prices'            => self::existingPrices( $product ),
            'sku'               => (string) ( $product->sku ?? '' ),
            'barcode'           => (string) ( $product->barcode ?? '' ),
            'trackInventory'    => null === $stock ? true : (bool) $stock->track_inventory,
            'quantity'          => null === $stock ? 0 : (int) $stock->quantity_on_hand,
            'quantityLoaded'    => null === $stock ? 0 : (int) $stock->quantity_on_hand,
            'stockReason'       => '',
            'stockToken'        => null,
            'allowBackorder'    => null !== $stock && (bool) $stock->allow_backorder,
            'lowStockThreshold' => $stock?->low_stock_threshold,
            'weight'            => $product->weight,
            'weightUnit'        => (string) ( $product->weight_unit ?? '' ),
            'length'            => $product->length,
            'width'             => $product->width,
            'height'            => $product->height,
            'dimUnit'           => (string) ( $product->dim_unit ?? '' ),
            'isTaxable'         => (bool) $product->is_taxable,
            'taxClassKey'       => (string) ( $product->tax_class_key ?? '' ),
            'categoryIds'       => $product->categories()->allRelatedIds()->map( static fn ( mixed $id ): int => (int) $id )->all(),
            'tagNames'          => $product->tags()->orderBy( 'name' )->pluck( 'name' )->all(),
            'isFeatured'        => (bool) $product->is_featured,
            'catalogPosition'   => (int) $product->position,
            'featuredMediaId'   => $product->featured_image_media_id,
            'featuredImageUrl'  => (string) ( $product->meta['featured_image_url'] ?? '' ),
            'gallery'           => $product->images()->get()->map( static fn ( ProductImage $image ): array => [
                'uid'       => 'i' . $image->id,
                'id'        => (int) $image->id,
                'media_id'  => $image->media_id,
                'image_url' => (string) ( $image->image_url ?? '' ),
                'alt_text'  => (string) ( $image->alt_text ?? '' ),
            ] )->all(),
            'relations'         => $relations,
            'panelState'        => self::panelState( (string) $product->type, $product ),
        ];

        $panelClass           = app( ProductTypePanelRegistry::class )->panelClass( (string) $product->type );
        $values['stockToken'] = self::stockToken(
            $product,
            (int) $values['quantityLoaded'],
            null === $panelClass ? [] : $panelClass::loadedStock( (array) $values['panelState'] ),
        );

        return $values;
    }

    /**
     * The one-time token a save that changes the product's stock spends.
     *
     * It is `{payload}.{action token}`: the payload carries the quantities
     * the page opened with (the product's and each saved variant's, by id),
     * and the action token is signed over the product and a hash of the
     * payload, so the quantities can't be edited. A save checks the
     * quantities it sends against the signed ones row by row, so removing a
     * variant (or anything else that changes the set of rows) doesn't spoil
     * the token.
     *
     * @since 1.0.0
     *
     * @param  Product          $product         The product.
     * @param  int              $quantityLoaded  The product's quantity the page opened with.
     * @param  array<int, int>  $variantStock    Each saved variant's quantity the page opened with, by id.
     *
     * @return string
     */
    public static function stockToken( Product $product, int $quantityLoaded, array $variantStock ): string
    {
        ksort( $variantStock );

        $payload = rtrim( strtr( base64_encode( (string) json_encode( [ 'q' => $quantityLoaded, 'v' => (object) $variantStock ] ) ), '+/', '-_' ), '=' );

        return $payload . '.' . ActionGuard::issue( self::STOCK_TOKEN_CONTEXT, 'stock', self::stockSubject( $product, $payload ) );
    }

    /**
     * A new scheduled price row.
     *
     * @since 1.0.0
     *
     * @param  string             $currency   The currency.
     * @param  ProductPrice|null  $row        The saved row, if any.
     * @param  bool               $scheduled  Whether the row has a start or end.
     *
     * @return array<string, mixed>
     */
    public static function priceRow( string $currency, ?ProductPrice $row, bool $scheduled ): array
    {
        return [
            RowKeys::KEY        => RowKeys::make(),
            'currency'          => $currency,
            'price_amount'      => null === $row ? null : (int) $row->price_amount,
            'compare_at_amount' => null === $row?->compare_at_amount ? null : (int) $row->compare_at_amount,
            'cost_amount'       => null === $row?->cost_amount ? null : (int) $row->cost_amount,
            'starts_at'         => $row?->starts_at?->format( 'Y-m-d\TH:i' ) ?? '',
            'ends_at'           => $row?->ends_at?->format( 'Y-m-d\TH:i' ) ?? '',
            'scheduled'         => $scheduled,
        ];
    }

    /**
     * A type's panel state for a product (empty without a panel).
     *
     * @since 1.0.0
     *
     * @param  string        $type     The product type.
     * @param  Product|null  $product  The product, or null when creating.
     *
     * @return array<string, mixed>
     */
    public static function panelState( string $type, ?Product $product ): array
    {
        $class = app( ProductTypePanelRegistry::class )->panelClass( $type );

        return null === $class ? [] : $class::initialState( $product );
    }

    /**
     * The type the form saves: the product's, or the submitted one.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function type(): string
    {
        return null === $this->product ? (string) ( $this->data['type'] ?? 'simple' ) : (string) $this->product->type;
    }

    /**
     * The type's panel class, or null.
     *
     * @since 1.0.0
     *
     * @return class-string<ProductTypePanel>|null
     */
    public function panelClass(): ?string
    {
        return app( ProductTypePanelRegistry::class )->panelClass( $this->type() );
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
        $amount = [ 'nullable', 'integer', 'min:0', 'max:999999999999999' ];
        $dim    = [ 'nullable', 'numeric', 'min:0', 'max:99999.999' ];

        return [
            'name'                       => [ 'required', 'string', 'max:255' ],
            'slug'                       => [ 'nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/' ],
            'type'                       => null === $this->product ? [ 'required', 'string', Rule::in( app( ProductTypeRegistry::class )->keys() ) ] : [ 'nullable', 'string' ],
            'shortDescription'           => [ 'nullable', 'string', 'max:5000' ],
            'description'                => [ 'nullable', 'string', 'max:200000' ],
            'status'                     => [ 'required', Rule::in( array_keys( self::statuses() ) ) ],
            'publishedAt'                => [ 'nullable', 'date' ],
            'prices'                     => [ 'array' ],
            'prices.*.currency'          => [ 'required', 'string', 'size:3', 'alpha' ],
            'prices.*.price_amount'      => [ 'nullable', 'integer', 'min:0', 'max:999999999999999', 'required_if:prices.*.scheduled,true' ],
            'prices.*.compare_at_amount' => $amount,
            'prices.*.cost_amount'       => $amount,
            'prices.*.starts_at'         => [ 'nullable', 'date' ],
            'prices.*.ends_at'           => [ 'nullable', 'date' ],
            'prices.*.scheduled'         => [ 'boolean' ],
            'sku'                        => [ 'nullable', 'string', 'max:100' ],
            'barcode'                    => [ 'nullable', 'string', 'max:100' ],
            'trackInventory'             => [ 'boolean' ],
            'quantity'                   => [ 'nullable', 'integer', 'min:-1000000', 'max:1000000' ],
            'quantityLoaded'             => [ 'nullable', 'integer', 'min:-1000000', 'max:1000000' ],
            'stockToken'                 => [ 'nullable', 'string', 'max:100000' ],
            'stockReason'                => [ Rule::requiredIf( fn (): bool => $this->stockChanged() ), 'nullable', 'string', 'max:255' ],
            'allowBackorder'             => [ 'boolean' ],
            'lowStockThreshold'          => [ 'nullable', 'integer', 'min:0', 'max:1000000' ],
            'weight'                     => $dim,
            'weightUnit'                 => [ 'nullable', 'required_with:weight', Rule::in( self::WEIGHT_UNITS ) ],
            'length'                     => $dim,
            'width'                      => $dim,
            'height'                     => $dim,
            'dimUnit'                    => [ 'nullable', Rule::requiredIf( fn (): bool => $this->hasDimensions() ), Rule::in( self::DIM_UNITS ) ],
            'isTaxable'                  => [ 'boolean' ],
            'taxClassKey'                => [ 'nullable', 'string', Rule::exists( TaxClass::class, 'key' ) ],
            'categoryIds'                => [ 'array' ],
            'categoryIds.*'              => [ 'integer', Rule::exists( ProductCategory::class, 'id' ) ],
            'tagNames'                   => [ 'array', 'max:50' ],
            'tagNames.*'                 => [ 'string', 'max:120' ],
            'isFeatured'                 => [ 'boolean' ],
            'catalogPosition'            => [ 'nullable', 'integer', 'min:0', 'max:4294967295' ],
            'featuredMediaId'            => [ 'nullable', 'integer', 'min:1', DigitalDisks::viewableMedia( $this->savedMediaIds() ) ],
            'featuredImageUrl'           => [ 'nullable', 'string', 'max:1000', 'url:http,https' ],
            'gallery'                    => [ 'array', 'max:50' ],
            'gallery.*.id'               => [ 'nullable', 'integer' ],
            'gallery.*.media_id'         => [ 'nullable', 'integer', 'min:1', DigitalDisks::viewableMedia( $this->savedMediaIds() ) ],
            'gallery.*.image_url'        => [ 'nullable', 'string', 'max:1000', 'url:http,https', 'required_without:gallery.*.media_id' ],
            'gallery.*.alt_text'         => [ 'nullable', 'string', 'max:255' ],
            'panelState'                 => [ 'array' ],
            ...$this->relationRules(),
            ...$this->scheduledPriceRules(),
            ...$this->compareAtRules(),
        ];
    }

    /**
     * Custom validation messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [ 'prices.*.compare_at_amount.gt' => __( 'The compare-at price must be higher than the price.' ) ];
    }

    /**
     * The fields' names in messages.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'name'                       => __( 'name' ),
            'slug'                       => __( 'slug' ),
            'type'                       => __( 'type' ),
            'shortDescription'           => __( 'short description' ),
            'description'                => __( 'description' ),
            'status'                     => __( 'status' ),
            'publishedAt'                => __( 'publish date' ),
            'prices.*.currency'          => __( 'currency' ),
            'prices.*.price_amount'      => __( 'price' ),
            'prices.*.compare_at_amount' => __( 'compare-at price' ),
            'prices.*.cost_amount'       => __( 'cost' ),
            'prices.*.starts_at'         => __( 'start' ),
            'prices.*.ends_at'           => __( 'end' ),
            'sku'                        => __( 'SKU' ),
            'barcode'                    => __( 'barcode' ),
            'quantity'                   => __( 'quantity' ),
            'stockReason'                => __( 'reason' ),
            'lowStockThreshold'          => __( 'low-stock threshold' ),
            'weight'                     => __( 'weight' ),
            'weightUnit'                 => __( 'weight unit' ),
            'length'                     => __( 'length' ),
            'width'                      => __( 'width' ),
            'height'                     => __( 'height' ),
            'dimUnit'                    => __( 'dimension unit' ),
            'taxClassKey'                => __( 'tax class' ),
            'categoryIds.*'              => __( 'category' ),
            'tagNames.*'                 => __( 'tag' ),
            'catalogPosition'            => __( 'catalog position' ),
            'featuredImageUrl'           => __( 'featured image URL' ),
            'gallery.*.image_url'        => __( 'image URL' ),
            'gallery.*.alt_text'         => __( 'alt text' ),
            'relations.upsell'           => __( 'upsells' ),
            'relations.cross_sell'       => __( 'cross-sells' ),
            'relations.related'          => __( 'related products' ),
            'relations.upsell.*'         => __( 'upsell' ),
            'relations.cross_sell.*'     => __( 'cross-sell' ),
            'relations.related.*'        => __( 'related product' ),
        ];
    }

    /**
     * Saves the product and its panel in one transaction. A save that
     * changes stock first spends the page's `stockToken`; when the token is
     * spent, expired or doesn't match the quantities sent, nothing is saved,
     * a warning toast is queued and null is returned.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $validated  The validated fields.
     *
     * @throws ValidationException When the engine refuses a field.
     *
     * @return Product|null
     */
    public function save( array $validated ): ?Product
    {
        $panelClass = $this->panelClass();
        $product    = $this->product;
        $panelState = (array) ( $validated['panelState'] ?? [] );

        if ( null !== $product && ( $this->stockChanged() || ( null !== $panelClass && $panelClass::changesStock( $panelState ) ) ) ) {
            [ $payload, $token ] = array_pad( explode( '.', (string) ( $validated['stockToken'] ?? '' ), 2 ), 2, '' );
            $signed              = self::decodeStock( $payload );

            if ( null === $signed || ! $this->matchesSignedStock( $signed, null === $panelClass ? [] : $panelClass::loadedStock( $panelState ) ) ) {
                Toasts::warning( __( 'This action has expired.' ), __( 'Reload the page and try again.' ) );

                return null;
            }

            return ActionGuard::run(
                $token,
                self::STOCK_TOKEN_CONTEXT,
                'stock',
                fn (): Product => $this->write( $validated ),
                self::stockSubject( $product, $payload ),
            );
        }

        return $this->write( $validated );
    }

    /**
     * Whether a saved product's stock is being changed.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function stockChanged(): bool
    {
        return null !== $this->product
            && $this->tracksStock()
            && (bool) ( $this->data['trackInventory'] ?? true )
            && $this->canAdjustStock()
            && is_numeric( $this->data['quantity'] ?? null )
            && (int) $this->data['quantity'] !== $this->quantityLoaded();
    }

    /**
     * Whether the type keeps stock of its own.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function tracksStock(): bool
    {
        $registry = app( ProductTypeRegistry::class );
        $type     = $this->type();

        return $registry->has( $type ) && $registry->get( $type )->isInventoryTracked();
    }

    /**
     * Whether the user may change the product's stock.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    public function canAdjustStock(): bool
    {
        return StockLevels::canAdjust( auth()->user(), $this->product );
    }

    /**
     * The product's data for `ProductService`.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $values    The validated fields.
     * @param  bool                  $creating  Whether the product is new.
     *
     * @return array<string, mixed>
     */
    protected function productData( array $values, bool $creating ): array
    {
        $mediaId    = is_numeric( $values['featuredMediaId'] ?? null ) ? (int) $values['featuredMediaId'] : null;
        $weightUnit = (string) ( $values['weightUnit'] ?? '' );
        $dimUnit    = (string) ( $values['dimUnit'] ?? '' );
        $taxClass   = (string) ( $values['taxClassKey'] ?? '' );
        $relations  = (array) ( $values['relations'] ?? [] );
        $slug       = trim( (string) ( $values['slug'] ?? '' ) );

        $data = [
            'name'                    => trim( (string) $values['name'] ),
            'slug'                    => '' === $slug ? null : $slug,
            'short_description'       => sanitizeText( (string) ( $values['shortDescription'] ?? '' ) ),
            'description'             => Html::clean( (string) ( $values['description'] ?? '' ) ),
            'status'                  => (string) $values['status'],
            'published_at'            => '' === (string) ( $values['publishedAt'] ?? '' ) ? null : Carbon::parse( (string) $values['publishedAt'] ),
            'sku'                     => (string) ( $values['sku'] ?? '' ),
            'barcode'                 => (string) ( $values['barcode'] ?? '' ),
            'weight'                  => self::decimalOrNull( $values['weight'] ?? null ),
            'weight_unit'             => '' === $weightUnit ? null : $weightUnit,
            'length'                  => self::decimalOrNull( $values['length'] ?? null ),
            'width'                   => self::decimalOrNull( $values['width'] ?? null ),
            'height'                  => self::decimalOrNull( $values['height'] ?? null ),
            'dim_unit'                => '' === $dimUnit ? null : $dimUnit,
            'is_taxable'              => (bool) ( $values['isTaxable'] ?? true ),
            'tax_class_key'           => '' === $taxClass ? null : $taxClass,
            'prices'                  => $this->priceRows( (array) ( $values['prices'] ?? [] ) ),
            'category_ids'            => array_map( 'intval', array_values( (array) ( $values['categoryIds'] ?? [] ) ) ),
            'tag_ids'                 => $this->tagIds( (array) ( $values['tagNames'] ?? [] ) ),
            'is_featured'             => (bool) ( $values['isFeatured'] ?? false ),
            'position'                => is_numeric( $values['catalogPosition'] ?? null ) ? (int) $values['catalogPosition'] : 0,
            'featured_image_media_id' => $mediaId,
            'featured_image_url'      => null === $mediaId ? (string) ( $values['featuredImageUrl'] ?? '' ) : '',
            'relations'               => array_map(
                static fn ( array $ids ): array => array_map( 'intval', array_values( $ids ) ),
                array_intersect_key( array_map( static fn ( mixed $ids ): array => (array) $ids, $relations ), array_flip( ProductRelation::TYPES ) ) + self::emptyRelations(),
            ),
            'images'                  => array_map( static fn ( array $row ): array => [
                'id'        => $row['id'] ?? null,
                'media_id'  => $row['media_id'] ?? null,
                'image_url' => $row['image_url'] ?? null,
                'alt_text'  => $row['alt_text'] ?? null,
            ], array_values( array_filter( (array) ( $values['gallery'] ?? [] ), 'is_array' ) ) ),
        ];

        if ( null === $data['slug'] ) {
            unset( $data['slug'] );
        }

        // Types without stock of their own (digital, grouped) get no stock
        // row, and stock needs `inventory.adjust`.
        if ( ! $this->tracksStock() || ! $this->canAdjustStock() ) {
            if ( $creating ) {
                $data['type'] = $this->type();
            }

            return $data;
        }

        $tracking  = (bool) ( $values['trackInventory'] ?? true );
        $threshold = $values['lowStockThreshold'] ?? null;

        $data['inventory'] = [
            'track_inventory'     => $tracking,
            'allow_backorder'     => (bool) ( $values['allowBackorder'] ?? false ),
            'low_stock_threshold' => null === $threshold || '' === (string) $threshold ? null : (int) $threshold,
        ];

        if ( $creating ) {
            $data['type']                          = $this->type();
            $data['inventory']['quantity_on_hand'] = (int) ( $values['quantity'] ?? 0 );

            return $data;
        }

        $delta = $tracking && is_numeric( $values['quantity'] ?? null ) ? (int) $values['quantity'] - $this->quantityLoaded() : 0;

        if ( 0 !== $delta ) {
            $data['stock_adjustment'] = [ 'delta' => $delta, 'reason' => (string) ( $values['stockReason'] ?? '' ) ];
        }

        return $data;
    }

    /**
     * The non-empty price rows, remembering which form row each came from.
     *
     * @since 1.0.0
     *
     * @param  array<int|string, mixed>  $prices  The form's price rows.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function priceRows( array $prices ): array
    {
        $rows                = [];
        $this->priceRowIndex = [];

        foreach ( $prices as $index => $row ) {
            if ( ! is_array( $row ) || null === ( $row['price_amount'] ?? null ) || '' === $row['price_amount'] ) {
                continue;
            }

            $this->priceRowIndex[ count( $rows ) ] = (int) $index;

            $scheduled = true === filter_var( $row['scheduled'] ?? false, FILTER_VALIDATE_BOOLEAN );

            $rows[] = [
                'currency'          => strtoupper( (string) $row['currency'] ),
                'price_amount'      => (int) $row['price_amount'],
                'compare_at_amount' => self::intOrNull( $row['compare_at_amount'] ?? null ),
                'cost_amount'       => self::intOrNull( $row['cost_amount'] ?? null ),
                'starts_at'         => $scheduled && '' !== (string) ( $row['starts_at'] ?? '' ) ? Carbon::parse( $row['starts_at'] ) : null,
                'ends_at'           => $scheduled && '' !== (string) ( $row['ends_at'] ?? '' ) ? Carbon::parse( $row['ends_at'] ) : null,
            ];
        }

        return $rows;
    }

    /**
     * The tags' ids, creating new tags for a user who may create products.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $names  The tag names.
     *
     * @throws ProductWriteException When a tag is new and the user may not create tags.
     *
     * @return array<int, int>
     */
    protected function tagIds( array $names ): array
    {
        $tags      = app( ProductTagService::class );
        $mayCreate = null;
        $ids       = [];

        foreach ( $names as $name ) {
            $name = trim( sanitizeText( (string) $name ) );

            if ( '' === $name ) {
                continue;
            }

            $slug     = Str::slug( $name );
            $existing = '' === $slug ? null : ProductTag::query()->where( 'slug', $slug )->first();

            if ( null === $existing && ! ( $mayCreate ??= Gate::forUser( auth()->user() )->allows( 'create', Product::class ) ) ) {
                throw ProductWriteException::field( 'tag_ids', 'forbidden', __( 'Tag ":tag" does not exist, and you may not create tags.', [ 'tag' => $name ] ) );
            }

            $ids[] = (int) ( $existing ?? $tags->findOrCreate( $name ) )->id;
        }

        return array_values( array_unique( $ids ) );
    }

    /**
     * The quantity the page opened with.
     *
     * @since 1.0.0
     *
     * @return int
     */
    protected function quantityLoaded(): int
    {
        if ( is_numeric( $this->data['quantityLoaded'] ?? null ) ) {
            return (int) $this->data['quantityLoaded'];
        }

        if ( null === $this->product ) {
            return 0;
        }

        return (int) InventoryItem::query()
            ->where( 'stockable_type', $this->product->getMorphClass() )
            ->where( 'stockable_id', $this->product->id )
            ->where( 'warehouse_id', InventoryItem::DEFAULT_WAREHOUSE )
            ->value( 'quantity_on_hand' );
    }

    /**
     * The linked-products rules.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function relationRules(): array
    {
        $rules = [ 'relations' => [ 'array', static function ( string $attribute, mixed $value, Closure $fail ): void {
            if ( [] !== array_diff( array_keys( (array) $value ), ProductRelation::TYPES ) ) {
                $fail( __( 'Unknown relation type.' ) );
            }
        } ] ];

        foreach ( ProductRelation::TYPES as $type ) {
            $rules[ 'relations.' . $type ]        = [ 'array', 'max:' . self::MAX_RELATIONS ];
            $rules[ 'relations.' . $type . '.*' ] = [ 'integer', 'distinct', Rule::exists( Product::class, 'id' ) ];
        }

        return $rules;
    }

    /**
     * Scheduled rows need a start or an end, and the end after the start.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function scheduledPriceRules(): array
    {
        $rules = [];

        foreach ( (array) ( $this->data['prices'] ?? [] ) as $index => $row ) {
            if ( ! is_array( $row ) || true !== filter_var( $row['scheduled'] ?? false, FILTER_VALIDATE_BOOLEAN ) ) {
                continue;
            }

            $rules[ "prices.{$index}.starts_at" ] = [ 'nullable', 'date', "required_without:prices.{$index}.ends_at" ];

            if ( '' !== (string) ( $row['starts_at'] ?? '' ) ) {
                $rules[ "prices.{$index}.ends_at" ] = [ 'nullable', 'date', "after:prices.{$index}.starts_at" ];
            }
        }

        return $rules;
    }

    /**
     * A compare-at price must be higher than the row's price.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function compareAtRules(): array
    {
        $rules = [];

        foreach ( (array) ( $this->data['prices'] ?? [] ) as $index => $row ) {
            if ( ! is_array( $row ) || ! is_numeric( $row['price_amount'] ?? null ) || ! is_numeric( $row['compare_at_amount'] ?? null ) ) {
                continue;
            }

            $rules[ "prices.{$index}.compare_at_amount" ] = [ 'nullable', 'integer', 'min:0', 'max:999999999999999', "gt:prices.{$index}.price_amount" ];
        }

        return $rules;
    }

    /**
     * The media ids already on the product (kept even when the user may no
     * longer view them).
     *
     * @since 1.0.0
     *
     * @return array<int, int>
     */
    protected function savedMediaIds(): array
    {
        if ( null === $this->product ) {
            return [];
        }

        $ids = $this->product->images()->whereNotNull( 'media_id' )->pluck( 'media_id' )->map( static fn ( mixed $id ): int => (int) $id )->all();

        if ( null !== $this->product->featured_image_media_id ) {
            $ids[] = (int) $this->product->featured_image_media_id;
        }

        return $ids;
    }

    /**
     * Whether any dimension is filled in.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    protected function hasDimensions(): bool
    {
        foreach ( [ 'length', 'width', 'height' ] as $field ) {
            $value = $this->data[ $field ] ?? null;

            if ( null !== $value && '' !== (string) $value ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Each linked-products list, empty.
     *
     * @since 1.0.0
     *
     * @return array<string, array<int, int>>
     */
    protected static function emptyRelations(): array
    {
        return array_fill_keys( ProductRelation::TYPES, [] );
    }

    /**
     * A product's prices: one base row per enabled currency, then its
     * scheduled rows.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function existingPrices( Product $product ): array
    {
        $rows      = $product->prices()->orderBy( 'currency' )->orderBy( 'starts_at' )->get();
        $base      = [];
        $scheduled = [];

        foreach ( StoreCurrencies::enabled( $product ) as $currency ) {
            $base[ $currency ] = self::priceRow( $currency, $rows->first( static fn ( ProductPrice $row ): bool => $row->currency === $currency && null === $row->starts_at && null === $row->ends_at ), false );
        }

        foreach ( $rows as $row ) {
            if ( null !== $row->starts_at || null !== $row->ends_at ) {
                $scheduled[] = self::priceRow( (string) $row->currency, $row, true );
            }
        }

        return [ ...array_values( $base ), ...$scheduled ];
    }

    /**
     * A decimal, or null when empty.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return float|null
     */
    protected static function decimalOrNull( mixed $value ): ?float
    {
        return null === $value || '' === $value ? null : (float) $value;
    }

    /**
     * An integer, or null when empty.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return int|null
     */
    protected static function intOrNull( mixed $value ): ?int
    {
        return null === $value || '' === $value ? null : (int) $value;
    }

    /**
     * Writes the product and its panel in one transaction.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $validated  The validated fields.
     *
     * @throws ValidationException When the engine refuses a field.
     *
     * @return Product
     */
    private function write( array $validated ): Product
    {
        $panelClass = $this->panelClass();
        $product    = $this->product;

        try {
            return DB::transaction( function () use ( $product, $panelClass, $validated ): Product {
                $service = app( ProductService::class );
                $data    = $this->productData( $validated, null === $product );
                $saved   = null === $product ? $service->create( $data ) : $service->update( $product, $data );

                if ( null !== $panelClass ) {
                    try {
                        $panelClass::save( $saved, (array) ( $validated['panelState'] ?? [] ) );
                    } catch ( ProductWriteException $exception ) {
                        throw new ProductWriteException( array_map(
                            static fn ( array $error ): array => [ 'field' => 'panelState.' . ( $error['field'] ?? 'form' ) ] + $error,
                            $exception->errors,
                        ) );
                    }
                }

                return $saved;
            } );
        } catch ( ProductWriteException $exception ) {
            $messages = [];

            foreach ( $exception->errors as $error ) {
                $messages[ self::formField( (string) ( $error['field'] ?? '' ), $this->priceRowIndex ) ][] = (string) $error['message'];
            }

            throw ValidationException::withMessages( $messages );
        }
    }

    /**
     * The subject a stock token is signed over: the product and its
     * payload's hash.
     *
     * @since 1.0.0
     *
     * @param  Product  $product  The product.
     * @param  string   $payload  The token's payload.
     *
     * @return string
     */
    private static function stockSubject( Product $product, string $payload ): string
    {
        return 'product:' . $product->getKey() . ':' . hash( 'sha256', $payload );
    }

    /**
     * A stock token's payload: the quantities the page opened with, or null
     * when it can't be read.
     *
     * @since 1.0.0
     *
     * @param  string  $payload  The payload.
     *
     * @return array{q: int, v: array<int, int>}|null
     */
    private static function decodeStock( string $payload ): ?array
    {
        $json = base64_decode( strtr( $payload, '-_', '+/' ), true );
        $data = false === $json ? null : json_decode( $json, true );

        if ( ! is_array( $data ) || ! is_int( $data['q'] ?? null ) || ! is_array( $data['v'] ?? null ) ) {
            return null;
        }

        $variants = [];

        foreach ( $data['v'] as $id => $stock ) {
            if ( ! is_numeric( $id ) || ! is_int( $stock ) ) {
                return null;
            }

            $variants[ (int) $id ] = $stock;
        }

        return [ 'q' => $data['q'], 'v' => $variants ];
    }

    /**
     * Whether the starting quantities the save sends are the signed ones:
     * the product's (when its stock changes), and each saved variant row's
     * that is still sent. A saved variant the page didn't open with can't be
     * checked, so it refuses the save.
     *
     * @since 1.0.0
     *
     * @param  array{q: int, v: array<int, int>}  $signed  The signed quantities.
     * @param  array<int, int>                    $sent    Each sent saved variant's starting quantity, by id.
     *
     * @return bool
     */
    private function matchesSignedStock( array $signed, array $sent ): bool
    {
        if ( $this->stockChanged() && $this->quantityLoaded() !== $signed['q'] ) {
            return false;
        }

        foreach ( $sent as $id => $stock ) {
            if ( ! array_key_exists( $id, $signed['v'] ) || $signed['v'][ $id ] !== $stock ) {
                return false;
            }
        }

        return true;
    }
}
