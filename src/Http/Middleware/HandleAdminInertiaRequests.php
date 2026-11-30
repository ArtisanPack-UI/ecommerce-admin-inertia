<?php

/**
 * Inertia request handling for the admin routes.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Middleware;

use ArtisanPackUI\EcommerceAdminInertia\Support\SharedProps;
use Illuminate\Http\Request;
use Inertia\Middleware;

/**
 * Renders admin pages into the admin's root view and shares the props every
 * admin page reads, under the `ecommerceAdmin` key.
 *
 * Registered as `ecommerce-admin.inertia` and added last to the admin route
 * group, so it runs after any Inertia middleware the host has in its `web`
 * group: the admin's root view wins, and the host's own shared props are
 * kept.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class HandleAdminInertiaRequests extends Middleware
{
    /**
     * The middleware alias.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ALIAS = 'ecommerce-admin.inertia';

    /**
     * The root view admin pages render into (`inertia.root_view`).
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return string The view name.
     */
    public function rootView( Request $request ): string
    {
        $view = config( 'artisanpack.ecommerce-admin-inertia.inertia.root_view' );

        return is_string( $view ) && '' !== $view ? $view : 'ecommerce-admin-inertia::app';
    }

    /**
     * The props shared with every admin page.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return array<string, mixed>
     */
    public function share( Request $request ): array
    {
        return [
            ...parent::share( $request ),
            SharedProps::KEY => static fn (): array => SharedProps::resolve( $request ),
        ];
    }
}
