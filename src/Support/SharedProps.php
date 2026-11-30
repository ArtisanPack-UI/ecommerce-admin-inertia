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

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NavigationPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use Illuminate\Http\Request;

/**
 * Builds the `ecommerceAdmin` shared prop (typed as `EcommerceAdminSharedProps`
 * in `@artisanpack-ui/ecommerce-admin-core`).
 *
 * Besides the locale, routes and toasts it carries what the layout draws:
 * the store name, the sidebar navigation ({@see NavigationPresenter}), the
 * command palette ({@see AdminSpotlight::props()}) and the real-time
 * settings ({@see AdminBroadcasts::props()}). Feature areas add their keys
 * here; satellites and hosts add theirs with the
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
        $user   = $request->user();

        $props = [
            'locale'    => $locale,
            'direction' => Translations::direction( $locale ),
            'routes'    => [
                'namePrefix' => AdminRoutes::prefix(),
                'base'       => AdminRoutes::has( 'dashboard' ) ? AdminRoutes::url( 'dashboard' ) : url( AdminRoutes::pathPrefix() ),
            ],
            'toasts'    => Toasts::pull(),
            'store'     => [
                'name' => (string) config( 'app.name' ),
                'url'  => AdminRoutes::has( 'dashboard' ) ? AdminRoutes::url( 'dashboard' ) : null,
            ],
            'nav'       => [
                'url'      => AdminRoutes::has( 'nav' ) ? AdminRoutes::url( 'nav', [], false ) : null,
                'sections' => NavigationPresenter::sections( $user ),
            ],
            'spotlight' => AdminSpotlight::props( $user ),
            'realtime'  => AdminBroadcasts::props( $user ),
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
