<?php

declare( strict_types=1 );

namespace Tests\Fixtures\Http;

use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Tests\Fixtures\Tables\UsersTable;

/**
 * A list screen over the fixture users, for the table tests.
 */
class UsersTableController extends Controller
{
    use HandlesResourceTable;

    public function index( Request $request ): Response
    {
        $table = $this->resourceTable( $request );
        $table->authorize();

        return Inertia::render( 'EcommerceAdmin/TestUsers', [ 'table' => $table->props( TableState::fromRequest( $request ) ) ] );
    }

    protected function resourceTable( Request $request ): ResourceTable
    {
        return new UsersTable();
    }
}
