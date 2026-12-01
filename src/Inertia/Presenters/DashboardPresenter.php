<?php

/**
 * Dashboard presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Models\InventoryItem;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\Ecommerce\Models\ProductReview;
use ArtisanPackUI\Ecommerce\Models\ProductVariant;
use ArtisanPackUI\Ecommerce\Reports\LowStockReport;
use ArtisanPackUI\Ecommerce\Reports\ReportRange;
use ArtisanPackUI\Ecommerce\Reports\SalesReport;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Queries\InventoryQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminNav;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets;
use ArtisanPackUI\EcommerceAdminInertia\Support\MinorUnits;
use ArtisanPackUI\EcommerceAdminInertia\Support\StockLevels;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard's props (spec §8.2): ported from ecommerce-admin-livewire's
 * `Livewire\Dashboard`.
 *
 * A brand-new store (no products, no orders) gets the welcome props instead
 * of the core widgets; a user whose role sees no widget gets the sections
 * they can open as links. The 30-day sales report runs once and is cached
 * for a minute; a reload for an order broadcast drops the cache first.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class DashboardPresenter
{
    /**
     * How many recent orders are listed.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const RECENT_ORDERS = 10;

    /**
     * How many low-stock items are listed.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const LOW_STOCK_ITEMS = 5;

    /**
     * Each key figure and the ability that shows it.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    public const KPI_ABILITIES = [
        'sales-today'          => 'report.view',
        'sales-30-days'        => 'report.view',
        'awaiting-fulfillment' => 'order.viewAny',
        'low-stock'            => 'inventory.viewAny',
        'pending-reviews'      => 'review.viewAny',
    ];

    /**
     * The broadcasts that change orders.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const ORDER_BROADCASTS = [ AdminBroadcasts::ORDER_STATUS_CHANGED, AdminBroadcasts::PAYMENT_SUCCEEDED ];

    /**
     * The sales report, once per presenter.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null
     */
    private ?array $salesReportResult = null;

    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  Authenticatable|null  $user  The user.
     */
    public function __construct( private readonly ?Authenticatable $user )
    {
    }

    /**
     * The page props. Widget data is lazy, so a broadcast reload can ask for
     * `widgets` alone.
     *
     * @since 1.0.0
     *
     * @param  string|null  $broadcast  The broadcast this request reloads for.
     *
     * @return array<string, mixed>
     */
    public function props( ?string $broadcast = null ): array
    {
        if ( null !== $broadcast && in_array( $broadcast, self::ORDER_BROADCASTS, true ) ) {
            Cache::forget( self::salesReportCacheKey() );
        }

        $kpiKeys  = $this->kpiKeys();
        $widgets  = $this->widgetsFor( $kpiKeys );
        $firstRun = [] !== $widgets && self::storeIsEmpty();

        if ( $firstRun ) {
            $core    = array_column( DashboardWidgets::core(), 'key' );
            $widgets = array_values( array_filter( $widgets, static fn ( array $widget ): bool => ! in_array( $widget['key'], $core, true ) ) );
        }

        $canCreate = $firstRun && Authorization::allows( $this->user, 'product.create' );

        return [
            'today'      => LocalizedDate::format( now( ReportRange::timezone() ), __( 'l, F j, Y' ) ),
            'firstRun'   => $firstRun,
            'createUrl'  => $canCreate ? self::url( 'products.create' ) : null,
            'importUrl'  => $canCreate ? self::url( 'products.import' ) : null,
            'sections'   => [] === $widgets && ! $firstRun ? $this->sections() : [],
            'widgets'    => fn (): array => array_map( fn ( array $widget ): array => $this->widget( $widget, $kpiKeys ), $widgets ),
            'broadcasts' => $this->broadcasts( $kpiKeys, $widgets ),
        ];
    }

    /**
     * Draws the sales sparkline: the same geometry the Livewire admin's SVG
     * is built from, on a 600×120 viewBox.
     *
     * @since 1.0.0
     *
     * @param  array<int, int>  $totals     Daily totals, oldest first.
     * @param  int|null         $bestIndex  The best day's index, if any day sold.
     * @param  string|null      $bestLabel  The best day's label.
     *
     * @return array{width: int, height: int, baseline: int, line: string, area: string, best: array{x: float, y: float, labelX: float, labelY: float, anchor: string, label: string}|null}
     */
    public static function sparkline( array $totals, ?int $bestIndex, ?string $bestLabel ): array
    {
        $width    = 600;
        $height   = 120;
        $baseline = 112;
        $count    = count( $totals );
        $max      = [] === $totals ? 0 : max( $totals );
        $points   = [];

        foreach ( array_values( $totals ) as $index => $total ) {
            $x = $count > 1 ? round( $index / ( $count - 1 ) * $width, 1 ) : 0.0;
            // 8px of headroom keeps the line and the dot inside the plot.
            $y = $max > 0 ? round( $baseline - $total / $max * ( $baseline - 8 ), 1 ) : (float) $baseline;

            $points[] = [ $x, $y ];
        }

        if ( [] === $points ) {
            $points = [ [ 0.0, (float) $baseline ], [ (float) $width, (float) $baseline ] ];
        }

        $line = 'M' . implode( ' L', array_map( static fn ( array $point ): string => $point[0] . ' ' . $point[1], $points ) );
        $last = $points[ array_key_last( $points ) ];
        $best = null;

        if ( null !== $bestIndex && null !== $bestLabel && isset( $points[ $bestIndex ] ) ) {
            [ $bestX, $bestY ] = $points[ $bestIndex ];

            // The label sits on whichever side of the dot has room.
            $before = $bestX > $width / 2;
            $best   = [
                'x'      => (float) $bestX,
                'y'      => (float) $bestY,
                'labelX' => (float) ( $before ? $bestX - 12 : $bestX + 12 ),
                'labelY' => (float) ( $bestY + 4 ),
                'anchor' => $before ? 'end' : 'start',
                'label'  => $bestLabel,
            ];
        }

        return [
            'width'    => $width,
            'height'   => $height,
            'baseline' => $baseline,
            'line'     => $line,
            'area'     => $line . ' L' . $last[0] . ' ' . $baseline . ' L' . $points[0][0] . ' ' . $baseline . ' Z',
            'best'     => $best,
        ];
    }

    /**
     * The cache key of the 30-day sales report.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public static function salesReportCacheKey(): string
    {
        return 'ecommerce-admin-inertia.dashboard.sales.' . ReportRange::timezone() . '.' . StoreCurrencies::base();
    }

    /**
     * One widget as props.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $widget   The normalized widget.
     * @param  array<int, string>    $kpiKeys  The key figures the user may see.
     *
     * @return array{key: string, label: string, component: string, width: string, props: array<string, mixed>}
     */
    private function widget( array $widget, array $kpiKeys ): array
    {
        $props = match ( $widget['key'] ) {
            DashboardWidgets::KPIS          => DashboardWidgets::KPIS === $widget['component'] ? [ 'items' => $this->kpis( $kpiKeys ) ] : null,
            DashboardWidgets::SALES         => DashboardWidgets::SALES === $widget['component'] ? $this->sales() : null,
            DashboardWidgets::LOW_STOCK     => DashboardWidgets::LOW_STOCK === $widget['component'] ? $this->lowStock() : null,
            DashboardWidgets::RECENT_ORDERS => DashboardWidgets::RECENT_ORDERS === $widget['component'] ? $this->recentOrders() : null,
            default                         => null,
        };

        if ( null === $props ) {
            $given = $widget['props'];
            $props = $given instanceof Closure ? (array) $given( $this->user ) : (array) ( $given ?? [] );
        }

        return [
            'key'       => $widget['key'],
            'label'     => $widget['label'],
            'component' => $widget['component'],
            'width'     => $widget['width'],
            'props'     => $props,
        ];
    }

    /**
     * The key figures.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $keys  The figures the user may see.
     *
     * @return array<int, array<string, mixed>>
     */
    private function kpis( array $keys ): array
    {
        // The engine's SummaryReport runs the same 30-day SalesReport the
        // sparkline needs; run it once (cached) and add the three counts.
        $month    = $this->salesReport();
        $today    = $month['series'][ array_key_last( (array) $month['series'] ) ] ?? [ 'total' => 0, 'orders' => 0 ];
        $currency = (string) $month['currency'];
        $totals   = [
            'sales_today'          => (int) $today['total'],
            'orders_today'         => (int) $today['orders'],
            'sales_30_days'        => (int) $month['totals']['total'],
            'orders_30_days'       => (int) $month['totals']['orders'],
            'awaiting_fulfillment' => in_array( 'awaiting-fulfillment', $keys, true ) ? Order::query()->where( 'system_status', 'processing' )->whereIn( 'fulfillment_status', [ 'unfulfilled', 'partial' ] )->count() : 0,
            'low_stock'            => in_array( 'low-stock', $keys, true ) ? LowStockReport::query()->count() : 0,
            'pending_reviews'      => in_array( 'pending-reviews', $keys, true ) ? ProductReview::query()->where( 'status', ProductReview::STATUS_PENDING )->count() : 0,
        ];
        $kpis     = [
            'sales-today' => [
                'label'       => __( 'Sales today' ),
                'value'       => MoneyPresenter::format( $totals['sales_today'], $currency ),
                'description' => trans_choice( ':count order|:count orders', $totals['orders_today'], [ 'count' => $totals['orders_today'] ] ),
                'url'         => self::url( 'reports.show', [ 'report' => 'sales', 'preset' => 'today' ] ),
                'icon'        => 'banknote',
            ],
            'sales-30-days' => [
                'label'       => __( 'Sales, last 30 days' ),
                'value'       => MoneyPresenter::format( $totals['sales_30_days'], $currency ),
                'description' => trans_choice( ':count order|:count orders', $totals['orders_30_days'], [ 'count' => $totals['orders_30_days'] ] ),
                'url'         => self::url( 'reports.show', [ 'report' => 'sales' ] ),
                'icon'        => 'chart-column',
            ],
            'awaiting-fulfillment' => [
                'label'       => __( 'Awaiting fulfillment' ),
                'value'       => (string) $totals['awaiting_fulfillment'],
                'description' => trans_choice( ':count order to ship|:count orders to ship', $totals['awaiting_fulfillment'], [ 'count' => $totals['awaiting_fulfillment'] ] ),
                'url'         => self::url( 'orders.index', [ 'filters' => [ 'awaiting' => '1' ] ] ),
                'icon'        => 'truck',
            ],
            'low-stock' => [
                'label'       => __( 'Low stock' ),
                'value'       => (string) $totals['low_stock'],
                'description' => trans_choice( ':count item at or below its threshold|:count items at or below their threshold', $totals['low_stock'], [ 'count' => $totals['low_stock'] ] ),
                'url'         => self::url( 'inventory.index', [ 'filters' => [ 'stock' => 'reorder' ] ] ),
                'icon'        => 'archive',
            ],
            'pending-reviews' => [
                'label'       => __( 'Reviews to moderate' ),
                'value'       => (string) $totals['pending_reviews'],
                'description' => trans_choice( ':count review awaiting moderation|:count reviews awaiting moderation', $totals['pending_reviews'], [ 'count' => $totals['pending_reviews'] ] ),
                'url'         => self::url( 'reviews.index', [ 'filters' => [ 'status' => ProductReview::STATUS_PENDING ] ] ),
                'icon'        => 'star',
            ],
        ];

        // Only the figure that asks for action today is emphasized, and only while it does.
        return array_map( static function ( string $key ) use ( $kpis, $totals ): array {
            $kpi = $kpis[ $key ];

            return [
                'key'            => $key,
                'emphasis'       => 'awaiting-fulfillment' === $key && $totals['awaiting_fulfillment'] > 0,
                ...$kpi,
                'accessibleName' => __( ':label: :value. :description', [ 'label' => $kpi['label'], 'value' => $kpi['value'], 'description' => $kpi['description'] ] ),
            ];
        }, $keys );
    }

    /**
     * The 30-day sales widget.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    private function sales(): array
    {
        $result    = $this->salesReport();
        $currency  = (string) $result['currency'];
        $series    = array_values( (array) $result['series'] );
        $best      = null;
        $bestIndex = null;

        foreach ( $series as $index => $day ) {
            if ( (int) $day['total'] > 0 && ( null === $best || (int) $day['total'] > (int) $best['total'] ) ) {
                $best      = $day;
                $bestIndex = $index;
            }
        }

        $total      = MoneyPresenter::format( (int) $result['totals']['total'], $currency );
        $bestAmount = null === $best ? null : MoneyPresenter::format( (int) $best['total'], $currency );
        $axisFormat = __( 'M j' );

        return [
            'values'  => array_map( static fn ( array $day ): float => (float) MinorUnits::toMajor( (int) $day['total'], $currency ), $series ),
            'total'   => $total,
            'chart'   => self::sparkline( array_map( static fn ( array $day ): int => (int) $day['total'], $series ), $bestIndex, null === $bestAmount ? null : __( 'Best day · :amount', [ 'amount' => $bestAmount ] ) ),
            'axis'    => [
                'start' => [] === $series ? '' : LocalizedDate::format( (string) $series[0]['start'], $axisFormat ),
                'end'   => [] === $series ? '' : LocalizedDate::format( (string) $series[ array_key_last( $series ) ]['start'], $axisFormat ),
            ],
            'summary' => null === $best
                ? __( 'No sales in the last 30 days.' )
                : __( 'Sales over the last 30 days: :total in total. Best day: :day, with :amount.', [
                    'total'  => $total,
                    'day'    => LocalizedDate::format( (string) $best['start'] ),
                    'amount' => $bestAmount,
                ] ),
            'url'     => self::url( 'reports.show', [ 'report' => 'sales' ] ),
        ];
    }

    /**
     * The lowest-stock widget: tracked items at or below their threshold, lowest first.
     *
     * @since 1.0.0
     *
     * @return array{viewAllUrl: string|null, rows: array<int, array<string, mixed>>}
     */
    private function lowStock(): array
    {
        $query     = LowStockReport::query();
        $available = InventoryQuery::availableSql( $query );
        $canLink   = AdminRoutes::has( 'inventory.index' );

        /** @var Collection<int, InventoryItem> $items */
        $items = $query
            ->select( ( new InventoryItem() )->qualifyColumn( '*' ) )
            ->selectRaw( $available . ' as quantity_available' )
            ->with( [
                'stockable' => static fn ( MorphTo $morph ) => $morph->morphWith( [
                    ProductVariant::class => [ 'product:id,name,type,sku' ],
                ] ),
            ] )
            ->orderByRaw( $available . ' asc' )
            ->orderBy( 'id' )
            ->limit( self::LOW_STOCK_ITEMS )
            ->get();

        $rows = $items->map( static function ( InventoryItem $item ) use ( $canLink ): array {
            $quantity   = (int) $item->getAttribute( 'quantity_available' );
            $threshold  = (int) $item->low_stock_threshold;
            $sku        = StockLevels::sku( $item );
            $outOfStock = $quantity <= 0;
            $level      = $threshold > 0 ? max( 0, min( 100, (int) round( $quantity / $threshold * 10 ) * 10 ) ) : 0;

            return [
                'id'         => (int) $item->getKey(),
                'label'      => StockLevels::label( $item ),
                'sku'        => '' === $sku ? null : $sku,
                'url'        => $canLink && '' !== $sku ? AdminRoutes::url( 'inventory.index', [ 'q' => $sku ] ) : null,
                'available'  => $quantity,
                'threshold'  => $threshold,
                'outOfStock' => $outOfStock,
                'level'      => $level,
                'levelColor' => $outOfStock || $level < 30 ? 'error' : 'warning',
            ];
        } )->values()->all();

        return [
            'viewAllUrl' => self::url( 'inventory.index', [ 'filters' => [ 'stock' => 'reorder' ] ] ),
            'rows'       => $rows,
        ];
    }

    /**
     * The recent-orders widget.
     *
     * @since 1.0.0
     *
     * @return array{viewAllUrl: string|null, caption: string, rows: array<int, array<string, mixed>>}
     */
    private function recentOrders(): array
    {
        $canLink = AdminRoutes::has( 'orders.show' );
        $orders  = Order::query()
            ->with( 'customer' )
            ->whereNotNull( 'placed_at' )
            ->orderByDesc( 'placed_at' )
            ->orderByDesc( 'id' )
            ->limit( self::RECENT_ORDERS )
            ->get();

        $rows = $orders->map( static function ( Order $order ) use ( $canLink ): array {
            $name = trim( ( $order->customer?->first_name ?? '' ) . ' ' . ( $order->customer?->last_name ?? '' ) );

            return [
                'id'                => (int) $order->getKey(),
                'number'            => (string) $order->order_number,
                'url'               => $canLink ? AdminRoutes::url( 'orders.show', [ 'order' => $order->getKey() ] ) : null,
                'placedAt'          => $order->placed_at?->toIso8601String(),
                'placedAtFormatted' => null === $order->placed_at ? null : LocalizedDate::format( $order->placed_at ),
                'customer'          => '' !== $name ? $name : ( '' !== (string) $order->email ? (string) $order->email : null ),
                'status'            => StatusBadgePresenter::present( 'system', (string) $order->system_status ),
                'fulfillment'       => StatusBadgePresenter::present( 'fulfillment', (string) $order->fulfillment_status ),
                'total'             => MoneyPresenter::present( (int) $order->total_amount, (string) $order->total_currency ),
            ];
        } )->values()->all();

        return [
            'viewAllUrl' => self::url( 'orders.index' ),
            'caption'    => __( 'The :count most recent orders, newest first', [ 'count' => count( $rows ) ] ),
            'rows'       => $rows,
        ];
    }

    /**
     * The sections the user can open, for a role that sees no widget.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, label: string, items: array<int, array{key: string, label: string, icon: string, url: string}>}>
     */
    private function sections(): array
    {
        $sections = [];

        foreach ( AdminNav::grouped( $this->user ) as $key => $section ) {
            if ( AdminNav::TOP === $key ) {
                continue;
            }

            $sections[] = [
                'key'   => (string) $key,
                'label' => $section['label'] ?? __( 'Store admin' ),
                'items' => array_map( static fn ( array $item ): array => [
                    'key'   => (string) $item['key'],
                    'label' => (string) $item['label'],
                    'icon'  => NavigationPresenter::item( $item, false )['icon'],
                    'url'   => AdminNav::url( $item ),
                ], $section['items'] ),
            ];
        }

        return $sections;
    }

    /**
     * The broadcasts the dashboard reloads for, and what it announces.
     * Order broadcasts are left out when nothing on screen shows orders.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>                $kpiKeys  The key figures shown.
     * @param  array<int, array<string, mixed>>  $widgets  The widgets shown.
     *
     * @return array<int, array{event: string, only: array<int, string>, announcement: string}>
     */
    private function broadcasts( array $kpiKeys, array $widgets ): array
    {
        if ( ! AdminBroadcasts::enabled( $this->user ) ) {
            return [];
        }

        $keys        = array_column( $widgets, 'key' );
        $showsOrders = [] !== array_intersect( $keys, [ DashboardWidgets::SALES, DashboardWidgets::RECENT_ORDERS ] )
            || ( in_array( DashboardWidgets::KPIS, $keys, true ) && [] !== array_intersect( $kpiKeys, [ 'sales-today', 'sales-30-days', 'awaiting-fulfillment' ] ) );
        $reload      = [ 'widgets', 'ecommerceAdmin' ];
        $broadcasts  = [];

        if ( $showsOrders ) {
            foreach ( self::ORDER_BROADCASTS as $event ) {
                $broadcasts[] = AdminBroadcasts::reload( $event, $reload, __( 'Orders changed. The dashboard has been updated.' ) );
            }
        }

        $broadcasts[] = AdminBroadcasts::reload( AdminBroadcasts::STOCK_CHANGED, $reload, __( 'Stock changed. The dashboard has been updated.' ) );
        $broadcasts[] = AdminBroadcasts::reload( AdminBroadcasts::REVIEW_SUBMITTED, $reload, __( 'A review was submitted. The dashboard has been updated.' ) );

        return $broadcasts;
    }

    /**
     * Runs the 30-day sales report once, cached for a minute.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    private function salesReport(): array
    {
        if ( null !== $this->salesReportResult ) {
            return $this->salesReportResult;
        }

        return $this->salesReportResult = (array) Cache::remember( self::salesReportCacheKey(), 60, static fn (): array => app( SalesReport::class )->run( ReportRange::lastDays( 30 ) ) );
    }

    /**
     * The key figures the user may see.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function kpiKeys(): array
    {
        $user = $this->user;

        return array_keys( array_filter( self::KPI_ABILITIES, static fn ( string $ability ): bool => Authorization::allows( $user, $ability ) ) );
    }

    /**
     * The widgets to show: the visible ones, without the key figures when
     * the user may see none.
     *
     * @since 1.0.0
     *
     * @param  array<int, string>  $kpiKeys  The key figures the user may see.
     *
     * @return array<int, array<string, mixed>>
     */
    private function widgetsFor( array $kpiKeys ): array
    {
        return array_values( array_filter(
            DashboardWidgets::visible( $this->user ),
            static fn ( array $widget ): bool => DashboardWidgets::KPIS !== $widget['key'] || [] !== $kpiKeys,
        ) );
    }

    /**
     * Whether the store has neither products nor orders.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private static function storeIsEmpty(): bool
    {
        return ! Product::query()->exists() && ! Order::query()->exists();
    }

    /**
     * An admin URL, or null when the screen has not shipped.
     *
     * @since 1.0.0
     *
     * @param  string                $route       The route name after the prefix.
     * @param  array<string, mixed>  $parameters  The route parameters.
     *
     * @return string|null
     */
    private static function url( string $route, array $parameters = [] ): ?string
    {
        return AdminRoutes::has( $route ) ? AdminRoutes::url( $route, $parameters ) : null;
    }
}
