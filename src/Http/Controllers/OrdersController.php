<?php

/**
 * Orders list and detail controller.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Http\Controllers;

use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\AuthorizesEcommerce;
use ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders\OrderPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use ArtisanPackUI\EcommerceAdminInertia\Tables\OrdersTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;
use ArtisanPackUI\EcommerceAdminInertia\Tables\TableState;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The orders list (`EcommerceAdmin/Orders/Index`) and an order's page
 * (`EcommerceAdmin/Orders/Show`).
 *
 * The list's "new orders" notice: the page loads with `newOrders.latestOrderId`;
 * on an order broadcast the client reloads `newOrders` with
 * `since=<that id>`, and gets how many orders after it match the search and
 * filters. "Show new orders" visits the list with `highlight_after` and
 * `highlight_up_to` (and the sort reset), which marks those rows new.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrdersController extends Controller
{
    use AuthorizesEcommerce;
    use HandlesResourceTable;

    /**
     * The orders list.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return Response
     */
    public function index( Request $request ): Response
    {
        $this->authorizeEcommerce( 'viewAny', Order::class );

        $table  = $this->resourceTable( $request );
        $state  = TableState::fromRequest( $request );
        $latest = (int) Order::query()->max( 'id' );
        $since  = $request->input( 'since' );
        $since  = is_numeric( $since ) ? max( 0, (int) $since ) : $latest;

        return Inertia::render( Pages::ORDERS_INDEX, [
            'table'         => $table->props( $state ),
            'bulkSubstatus' => fn (): array => $table->bulkSubstatusProps( $state ),
            'newOrders'     => fn (): array => [
                'latestOrderId' => $latest,
                'since'         => $since,
                'count'         => $table->matchingBetween( $state, $since, $latest ),
            ],
            'broadcasts'    => AdminBroadcasts::enabled( $request->user() )
                ? array_map(
                    static fn ( string $event ): array => AdminBroadcasts::reload( $event, [ 'newOrders' ], '' ),
                    OrderPresenter::ORDER_BROADCASTS,
                )
                : [],
        ] );
    }

    /**
     * An order's page.
     *
     * A missing order is a 404 only for users who may list orders; anyone
     * else gets a 403, so ids can't be probed.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     * @param  string   $order    The order id.
     *
     * @return Response
     */
    public function show( Request $request, string $order ): Response
    {
        $model = OrderPresenter::find( (int) $order );

        if ( null === $model ) {
            $this->authorizeEcommerce( 'viewAny', Order::class );

            abort( 404 );
        }

        $this->authorizeEcommerce( 'view', $model );

        return Inertia::render( Pages::ORDERS_SHOW, ( new OrderPresenter( $model, $request->user() ) )->props() );
    }

    /**
     * The orders table, marking the rows the "Show new orders" link asked for.
     *
     * @since 1.0.0
     *
     * @param  Request  $request  The request.
     *
     * @return ResourceTable
     */
    protected function resourceTable( Request $request ): ResourceTable
    {
        $after = $request->input( 'highlight_after' );
        $upTo  = $request->input( 'highlight_up_to' );

        return new OrdersTable(
            is_numeric( $after ) ? (int) $after : null,
            is_numeric( $upTo ) ? (int) $upTo : null,
        );
    }
}
