<?php

/**
 * Customer orders tab presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Customers;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

/**
 * The customer page's Orders tab (ecommerce-admin-livewire's
 * `Customers\OrdersTab`): the customer's orders, newest first, ten per page,
 * in the Orders list's cells.
 *
 * It pages on its own through the `orders_page` query parameter, without
 * search, filters or selection. The list needs `order.viewAny` on top of
 * seeing the customer; without it `canList` is false and `orders` empty, so
 * the tab says so instead of showing an empty table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class OrdersTabPresenter
{
    /**
     * Orders per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 10;

    /**
     * The query parameter the tab pages with.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const PAGE_NAME = 'orders_page';

    /**
     * The tab's props, or null for a user who may not view the customer.
     *
     * @since 1.0.0
     *
     * @param  Customer              $customer  The customer.
     * @param  Authenticatable|null  $user      The current user.
     *
     * @return array<string, mixed>|null
     */
    public static function present( Customer $customer, ?Authenticatable $user ): ?array
    {
        if ( ! Gate::forUser( $user )->allows( 'view', $customer ) ) {
            return null;
        }

        $canList = Authorization::allows( $user, 'order.viewAny' );

        if ( ! $canList ) {
            return [ 'canList' => false, 'orders' => [], 'pagination' => null ];
        }

        $orders = Order::query()
            ->where( 'customer_id', $customer->id )
            ->withCount( 'items' )
            ->orderByDesc( 'placed_at' )
            ->orderByDesc( 'id' )
            ->paginate( self::PER_PAGE, [ '*' ], self::PAGE_NAME )
            ->withQueryString();

        $showUrl = AdminRoutes::has( 'orders.show' );

        return [
            'canList'    => true,
            'orders'     => array_map( static fn ( Order $order ): array => [
                'id'          => (int) $order->id,
                'number'      => (string) $order->order_number,
                'url'         => $showUrl ? AdminRoutes::url( 'orders.show', [ 'order' => $order->id ] ) : null,
                'placed'      => CustomerPresenter::date( $order->placed_at ),
                'status'      => StatusBadgePresenter::present( 'system', (string) $order->system_status ),
                'payment'     => StatusBadgePresenter::present( 'payment', (string) $order->payment_status ),
                'fulfillment' => StatusBadgePresenter::present( 'fulfillment', (string) $order->fulfillment_status ),
                'items'       => (int) $order->items_count,
                'total'       => MoneyPresenter::present( (int) $order->total_amount, (string) $order->currency ),
            ], $orders->items() ),
            'pagination' => [
                'currentPage' => $orders->currentPage(),
                'lastPage'    => $orders->lastPage(),
                'perPage'     => $orders->perPage(),
                'total'       => $orders->total(),
                'from'        => $orders->firstItem(),
                'to'          => $orders->lastItem(),
                'prevUrl'     => $orders->previousPageUrl(),
                'nextUrl'     => $orders->nextPageUrl(),
            ],
        ];
    }
}
