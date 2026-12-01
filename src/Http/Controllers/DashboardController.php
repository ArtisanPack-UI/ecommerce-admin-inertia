<?php

/**
 * Dashboard controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\DashboardPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders the dashboard (`EcommerceAdmin/Dashboard`).
 *
 * The access middleware already admits only users who can open an admin
 * screen; each widget is shown or hidden by its own ability.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class DashboardController extends Controller
{
    /**
     * The dashboard.
     *
     * A reload for an order broadcast (named in the `X-Ecommerce-Admin-Broadcast`
     * header) drops the cached sales report first, so the update it
     * announces is real.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function show( Request $request ): Response
    {
        $presenter = new DashboardPresenter( $request->user() );

        return Inertia::render( Pages::DASHBOARD, $presenter->props( AdminBroadcasts::fromRequest( $request ) ) );
    }
}
