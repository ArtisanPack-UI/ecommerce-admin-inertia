<?php

/**
 * Navigation controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NavigationPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminNav;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The sidebar navigation with fresh badge counts, as JSON.
 *
 * The counts in the `ecommerceAdmin.nav` shared prop are cached for a
 * minute ({@see NavBadges::TTL}). The React and Vue layouts call this route
 * where the Livewire admin dispatched `ecommerce-admin-nav-refresh`: after a
 * broadcast, or after an action that changes a count elsewhere on the page.
 * It drops the cached counts and answers `{ sections }`, typed as
 * `AdminNavSection[]` in `@artisanpack-ui/ecommerce-admin-core`. The active
 * entry is the one for the page given in `?url=`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class NavigationController extends Controller
{
    /**
     * The navigation sections, with fresh counts.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return JsonResponse
     */
    public function index( Request $request ): JsonResponse
    {
        NavBadges::flush();
        AdminNav::flush();

        $url = $request->query( 'url' );

        return new JsonResponse( [
            'sections' => NavigationPresenter::sections( $request->user(), is_string( $url ) && '' !== $url ? $url : null ),
        ] );
    }
}
