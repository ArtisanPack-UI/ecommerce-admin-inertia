<?php

/**
 * Admin route names.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use Illuminate\Support\Facades\Route;

/**
 * Builds the admin's route names from `admin.route_name_prefix`.
 *
 * The prefix defaults to `artisanpack.ecommerce.admin.`, the names
 * ecommerce-admin-livewire uses. Package code names its routes through
 * this class so an app running both admins side by side can give this one
 * another prefix.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class AdminRoutes
{
    /**
     * The default route-name prefix, shared with ecommerce-admin-livewire.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_PREFIX = 'artisanpack.ecommerce.admin.';

    /**
     * The configured route-name prefix, always ending in a dot.
     *
     * @since 1.0.0
     *
     * @return string The prefix, for example `artisanpack.ecommerce.admin.`.
     */
    public static function prefix(): string
    {
        $prefix = config( 'artisanpack.ecommerce-admin-inertia.admin.route_name_prefix', self::DEFAULT_PREFIX );
        $prefix = is_string( $prefix ) ? trim( $prefix ) : '';

        if ( '' === $prefix ) {
            return self::DEFAULT_PREFIX;
        }

        return rtrim( $prefix, '.' ) . '.';
    }

    /**
     * The full name of an admin route.
     *
     * @since 1.0.0
     *
     * @param  string  $name  The name after the prefix, for example `orders.index`.
     *
     * @return string The full route name.
     */
    public static function name( string $name ): string
    {
        return self::prefix() . $name;
    }

    /**
     * Whether an admin route is registered.
     *
     * @since 1.0.0
     *
     * @param  string  $name  The name after the prefix.
     *
     * @return bool
     */
    public static function has( string $name ): bool
    {
        return Route::has( self::name( $name ) );
    }

    /**
     * The URL of an admin route.
     *
     * @since 1.0.0
     *
     * @param  string                $name        The name after the prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     * @param  bool                  $absolute    Whether to return an absolute URL.
     *
     * @return string The URL.
     */
    public static function url( string $name, array $parameters = [], bool $absolute = true ): string
    {
        return route( self::name( $name ), $parameters, $absolute );
    }

    /**
     * The URI prefix every admin path sits under.
     *
     * @since 1.0.0
     *
     * @return string The prefix without surrounding slashes, for example `ecommerce-admin`.
     */
    public static function pathPrefix(): string
    {
        return trim( (string) config( 'artisanpack.ecommerce-admin-inertia.admin.route_prefix', 'ecommerce-admin' ), '/' );
    }
}
