<?php

/**
 * Props shared with every admin page.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Support;

use Illuminate\Http\Request;

/**
 * Builds the `ecommerceAdmin` shared prop (typed as `EcommerceAdminSharedProps`
 * in `@artisanpack-ui/ecommerce-admin-core`).
 *
 * Feature areas add their keys here (the navigation, the command palette,
 * real-time settings); satellites and hosts add theirs with the
 * `ap.ecommerceAdminInertia.sharedProps` filter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class SharedProps
{
    /**
     * The shared prop's key.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'ecommerceAdmin';

    /**
     * The filter that can change the shared props.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FILTER = 'ap.ecommerceAdminInertia.sharedProps';

    /**
     * The shared props for a request.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return array<string, mixed>
     */
    public static function resolve( Request $request ): array
    {
        $locale = app()->getLocale();

        $props = [
            'locale'    => $locale,
            'direction' => Translations::direction( $locale ),
            'routes'    => [
                'namePrefix' => AdminRoutes::prefix(),
                'base'       => AdminRoutes::has( 'dashboard' ) ? AdminRoutes::url( 'dashboard' ) : url( AdminRoutes::pathPrefix() ),
            ],
            'toasts'    => Toasts::pull(),
        ];

        /**
         * Filters the props shared with every admin page under `ecommerceAdmin`.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.sharedProps
         *
         * @param  array<string, mixed>  $props    The shared props.
         * @param  Request               $request  The request.
         *
         * @return array<string, mixed>
         */
        return (array) applyFilters( self::FILTER, $props, $request );
    }
}
