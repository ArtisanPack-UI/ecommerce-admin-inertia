<?php

/**
 * Resource table routes for a screen controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns;

use ArtisanPackUI\EcommerceAdminInertia\Http\Requests\BulkActionRequest;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The bulk-action and export actions of a list screen's controller.
 *
 * The controller names its {@see ResourceTable} in `resourceTable()` and
 * routes `POST {area}/bulk` to `bulk()` and `GET {area}/export` to
 * `export()` ({@see \ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes}).
 * A bulk action sends the user back to the list with its toast; a download
 * (the "Export selection" action) is returned as the response, so the client
 * posts that one outside Inertia.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
trait HandlesResourceTable
{
    /**
     * Runs a bulk action on the selected (or every matching) row.
     *
     * @since 1.0.0
     *
     * @param  BulkActionRequest  $request  The request.
     *
     * @return Response
     */
    public function bulk( BulkActionRequest $request ): Response
    {
        $table    = $this->resourceTable( $request );
        $selected = $request->input( 'selected', [] );
        $token    = $request->input( 'token' );

        $result = $table->runBulkAction(
            (string) $request->input( 'action' ),
            TableState::fromRequest( $request ),
            is_array( $selected ) ? $selected : [],
            $request->boolean( 'all_matching' ),
            is_string( $token ) ? $token : null,
        );

        return $result ?? back( 303 );
    }

    /**
     * Downloads the filtered table as CSV.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function export( Request $request ): Response
    {
        $table = $this->resourceTable( $request );
        $table->authorize();

        return $table->export( $table->filteredQuery( TableState::fromRequest( $request ) ) );
    }

    /**
     * The screen's table.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    abstract protected function resourceTable( Request $request ): ResourceTable;
}
