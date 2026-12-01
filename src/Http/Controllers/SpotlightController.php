<?php

/**
 * Command palette controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * The command palette's search (spec §8.1), as JSON.
 *
 * It sits behind the full admin middleware stack (2FA, verified, password
 * confirmation, ...) and answers `?search=` with result groups,
 * `[{ id, label, items: [{ name, description, link, icon }] }]`. The
 * actions group is left out when the palette already has it from the
 * `ecommerceAdmin.spotlight.actions` shared prop and filters it in the
 * browser, as the Livewire palette does.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class SpotlightController extends Controller
{
    /**
     * The result groups for a search.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return JsonResponse
     */
    public function search( Request $request ): JsonResponse
    {
        $user   = $request->user();
        $search = $request->query( 'search' );

        if ( ! AdminSpotlight::enabled() || ! $user instanceof Authenticatable || ! is_string( $search ) ) {
            return new JsonResponse( [] );
        }

        $except = null === AdminSpotlight::actionsProvider( $user ) ? [] : [ 'actions' ];

        return new JsonResponse( AdminSpotlight::groups( $search, $user, $except ) );
    }
}
