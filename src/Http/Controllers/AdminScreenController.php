<?php

/**
 * Admin screen controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the admin's Inertia pages.
 *
 * Every admin route is a controller action, so the routes survive
 * `route:cache`. Each action renders a stack-neutral page name from
 * {@see Pages} with props typed in `@artisanpack-ui/ecommerce-admin-core`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class AdminScreenController extends Controller
{
    /**
     * The dashboard.
     *
     * @since 1.0.0
     *
     * @return Response
     */
    public function dashboard(): Response
    {
        return Inertia::render( Pages::DASHBOARD );
    }
}
