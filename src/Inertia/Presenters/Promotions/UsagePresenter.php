<?php

/**
 * Promotion usage panel props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Promotions;

use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\Ecommerce\Models\Promotion;
use ArtisanPackUI\Ecommerce\Models\PromotionUsage;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Every order a promotion discounted (ecommerce-admin-livewire's
 * `Promotions\UsagePanel`): order, customer, amount discounted and date,
 * newest first, with the total discounted per currency.
 *
 * Orders link only for users who may view orders; customer names and links
 * are sent only to users who may view customers (anyone else reads
 * "Customer"). A row whose order was deleted has `order: null`; a guest's has
 * `customer: null`.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class UsagePresenter
{
    /**
     * Rows per page.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const PER_PAGE = 20;

    /**
     * The usage prop (typed as `PromotionUsageProps` in `-core`).
     *
     * @since 1.0.0
     *
     * @param  Promotion             $promotion  The promotion.
     * @param  Authenticatable|null  $user       The current user.
     * @param  int                   $page       The page.
     *
     * @return array<string, mixed>
     */
    public static function present( Promotion $promotion, ?Authenticatable $user, int $page = 1 ): array
    {
        $linkOrders    = AdminRoutes::has( 'orders.show' ) && Authorization::allows( $user, 'order.view' );
        $canSeeNames   = Authorization::allows( $user, 'customer.view' );
        $linkCustomers = $canSeeNames && AdminRoutes::has( 'customers.show' );

        $usages = PromotionUsage::query()
            ->where( 'promotion_id', $promotion->id )
            ->with( [ 'order:id,order_number,email', 'customer:id,first_name,last_name,email' ] )
            ->orderByDesc( 'created_at' )
            ->orderByDesc( 'id' )
            ->paginate( self::PER_PAGE, [ '*' ], 'usage-page', $page )
            ->withQueryString();

        $totals = PromotionUsage::query()
            ->where( 'promotion_id', $promotion->id )
            ->selectRaw( 'currency, SUM(amount_discounted) AS discounted, COUNT(*) AS uses' )
            ->groupBy( 'currency' )
            ->orderBy( 'currency' )
            ->get();

        return [
            'totals'     => $totals->map( static fn ( PromotionUsage $total ): array => [
                'currency'    => (string) $total->currency,
                'discounted'  => MoneyPresenter::present( (int) $total->getAttribute( 'discounted' ), (string) $total->currency ),
                'uses'        => (int) $total->getAttribute( 'uses' ),
                'description' => trans_choice( 'Discounted on :count order in :currency|Discounted on :count orders in :currency', (int) $total->getAttribute( 'uses' ), [ 'count' => (int) $total->getAttribute( 'uses' ), 'currency' => $total->currency ] ),
            ] )->values()->all(),
            'rows'       => array_map( static fn ( PromotionUsage $usage ): array => [
                'id'         => (int) $usage->id,
                'order'      => null === $usage->order ? null : [
                    'number' => '#' . $usage->order->order_number,
                    'url'    => $linkOrders ? AdminRoutes::url( 'orders.show', [ 'order' => $usage->order_id ] ) : null,
                ],
                'customer'   => self::customer( $usage->customer, $canSeeNames, $linkCustomers ),
                'discounted' => MoneyPresenter::present( -1 * (int) $usage->amount_discounted, (string) $usage->currency, null, true ),
                'date'       => null === $usage->created_at ? null : [ 'iso' => $usage->created_at->toIso8601String(), 'label' => LocalizedDate::format( $usage->created_at ) ],
            ], $usages->items() ),
            'pagination' => [
                'currentPage' => $usages->currentPage(),
                'lastPage'    => $usages->lastPage(),
                'perPage'     => $usages->perPage(),
                'total'       => $usages->total(),
                'from'        => $usages->firstItem(),
                'to'          => $usages->lastItem(),
                'prevUrl'     => $usages->previousPageUrl(),
                'nextUrl'     => $usages->nextPageUrl(),
            ],
        ];
    }

    /**
     * A usage row's customer: null for a guest; "Customer" with no link for
     * users who may not view customers.
     *
     * @since 1.0.0
     *
     * @param  Customer|null  $customer     The customer.
     * @param  bool           $canSeeNames  Whether the user may view customers.
     * @param  bool           $link         Whether to link the customer.
     *
     * @return array{label: string, url: string|null, hidden: bool}|null
     */
    private static function customer( ?Customer $customer, bool $canSeeNames, bool $link ): ?array
    {
        if ( null === $customer ) {
            return null;
        }

        if ( ! $canSeeNames ) {
            return [ 'label' => __( 'Customer' ), 'url' => null, 'hidden' => true ];
        }

        $name = trim( ( $customer->first_name ?? '' ) . ' ' . ( $customer->last_name ?? '' ) );

        return [
            'label'  => '' === $name ? (string) $customer->email : $name,
            'url'    => $link ? AdminRoutes::url( 'customers.show', [ 'customer' => $customer->id ] ) : null,
            'hidden' => false,
        ];
    }
}
