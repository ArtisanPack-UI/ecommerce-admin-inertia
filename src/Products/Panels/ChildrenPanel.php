<?php

/**
 * Grouped / bundled product panel.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Products\Panels;

use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductChild;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Services\ProductService;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\Rule;

/**
 * The `grouped` and `bundled` type panel (spec §7.2): the products the
 * parent is made of, in order, each with a quantity and optionally one
 * variant.
 *
 * Rows are stored through `ProductService::syncChildren()` in the engine's
 * `product_children` table (engine spec §3.10a). The engine refuses a
 * product that contains itself or a product that already contains it
 * (directly or deeper), so the structure never loops; the panel also checks
 * self-reference and duplicates before saving.
 *
 * The client picks each row's product with the `product` picker and loads
 * its variants from the `products.variants` JSON route (`variantsUrl`, with
 * `{product}` replaced by the product id).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class ChildrenPanel extends ProductTypePanel
{
    /**
     * Most members per product.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_CHILDREN = 100;

    /**
     * @since 1.0.0
     *
     * @return string
     */
    public static function label(): string
    {
        return __( 'Products included' );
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
        return [
            'children' => null === $product ? [] : ProductChild::query()
                ->where( 'parent_product_id', $product->id )
                ->orderBy( 'position' )
                ->orderBy( 'id' )
                ->get()
                ->map( static fn ( ProductChild $child ): array => [
                    'uid'        => 'c' . $child->id,
                    'product_id' => (int) $child->child_product_id,
                    'variant_id' => null === $child->child_variant_id ? '' : (string) $child->child_variant_id,
                    'quantity'   => (int) $child->quantity,
                ] )
                ->all(),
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
            'children'              => [ 'array', 'max:' . self::MAX_CHILDREN, self::distinctChildren() ],
            'children.*.product_id' => [ 'required', 'integer', Rule::exists( Product::class, 'id' ), self::notSelf( $product ) ],
            'children.*.variant_id' => [ 'nullable', 'integer', Rule::exists( ProductVariant::class, 'id' ) ],
            'children.*.quantity'   => [ 'required', 'integer', 'min:1', 'max:1000' ],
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
            'children.*.product_id' => __( 'product' ),
            'children.*.variant_id' => __( 'variant' ),
            'children.*.quantity'   => __( 'quantity' ),
        ];
    }

    /**
     * @since 1.0.0
     *
     * @param  Product               $product  Saved product.
     * @param  array<string, mixed>  $state    Validated state.
     *
     * @return void
     */
    public static function save( Product $product, array $state ): void
    {
        app( ProductService::class )->syncChildren( $product, array_map( static fn ( array $row ): array => [
            'product_id' => (int) $row['product_id'],
            'variant_id' => isset( $row['variant_id'] ) && '' !== $row['variant_id'] ? (int) $row['variant_id'] : null,
            'quantity'   => (int) $row['quantity'],
        ], array_values( (array) ( $state['children'] ?? [] ) ) ) );
    }

    /**
     * The panel's props: the product picker, each picked product's variants
     * (keyed by product id), and where to load another product's variants.
     *
     * @since 1.0.0
     *
     * @param  Product|null          $product  The product, or null when creating.
     * @param  Authenticatable|null  $user     The current user.
     * @param  array<string, mixed>  $state    The panel state the page sends.
     *
     * @return array{picker: array<string, mixed>, variantOptions: object, variantsUrl: string|null, maxChildren: int}
     */
    public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
    {
        $productIds = array_values( array_unique( array_filter( array_map(
            static fn ( mixed $row ): int => is_array( $row ) && is_numeric( $row['product_id'] ?? null ) ? (int) $row['product_id'] : 0,
            (array) ( $state['children'] ?? [] ),
        ) ) ) );

        return [
            'picker'         => Pickers::field( 'product', $productIds, null === $product ? [] : [ (int) $product->getKey() ] ),
            'variantOptions' => (object) self::variantOptions( $productIds ),
            'variantsUrl'    => AdminRoutes::has( 'products.variants' ) ? str_replace( '0000000000', '{product}', AdminRoutes::url( 'products.variants', [ 'product' => '0000000000' ] ) ) : null,
            'maxChildren'    => self::MAX_CHILDREN,
        ];
    }

    /**
     * The variants of some products, as select options keyed by product id.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $productIds  The product ids.
     *
     * @return array<string, array<int, array{value: string, label: string}>>
     */
    public static function variantOptions( array $productIds ): array
    {
        if ( [] === $productIds ) {
            return [];
        }

        $options = [];

        foreach ( ProductVariant::query()->whereIn( 'product_id', $productIds )->orderBy( 'position' )->orderBy( 'id' )->get( [ 'id', 'product_id', 'name', 'sku' ] ) as $variant ) {
            $options[ (string) $variant->product_id ][] = [
                'value' => (string) $variant->id,
                'label' => (string) ( $variant->name ?: $variant->sku ?: __( 'Variant #:id', [ 'id' => $variant->id ] ) ),
            ];
        }

        return $options;
    }

    /**
     * Rule: the same product and variant appear once.
     *
     * @since 1.0.0
     *
     * @return Closure
     */
    protected static function distinctChildren(): Closure
    {
        return static function ( string $attribute, mixed $value, Closure $fail ): void {
            $keys = array_map( static fn ( mixed $row ): string => (int) ( $row['product_id'] ?? 0 ) . ':' . (string) ( $row['variant_id'] ?? '' ), (array) $value );

            if ( count( $keys ) !== count( array_unique( $keys ) ) ) {
                $fail( __( 'A product is listed twice.' ) );
            }
        };
    }

    /**
     * Rule: a product can't contain itself.
     *
     * @since 1.0.0
     *
     * @param  Product|null  $product  Product being edited.
     *
     * @return Closure
     */
    protected static function notSelf( ?Product $product ): Closure
    {
        return static function ( string $attribute, mixed $value, Closure $fail ) use ( $product ): void {
            if ( null !== $product && (int) $value === (int) $product->id ) {
                $fail( __( 'A product can\'t contain itself.' ) );
            }
        };
    }
}
