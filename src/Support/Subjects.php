<?php

/**
 * Record types notes and timelines attach to.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use Illuminate\Database\Eloquent\Model;

/**
 * Maps the short subject types in the notes and timeline routes
 * (`order`, `customer`, `product`, `promotion`) to engine models.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class Subjects
{
    /**
     * Subject types and their models.
     *
     * @since 1.0.0
     *
     * @var array<string, class-string<Model>>
     */
    public const TYPES = [
        'order'     => Order::class,
        'customer'  => Customer::class,
        'product'   => Product::class,
        'promotion' => Promotion::class,
    ];

    /**
     * The route pattern matching any subject type.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PATTERN = 'order|customer|product|promotion';

    /**
     * The type of a subject, or null for a model that is none of them.
     *
     * @since 1.0.0
     *
     * @param  Model  $subject  The subject.
     *
     * @return string|null
     */
    public static function typeOf( Model $subject ): ?string
    {
        $type = array_search( $subject::class, self::TYPES, true );

        return is_string( $type ) ? $type : null;
    }

    /**
     * Finds a subject by type and id, or fails with a 404.
     *
     * @since 1.0.0
     *
     * @param  string                          $type     The subject type.
     * @param  int|string                      $id       The id.
     * @param  array<int, class-string<Model>> $allowed  The models the caller accepts.
     *
     * @return Model
     */
    public static function find( string $type, int|string $id, array $allowed ): Model
    {
        $class = self::TYPES[ $type ] ?? null;

        if ( null === $class || ! in_array( $class, $allowed, true ) ) {
            abort( 404 );
        }

        return $class::query()->findOrFail( $id );
    }
}
