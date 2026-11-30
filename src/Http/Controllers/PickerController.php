<?php

/**
 * Picker search controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Searches a picker source as the user types (`GET pickers/{type}`).
 *
 * Query: `search`, `selected[]` (ids to keep labelled, at most
 * `PickerSource::MAX_IDS`) and `exclude[]`. Answers `{ options }`, or 403 for
 * an unknown type or a user who may not read the source.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class PickerController extends Controller
{
    /**
     * The search results.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $type     The source type.
     *
     * @return JsonResponse
     */
    public function search( Request $request, string $type ): JsonResponse
    {
        $user = $request->user();

        if ( ! app( PickerSourceRegistry::class )->has( $type ) || null === Pickers::source( $type, $user ) ) {
            abort( 403, __( 'You are not allowed to do that.' ) );
        }

        $search   = $request->query( 'search' );
        $selected = $request->query( 'selected' );
        $excluded = $request->query( 'exclude' );

        return new JsonResponse( [
            'options' => Pickers::options(
                $type,
                is_string( $search ) ? $search : '',
                is_array( $selected ) ? $selected : [],
                is_array( $excluded ) ? $excluded : [],
                $user,
            ),
        ] );
    }
}
