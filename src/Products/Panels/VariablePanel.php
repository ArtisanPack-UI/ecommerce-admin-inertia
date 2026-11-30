<?php

/**
 * Variable product panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Products\Panels;

use ArtisanPackUI\Ecommerce\Exceptions\ProductWriteException;
use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductAttribute;
use ArtisanPackUI\Ecommerce\Models\ProductAttributeValue;
use ArtisanPackUI\Ecommerce\Models\ProductPrice;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Support\DigitalDisks;
use ArtisanPackUI\EcommerceAdminInertia\Support\ProductMedia;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * The `variable` type panel (spec §7.2): attributes, the variant generator,
 * and the variants table.
 *
 * - Attributes have a key, label, ordered values (each with an optional
 *   swatch), and a "used for variations" flag. Rows carry a client id
 *   (`uid`) so variants keep pointing at the right values while attributes
 *   are renamed or reordered before saving.
 * - "Generate variants" adds a row for every combination of the variation
 *   attributes' values that has none yet; above
 *   {@see self::CONFIRM_ABOVE} new variants it asks first. The client does
 *   this with `@artisanpack-ui/ecommerce-admin-core`'s
 *   `missingVariantCombinations()`; the save caps the table at
 *   {@see self::MAX_VARIANTS}.
 * - Each variant has an SKU, a price per enabled currency, stock, an image,
 *   and a position. Stock changes on saved variants need a reason.
 *
 * On save, attributes go through `ProductService::syncAttributes()` and each
 * variant through `createVariant()` / `updateVariant()`; variants removed
 * from the table are deleted.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class VariablePanel extends ProductTypePanel
{
    /**
     * Generating more new variants than this asks for confirmation.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const CONFIRM_ABOVE = 50;

    /**
     * Most variants the table holds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_VARIANTS = ProductService::MAX_GENERATED_VARIANTS;

    /**
     * @since 1.0.0
     *
     * @return string
     */
    public static function label(): string
    {
        return __( 'Variants' );
    }

    /**
     * @since 1.0.0
     *
     * @param  Product|null  $product  Product.
     *
     * @return array<string, mixed>
     */
    public static function initialState( ?Product $product ): array
    {
        if ( null === $product ) {
            return [ 'attributes' => [], 'variants' => [], 'stock_reason' => '' ];
        }

        $attributes = $product->productAttributes()
            ->with( [ 'values' => static fn ( $query ) => $query->orderBy( 'position' )->orderBy( 'id' ) ] )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get();

        $currencies = StoreCurrencies::enabled( $product );
        $variants   = $product->variants()
            ->with( [ 'optionValues', 'prices' => static fn ( $query ) => $query->whereNull( 'starts_at' )->whereNull( 'ends_at' ) ] )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get();

        $stock = InventoryItem::query()
            ->where( 'stockable_type', ( new ProductVariant() )->getMorphClass() )
            ->whereIn( 'stockable_id', $variants->pluck( 'id' ) )
            ->where( 'warehouse_id', InventoryItem::DEFAULT_WAREHOUSE )
            ->get()
            ->keyBy( 'stockable_id' );

        return [
            'attributes'   => $attributes->map( static fn ( ProductAttribute $attribute ): array => [
                'uid'          => 'a' . $attribute->id,
                'id'           => (int) $attribute->id,
                'key'          => (string) $attribute->key,
                'label'        => (string) $attribute->label,
                'is_variation' => (bool) $attribute->is_variation,
                'values'       => $attribute->values->map( static fn ( ProductAttributeValue $value ): array => [
                    'uid'    => 'v' . $value->id,
                    'id'     => (int) $value->id,
                    'value'  => (string) $value->value,
                    'label'  => (string) $value->label,
                    'swatch' => (string) ( $value->swatch ?? '' ),
                ] )->all(),
            ] )->all(),
            'variants'     => $variants->map( static function ( ProductVariant $variant ) use ( $currencies, $stock ): array {
                $prices = [];

                foreach ( $currencies as $currency ) {
                    $row                 = $variant->prices->firstWhere( 'currency', $currency );
                    $prices[ $currency ] = null === $row ? null : (int) $row->price_amount;
                }

                $item = $stock->get( $variant->id );

                return [
                    'id'             => (int) $variant->id,
                    'name'           => (string) ( $variant->name ?? '' ),
                    'sku'            => (string) ( $variant->sku ?? '' ),
                    'options'        => $variant->optionValues->mapWithKeys( static fn ( $option ): array => [ 'a' . $option->product_attribute_id => 'v' . $option->product_attribute_value_id ] )->all(),
                    'prices'         => $prices,
                    'stock'          => null === $item ? 0 : (int) $item->quantity_on_hand,
                    'stock_loaded'   => null === $item ? 0 : (int) $item->quantity_on_hand,
                    'image_media_id' => $variant->image_media_id,
                    'image_url'      => (string) ( $variant->meta['image_url'] ?? '' ),
                ];
            } )->all(),
            'stock_reason' => '',
        ];
    }

    /**
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    State.
     * @param  Product|null          $product  Product.
     *
     * @return array<string, mixed>
     */
    public static function rules( array $state, ?Product $product ): array
    {
        return [
            'attributes'                   => [ 'array', 'max:20', self::distinctKeys() ],
            'attributes.*'                 => [ 'array' ],
            'attributes.*.uid'             => [ 'required', 'string', 'max:40', 'distinct' ],
            'attributes.*.id'              => [ 'nullable', 'integer' ],
            'attributes.*.label'           => [ 'required', 'string', 'max:120' ],
            'attributes.*.key'             => [ 'nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_\- ]*$/' ],
            'attributes.*.is_variation'    => [ 'boolean' ],
            'attributes.*.values'          => [ 'array', 'max:100' ],
            'attributes.*.values.*'        => [ 'array' ],
            'attributes.*.values.*.uid'    => [ 'required', 'string', 'max:40', 'distinct' ],
            'attributes.*.values.*.id'     => [ 'nullable', 'integer' ],
            'attributes.*.values.*.label'  => [ 'required', 'string', 'max:120' ],
            'attributes.*.values.*.swatch' => [ 'nullable', 'string', 'max:60', 'regex:/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]+|[A-Za-z0-9_\-\/\.]+)$/' ],
            'variants'                     => [ 'array', 'max:' . self::MAX_VARIANTS, self::distinctSkus() ],
            'variants.*'                   => [ 'array' ],
            'variants.*.id'                => [ 'nullable', 'integer' ],
            'variants.*.options'           => [ 'array' ],
            'variants.*.options.*'         => [ 'string', 'max:40' ],
            'variants.*.prices'            => [ 'array' ],
            'variants.*.name'              => [ 'nullable', 'string', 'max:255' ],
            'variants.*.sku'               => [ 'nullable', 'string', 'max:100' ],
            'variants.*.prices.*'          => [ 'nullable', 'integer', 'min:0', 'max:999999999999999' ],
            'variants.*.stock'             => [ 'nullable', 'integer', 'min:-1000000', 'max:1000000' ],
            'variants.*.stock_loaded'      => [ 'nullable', 'integer', 'min:-1000000', 'max:1000000' ],
            ...self::stockLoadedRules( $state ),
            ...self::imageRules( $state, $product ),
            'variants.*.image_media_id'    => [ 'nullable', 'integer', 'min:1' ],
            'variants.*.image_url'         => [ 'nullable', 'string', 'max:1000', 'url:http,https' ],
            'stock_reason'                 => [ Rule::requiredIf( self::stockChanged( $state ) ), 'nullable', 'string', 'max:255' ],
        ];
    }

    /**
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function validationAttributes(): array
    {
        return [
            'attributes.*.label'           => __( 'attribute label' ),
            'attributes.*.key'             => __( 'attribute key' ),
            'attributes.*.values.*.label'  => __( 'value' ),
            'attributes.*.values.*.swatch' => __( 'swatch' ),
            'variants.*.name'              => __( 'variant name' ),
            'variants.*.sku'               => __( 'SKU' ),
            'variants.*.prices.*'          => __( 'price' ),
            'variants.*.stock'             => __( 'stock' ),
            'variants.*.stock_loaded'      => __( 'stock' ),
            'variants.*.image_url'         => __( 'image URL' ),
            'stock_reason'                 => __( 'reason' ),
        ];
    }

    /**
     * @since 1.0.0
     *
     * @param  Product               $product  Saved product.
     * @param  array<string, mixed>  $state    Validated state.
     *
     * @throws ProductWriteException When the engine refuses a row.
     *
     * @return void
     */
    public static function save( Product $product, array $state ): void
    {
        $service    = app( ProductService::class );
        $currencies = StoreCurrencies::enabled( $product );
        $rows       = array_values( (array) ( $state['attributes'] ?? [] ) );

        $saved = $service->syncAttributes( $product, array_map( static fn ( array $attribute ): array => [
            'id'           => $attribute['id'] ?? null,
            'key'          => '' === trim( (string) ( $attribute['key'] ?? '' ) ) ? (string) $attribute['label'] : (string) $attribute['key'],
            'label'        => (string) $attribute['label'],
            'is_variation' => (bool) ( $attribute['is_variation'] ?? true ),
            'values'       => array_map( static fn ( array $value ): array => [
                'id'     => $value['id'] ?? null,
                'value'  => $value['value'] ?? null,
                'label'  => (string) $value['label'],
                'swatch' => $value['swatch'] ?? null,
            ], array_values( (array) ( $attribute['values'] ?? [] ) ) ),
        ], $rows ) );

        // Map client ids to the saved rows (both lists are in the same order).
        $attributeIds = [];
        $valueIds     = [];

        foreach ( $rows as $index => $attribute ) {
            $model = $saved->get( $index );

            if ( null === $model || ! (bool) ( $attribute['is_variation'] ?? true ) ) {
                continue;
            }

            $attributeIds[ $attribute['uid'] ] = (int) $model->id;
            $values                            = $model->values->sortBy( 'position' )->values();

            foreach ( array_values( (array) ( $attribute['values'] ?? [] ) ) as $position => $value ) {
                if ( null !== $values->get( $position ) ) {
                    $valueIds[ $value['uid'] ] = (int) $values->get( $position )->id;
                }
            }
        }

        // Delete removed variants first, so a re-added combination or SKU
        // doesn't collide with the row it replaces.
        $incoming = array_values( array_filter( array_map(
            static fn ( array $variant ): ?int => isset( $variant['id'] ) && '' !== $variant['id'] ? (int) $variant['id'] : null,
            (array) ( $state['variants'] ?? [] ),
        ) ) );

        foreach ( $product->variants()->whereNotIn( 'id', $incoming )->get() as $removed ) {
            $service->deleteVariant( $removed );
        }

        foreach ( array_values( (array) ( $state['variants'] ?? [] ) ) as $position => $variant ) {
            $options = [];

            foreach ( (array) ( $variant['options'] ?? [] ) as $attributeUid => $valueUid ) {
                if ( isset( $attributeIds[ $attributeUid ], $valueIds[ $valueUid ] ) ) {
                    $options[ $attributeIds[ $attributeUid ] ] = $valueIds[ $valueUid ];
                }
            }

            $data = [
                'name'           => (string) ( $variant['name'] ?? '' ),
                'sku'            => (string) ( $variant['sku'] ?? '' ),
                'position'       => $position,
                'image_media_id' => isset( $variant['image_media_id'] ) && '' !== $variant['image_media_id'] ? (int) $variant['image_media_id'] : null,
                'meta'           => [ 'image_url' => ProductMedia::safeUrl( $variant['image_url'] ?? null ) ],
                'option_values'  => $options,
            ];

            try {
                $model = self::writeVariant( $service, $product, $variant, $data, (string) ( $state['stock_reason'] ?? '' ) );
                self::writePrices( $model, (array) ( $variant['prices'] ?? [] ), $currencies );
            } catch ( ProductWriteException $exception ) {
                throw new ProductWriteException( array_map(
                    static fn ( array $error ): array => self::variantError( $position, $error ),
                    $exception->errors,
                ) );
            }
        }
    }

    /**
     * The panel's props: the enabled currencies, the limits, whether stock
     * can be changed, and each saved variant's image preview.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     * @param  array<string, mixed>  $state    The panel state the page sends.
     *
     * @return array{currencies: array<int, string>, baseCurrency: string, maxVariants: int, confirmAbove: int, canAdjustStock: bool, mediaLibrary: bool, previews: array<string, string>}
     */
    public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
    {
        $previews = [];
        $rows     = array_filter( (array) ( $state['variants'] ?? [] ), static fn ( mixed $variant ): bool => is_array( $variant ) && is_numeric( $variant['id'] ?? null ) );
        $urls     = ProductMedia::mediaUrls( array_values( array_unique( array_map(
            static fn ( array $variant ): int => (int) $variant['image_media_id'],
            array_filter( $rows, static fn ( array $variant ): bool => is_numeric( $variant['image_media_id'] ?? null ) ),
        ) ) ) );

        foreach ( $rows as $variant ) {
            $url = is_numeric( $variant['image_media_id'] ?? null )
                ? ( $urls[ (int) $variant['image_media_id'] ] ?? null )
                : ProductMedia::safeUrl( $variant['image_url'] ?? null );

            if ( null !== $url ) {
                $previews[ (string) $variant['id'] ] = $url;
            }
        }

        return [
            'currencies'     => StoreCurrencies::enabled( $product ),
            'baseCurrency'   => StoreCurrencies::base(),
            'maxVariants'    => self::MAX_VARIANTS,
            'confirmAbove'   => self::CONFIRM_ABOVE,
            'canAdjustStock' => StockLevels::canAdjust( $user, null ),
            'mediaLibrary'   => ProductMedia::libraryInstalled(),
            'previews'       => (object) $previews,
        ];
    }

    /**
     * Each saved variant's stock the page opened with, by id.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  State.
     *
     * @return array<int, int>
     */
    public static function loadedStock( array $state ): array
    {
        $stock = [];

        foreach ( (array) ( $state['variants'] ?? [] ) as $variant ) {
            if ( is_array( $variant ) && is_numeric( $variant['id'] ?? null ) ) {
                $stock[ (int) $variant['id'] ] = is_numeric( $variant['stock_loaded'] ?? null ) ? (int) $variant['stock_loaded'] : 0;
            }
        }

        return $stock;
    }

    /**
     * Whether any saved variant's stock was edited.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  State.
     *
     * @return bool
     */
    public static function changesStock( array $state ): bool
    {
        return self::stockChanged( $state );
    }

    /**
     * A saved variant row must send the stock the page opened with, since
     * its stock change is measured from it.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  State.
     *
     * @return array<string, array<int, string>>
     */
    protected static function stockLoadedRules( array $state ): array
    {
        $rules = [];

        foreach ( (array) ( $state['variants'] ?? [] ) as $index => $variant ) {
            if ( is_array( $variant ) && null !== ( $variant['id'] ?? null ) && '' !== $variant['id'] ) {
                $rules[ "variants.{$index}.stock_loaded" ] = [ 'required', 'integer', 'min:-1000000', 'max:1000000' ];
            }
        }

        return $rules;
    }

    /**
     * Per-row image rules: a newly chosen media item must be one the user
     * may view; the image a saved variant already has stays valid (looked
     * up by the row's id on this product, not trusted from the client).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state    State.
     * @param  Product|null          $product  Product.
     *
     * @return array<string, array<int, mixed>>
     */
    protected static function imageRules( array $state, ?Product $product ): array
    {
        $saved = self::savedImages( (array) ( $state['variants'] ?? [] ), $product );
        $rules = [];

        foreach ( (array) ( $state['variants'] ?? [] ) as $index => $variant ) {
            $id         = is_array( $variant ) && is_numeric( $variant['id'] ?? null ) ? (int) $variant['id'] : null;
            $savedMedia = null === $id ? null : ( $saved[ $id ] ?? null );

            $rules[ "variants.{$index}.image_media_id" ] = [ DigitalDisks::viewableMedia( null === $savedMedia ? [] : [ $savedMedia ] ) ];
        }

        return $rules;
    }

    /**
     * The saved image media id of each of the rows' variants on this
     * product, keyed by variant id.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $variants  State rows.
     * @param  Product|null       $product   Product.
     *
     * @return array<int, int>
     */
    protected static function savedImages( array $variants, ?Product $product ): array
    {
        $ids = array_values( array_filter( array_map( static fn ( mixed $variant ): ?int => is_array( $variant ) && is_numeric( $variant['id'] ?? null ) ? (int) $variant['id'] : null, $variants ) ) );

        if ( null === $product || [] === $ids ) {
            return [];
        }

        return $product->variants()
            ->whereKey( $ids )
            ->whereNotNull( 'image_media_id' )
            ->pluck( 'image_media_id', 'id' )
            ->map( static fn ( mixed $id ): int => (int) $id )
            ->all();
    }

    /**
     * Creates or updates one variant.
     *
     * @since 1.0.0
     *
     * @param  ProductService        $service  Service.
     * @param  Product               $product  Product.
     * @param  array<string, mixed>  $variant  State row.
     * @param  array<string, mixed>  $data     Service payload.
     * @param  string                $reason   Stock-change reason.
     *
     * @return ProductVariant
     */
    protected static function writeVariant( ProductService $service, Product $product, array $variant, array $data, string $reason ): ProductVariant
    {
        $existing = isset( $variant['id'] ) ? $product->variants()->whereKey( (int) $variant['id'] )->first() : null;
        $stock    = isset( $variant['stock'] ) && '' !== $variant['stock'] ? (int) $variant['stock'] : 0;

        // Stock needs `inventory.adjust`, which is separate from
        // `product.update`; without it the stock column is left alone.
        if ( ! StockLevels::canAdjust( auth()->user(), $existing ) ) {
            return null === $existing ? $service->createVariant( $product, $data ) : $service->updateVariant( $existing, $data );
        }

        if ( null === $existing ) {
            return $service->createVariant( $product, $data + [ 'inventory' => [ 'track_inventory' => true, 'quantity_on_hand' => $stock ] ] );
        }

        $delta = $stock - (int) ( $variant['stock_loaded'] ?? 0 );

        if ( 0 !== $delta ) {
            $data['stock_adjustment'] = [ 'delta' => $delta, 'reason' => $reason ];
        }

        return $service->updateVariant( $existing, $data );
    }

    /**
     * Sets a variant's unscheduled price per currency (an empty price
     * removes that currency's row; scheduled rows are left alone).
     *
     * @since 1.0.0
     *
     * @param  ProductVariant              $variant     Variant.
     * @param  array<string, mixed>        $prices      Currency => minor units.
     * @param  array<int, string>          $currencies  Enabled currencies.
     *
     * @return void
     */
    protected static function writePrices( ProductVariant $variant, array $prices, array $currencies ): void
    {
        $service = app( ProductService::class );

        foreach ( $currencies as $currency ) {
            $amount = $prices[ $currency ] ?? null;

            if ( null === $amount || '' === $amount ) {
                // The engine has no single-row delete (syncPrices() would
                // recreate every row, scheduled ones included), so the row is
                // removed here, after the same editability check.
                $service->assertEditable( $variant->product );

                ProductPrice::query()
                    ->where( 'priceable_type', $variant->getMorphClass() )
                    ->where( 'priceable_id', $variant->id )
                    ->where( 'currency', $currency )
                    ->whereNull( 'starts_at' )
                    ->whereNull( 'ends_at' )
                    ->delete();
                continue;
            }

            try {
                $service->upsertPrice( $variant, [ 'currency' => $currency, 'price_amount' => (int) $amount ] );
            } catch ( ProductWriteException $exception ) {
                throw ProductWriteException::field( "prices.{$currency}", (string) $exception->errors[0]['code'], (string) $exception->errors[0]['message'] );
            }
        }
    }

    /**
     * A service error on variant `$position`, moved to the matching state
     * path. Errors without a field of their own (options, stock settings)
     * go to the table with the variant's number.
     *
     * @since 1.0.0
     *
     * @param  int                   $position  Variant index.
     * @param  array<string, mixed>  $error     Service error.
     *
     * @return array<string, mixed>
     */
    protected static function variantError( int $position, array $error ): array
    {
        $field = (string) ( $error['field'] ?? '' );

        if ( 'stock_adjustment.reason' === $field ) {
            return [ 'field' => 'stock_reason' ] + $error;
        }

        if ( str_starts_with( $field, 'prices.' ) || in_array( $field, [ 'sku', 'name', 'image_media_id' ], true ) ) {
            return [ 'field' => "variants.{$position}.{$field}" ] + $error;
        }

        return [
            'field'   => 'variants',
            'message' => __( 'Variant :number: :message', [ 'number' => $position + 1, 'message' => (string) ( $error['message'] ?? '' ) ] ),
        ] + $error;
    }

    /**
     * Rule: attribute keys (from key or label) are unique.
     *
     * @since 1.0.0
     *
     * @return Closure
     */
    protected static function distinctKeys(): Closure
    {
        return static function ( string $attribute, mixed $value, Closure $fail ): void {
            $keys = array_map(
                static fn ( mixed $row ): string => Str::slug( (string) ( '' === trim( (string) ( $row['key'] ?? '' ) ) ? ( $row['label'] ?? '' ) : $row['key'] ), '_' ),
                (array) $value,
            );

            if ( count( $keys ) !== count( array_unique( $keys ) ) ) {
                $fail( __( 'Each attribute needs its own key.' ) );
            }
        };
    }

    /**
     * Rule: non-empty variant SKUs are unique within the product.
     *
     * @since 1.0.0
     *
     * @return Closure
     */
    protected static function distinctSkus(): Closure
    {
        return static function ( string $attribute, mixed $value, Closure $fail ): void {
            $skus = array_filter( array_map( static fn ( mixed $row ): string => strtolower( trim( (string) ( $row['sku'] ?? '' ) ) ), (array) $value ) );

            if ( count( $skus ) !== count( array_unique( $skus ) ) ) {
                $fail( __( 'Two variants have the same SKU.' ) );
            }
        };
    }

    /**
     * Whether any saved variant's stock was edited (never, for a user
     * who may not adjust stock: those edits aren't saved).
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $state  State.
     *
     * @return bool
     */
    protected static function stockChanged( array $state ): bool
    {
        if ( ! StockLevels::canAdjust( auth()->user(), null ) ) {
            return false;
        }

        foreach ( (array) ( $state['variants'] ?? [] ) as $variant ) {
            if ( is_array( $variant ) && null !== ( $variant['id'] ?? null ) && is_numeric( $variant['stock'] ?? null ) && (int) $variant['stock'] !== (int) ( $variant['stock_loaded'] ?? 0 ) ) {
                return true;
            }
        }

        return false;
    }
}
