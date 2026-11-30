<?php

/**
 * Order detail page props.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders;

use ArtisanPackUI\Ecommerce\Models\DigitalDownload;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\KanbanColumn;
use ArtisanPackUI\Ecommerce\Models\LicenseKey;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderBoardAssignment;
use ArtisanPackUI\Ecommerce\Models\OrderItem;
use ArtisanPackUI\Ecommerce\Models\PromotionUsage;
use ArtisanPackUI\Ecommerce\Registries\PaymentGatewayRegistry;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\Ecommerce\Support\TaxLabel;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\AddressPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\NotesPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\TimelinePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminBroadcasts;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\KanbanBoards;
use ArtisanPackUI\EcommerceAdminInertia\Support\MinorUnits;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Builds the order detail page's props (ecommerce-admin-livewire's
 * `Orders\Show`).
 *
 * The side column holds the status panel, customer, addresses, payment,
 * boards and the side panels; the main column the items, totals, digital
 * deliveries, the main panels, notes and the timeline. Panels come from
 * {@see OrderPanelRegistry}.
 *
 * After a write the page reloads the props in {@see self::RELOAD} (a
 * redirect back reloads them all). The list includes the shared
 * `ecommerceAdmin` prop, so the write's toast and the fresh nav badges come
 * back with a partial reload. `version` changes whenever the order does, so
 * an order broadcast reloads only `version` and the page shows the "changed
 * elsewhere" banner when it moved.
 *
 * The timeline keeps the filter and length the user chose across reloads:
 * they are read from the `timeline_filter` and `timeline_limit` query
 * parameters, which the page keeps in its URL.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class OrderPresenter
{
    /**
     * The props a panel write reloads.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const RELOAD = [ 'order', 'version', 'boards', 'statusPanel', 'panels', 'notes', 'timeline', 'ecommerceAdmin' ];

    /**
     * The broadcasts that change orders.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const ORDER_BROADCASTS = [ AdminBroadcasts::ORDER_STATUS_CHANGED, AdminBroadcasts::PAYMENT_SUCCEEDED ];

    /**
     * The order's eager loads.
     *
     * @since 1.0.0
     *
     * @var array<int|string, mixed>
     */
    private const RELATIONS = [ 'items', 'customer', 'substatus', 'promotionUsages.promotion' ];

    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  Order                 $order  The order.
     * @param  Authenticatable|null  $user   The current user.
     */
    public function __construct( private Order $order, private readonly ?Authenticatable $user )
    {
    }

    /**
     * Loads an order with what the page shows.
     *
     * @since 1.0.0
     *
     * @param  int  $id  The order id.
     *
     * @return Order|null
     */
    public static function find( int $id ): ?Order
    {
        return Order::query()
            ->with( [
                ...self::RELATIONS,
                'boardAssignments' => static fn ( $query ) => $query->whereNull( 'removed_at' )->with( [ 'board', 'substatus' ] )->orderBy( 'assigned_at' ),
            ] )
            ->find( $id );
    }

    /**
     * The page props. Each is a closure, so a partial reload builds only what it asks for.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $order = $this->order;
        $user  = $this->user;

        return [
            'orderId'     => (int) $order->getKey(),
            'version'     => fn (): string => self::version( $this->order ),
            'order'       => fn (): array => $this->order(),
            'boards'      => fn (): array => $this->boards(),
            'statusPanel' => fn (): array => StatusPanelPresenter::present( $this->order, $user ),
            'panels'      => fn (): array => [
                'main' => app( OrderPanelRegistry::class )->present( 'main', $this->order, $user ),
                'side' => app( OrderPanelRegistry::class )->present( 'side', $this->order, $user ),
            ],
            'notes'       => fn (): array => NotesPresenter::present( $this->order, $user ),
            'timeline'    => fn (): array => self::timeline( $this->order ),
            'reload'      => self::RELOAD,
            'broadcasts'  => AdminBroadcasts::enabled( $user )
                ? array_map(
                    static fn ( string $event ): array => AdminBroadcasts::reload( $event, [ 'version' ], __( 'This order was changed elsewhere. Reload it to see the latest details.' ) ),
                    self::ORDER_BROADCASTS,
                )
                : [],
        ];
    }

    /**
     * The order's version: its update time to the microsecond.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return string
     */
    public static function version( Order $order ): string
    {
        return (string) $order->updated_at?->format( 'Y-m-d H:i:s.u' );
    }

    /**
     * The order's own details: header, customer, addresses, payment, items,
     * totals and digital deliveries.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function order(): array
    {
        $order        = $this->order;
        $customerName = OrderItems::customerName( $order );

        return [
            'id'                    => (int) $order->id,
            'number'                => (string) $order->order_number,
            'title'                 => __( 'Order #:number', [ 'number' => $order->order_number ] ),
            'placed'                => null === $order->placed_at ? null : __( 'Placed :date', [ 'date' => LocalizedDate::format( $order->placed_at ) ] ),
            'badges'                => StatusPanelPresenter::badges( $order ),
            'customer'              => [
                'label'   => $customerName ?? ( null !== $order->customer_id ? (string) $order->email : __( 'Guest' ) ),
                'url'     => $this->customerUrl(),
                'email'   => (string) $order->email,
                'phone'   => null !== $order->phone && '' !== $order->phone ? (string) $order->phone : null,
                'isGuest' => null === $order->customer || null === $order->customer->user_id,
                'claimed' => (bool) $order->is_claimed,
            ],
            'shipping'              => AddressPresenter::present( $order->shipping_address ),
            'billing'               => AddressPresenter::present( $order->billing_address ),
            'billingSameAsShipping' => OrderItems::sameAddress( $order->billing_address, $order->shipping_address ),
            'payment'               => [
                'gateway'   => $this->gatewayLabel(),
                'reference' => null !== $order->payment_reference && '' !== $order->payment_reference ? (string) $order->payment_reference : null,
                'badge'     => StatusBadgePresenter::present( 'payment', (string) $order->payment_status ),
            ],
            'taxLabel'              => TaxLabel::for(),
            'items'                 => $order->items->map( fn ( OrderItem $item ): array => $this->item( $item ) )->values()->all(),
            'totals'                => $this->totals(),
            'digital'               => $this->digital(),
        ];
    }

    /**
     * The boards card: the assignments and, for a user who may move cards,
     * the boards the order can be added to.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function boards(): array
    {
        $order   = $this->order;
        $canMove = Authorization::allows( $this->user, 'kanbanCard.move', $order );
        $onIds   = $order->boardAssignments->map( static fn ( OrderBoardAssignment $assignment ): int => (int) $assignment->board_id )->values()->all();
        $options = $canMove
            ? KanbanBoard::query()->where( 'is_active', true )->whereNotIn( 'id', $onIds )->orderBy( 'position' )->orderBy( 'id' )->get( [ 'id', 'name' ] )
                ->map( static fn ( KanbanBoard $board ): array => [ 'value' => (string) $board->id, 'label' => (string) $board->name ] )
                ->all()
            : [];

        return [
            'assignments' => $this->assignments(),
            'canMove'     => $canMove,
            'options'     => $options,
            'storeUrl'    => $canMove ? AdminRoutes::url( 'orders.boards.store', [ 'order' => $order->getKey() ] ) : null,
        ];
    }

    /**
     * The order's timeline, with the filter and length from the query string
     * (`timeline_filter`, `timeline_limit`), so a reload after a write keeps
     * what the user was looking at.
     *
     * @since 1.0.0
     *
     * @param  Order  $order  The order.
     *
     * @return array<string, mixed>
     */
    public static function timeline( Order $order ): array
    {
        $filter = request()->query( 'timeline_filter' );
        $limit  = request()->query( 'timeline_limit' );

        return ( new TimelinePresenter() )->present(
            $order,
            is_string( $filter ) ? $filter : 'all',
            is_numeric( $limit ) ? (int) $limit : TimelinePresenter::PAGE_SIZE,
        );
    }

    /**
     * One item row.
     *
     * @since 1.0.0
     *
     * @param  OrderItem  $item  The item.
     *
     * @return array<string, mixed>
     */
    private function item( OrderItem $item ): array
    {
        $sku      = (string) data_get( $item->product_snapshot, 'sku', '' );
        $discount = (int) $item->discount_amount;

        return [
            'id'           => (int) $item->id,
            'name'         => OrderItems::name( $item ),
            'options'      => OrderItems::options( $item ),
            'sku'          => '' === $sku ? null : $sku,
            'gone'         => null === $item->product_id,
            'quantity'     => (int) $item->quantity,
            'unitPrice'    => MoneyPresenter::present( (int) $item->unit_price_amount, (string) $item->unit_price_currency ),
            'discount'     => MoneyPresenter::present( $discount > 0 ? -$discount : 0, (string) $item->discount_currency ),
            'discountZero' => 0 === $discount,
            'tax'          => MoneyPresenter::present( (int) $item->tax_amount, (string) $item->tax_currency ),
            'total'        => MoneyPresenter::present( (int) $item->total_amount, (string) $item->total_currency ),
            'fulfillment'  => StatusBadgePresenter::present( 'fulfillment', (string) $item->fulfillment_status ),
        ];
    }

    /**
     * The totals table, with store-currency amounts for a foreign-currency order.
     *
     * @since 1.0.0
     *
     * @return array{currency: string, baseCurrency: string|null, baseHeading: string|null, rateNote: string|null, lines: array<int, array<string, mixed>>}
     */
    private function totals(): array
    {
        $order    = $this->order;
        $currency = (string) $order->currency;
        $base     = (string) $order->base_currency;
        $convert  = $currency !== $base && (int) $order->fx_rate_to_base_e8 > 0;
        $lines    = [];

        $add = static function ( string $key, string $label, int $amount, bool $emphasis = false ) use ( &$lines, $order, $currency, $base, $convert ): void {
            $lines[] = [
                'key'      => $key,
                'label'    => $label,
                'amount'   => MoneyPresenter::present( $amount, $currency ),
                'base'     => $convert ? MoneyPresenter::present( MinorUnits::convertWithRateE8( $amount, $currency, $base, (int) $order->fx_rate_to_base_e8 ), $base ) : null,
                'emphasis' => $emphasis,
            ];
        };

        $add( 'subtotal', __( 'Subtotal' ), (int) $order->subtotal_amount );

        $usages = $order->promotionUsages->filter( static fn ( PromotionUsage $usage ): bool => (int) $usage->amount_discounted > 0 );

        if ( $usages->isNotEmpty() ) {
            foreach ( $usages as $usage ) {
                $add( 'discount-' . $usage->id, __( 'Discount: :promotion', [ 'promotion' => $usage->promotion?->name ?? __( 'Deleted promotion' ) ] ), -(int) $usage->amount_discounted );
            }
        } elseif ( (int) $order->discount_amount > 0 ) {
            $add( 'discount', __( 'Discount' ), -(int) $order->discount_amount );
        }

        $add( 'shipping', __( 'Shipping' ), (int) $order->shipping_amount );

        foreach ( $this->taxLines() as $index => $tax ) {
            $add( 'tax-' . $index, $tax['label'], $tax['amount'] );
        }

        $add( 'total', __( 'Total' ), (int) $order->total_amount, true );

        if ( (int) $order->total_refunded_amount > 0 ) {
            $add( 'refunded', __( 'Refunded' ), -(int) $order->total_refunded_amount );
            $add( 'net', __( 'Net' ), (int) $order->total_amount - (int) $order->total_refunded_amount, true );
        }

        return [
            'currency'     => $currency,
            'baseCurrency' => $convert ? $base : null,
            'baseHeading'  => $convert ? __( ':currency (store currency)', [ 'currency' => $base ] ) : null,
            'rateNote'     => $convert ? __( 'Store-currency amounts use the exchange rate recorded when the order was placed.' ) : null,
            'caption'      => __( 'Totals for order #:number', [ 'number' => $order->order_number ] ),
            'lines'        => $lines,
        ];
    }

    /**
     * The tax lines: the breakdown the engine recorded, or one line.
     *
     * @since 1.0.0
     *
     * @return array<int, array{label: string, amount: int}>
     */
    private function taxLines(): array
    {
        $order = $this->order;
        $lines = [];

        foreach ( (array) data_get( $order->meta, 'tax_breakdown', data_get( $order->meta, 'tax_lines', [] ) ) as $line ) {
            if ( is_array( $line ) && isset( $line['label'], $line['amount'] ) && is_numeric( $line['amount'] ) ) {
                $lines[] = [ 'label' => (string) $line['label'], 'amount' => (int) $line['amount'] ];
            }
        }

        if ( [] === $lines ) {
            $lines[] = [ 'label' => TaxLabel::for(), 'amount' => (int) $order->tax_amount ];
        }

        /**
         * Filters the tax lines shown in an order's totals.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.order.taxBreakdown
         *
         * @param  array<int, array{label: string, amount: int}>  $lines  The tax lines.
         * @param  Order                                           $order  The order.
         *
         * @return array<int, array{label: string, amount: int}>
         */
        $filtered = (array) applyFilters( 'ap.ecommerceAdminInertia.order.taxBreakdown', $lines, $order );

        return array_values( array_map(
            static fn ( array $line ): array => [ 'label' => (string) $line['label'], 'amount' => (int) $line['amount'] ],
            array_filter( $filtered, static fn ( mixed $line ): bool => is_array( $line ) && isset( $line['label'], $line['amount'] ) ),
        ) );
    }

    /**
     * The digital deliveries: download grants and license keys, or null for none.
     *
     * @since 1.0.0
     *
     * @return array{downloads: array<int, array<string, mixed>>, licenseKeys: array<int, array<string, mixed>>}|null
     */
    private function digital(): ?array
    {
        $itemIds  = $this->order->items->modelKeys();
        $showKeys = Authorization::allows( $this->user, 'licenseKey.view' );

        $downloads = DigitalDownload::query()->whereIn( 'order_item_id', $itemIds )->with( 'file' )->orderBy( 'id' )->get();
        $keys      = LicenseKey::query()->whereIn( 'order_item_id', $itemIds )->with( 'file' )->orderBy( 'id' )->get();

        if ( $downloads->isEmpty() && $keys->isEmpty() ) {
            return null;
        }

        return [
            'downloads'   => $downloads->map( static fn ( DigitalDownload $download ): array => [
                'id'        => (int) $download->id,
                'label'     => $download->file?->label ?? __( 'Deleted file' ),
                'expired'   => $download->isExpired(),
                'downloads' => trans_choice( ':count download|:count downloads', (int) $download->download_count, [ 'count' => (int) $download->download_count ] ),
                'remaining' => null === $download->downloads_remaining
                    ? __( 'No download limit' )
                    : trans_choice( ':count left|:count left', (int) $download->downloads_remaining, [ 'count' => (int) $download->downloads_remaining ] ),
                'expires'   => null === $download->expires_at ? __( 'Never expires' ) : __( 'Expires :date', [ 'date' => LocalizedDate::format( $download->expires_at ) ] ),
            ] )->values()->all(),
            'licenseKeys' => $keys->map( static fn ( LicenseKey $key ): array => [
                'id'          => (int) $key->id,
                'key'         => $showKeys ? (string) $key->key : str_repeat( '•', 8 ) . mb_substr( (string) $key->key, -4 ),
                'masked'      => ! $showKeys,
                'revoked'     => (bool) $key->is_revoked,
                'expired'     => ! $key->is_revoked && $key->isExpired(),
                'activations' => null === $key->activations_limit
                    ? trans_choice( ':count activation|:count activations', (int) $key->activations_count, [ 'count' => (int) $key->activations_count ] )
                    : __( ':used of :limit activations', [ 'used' => (int) $key->activations_count, 'limit' => (int) $key->activations_limit ] ),
            ] )->values()->all(),
        ];
    }

    /**
     * The boards the order is on, with its column there and a link to the board.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    private function assignments(): array
    {
        $order       = $this->order;
        $assignments = $order->boardAssignments;
        $user        = $this->user;
        $canMove     = Authorization::allows( $user, 'kanbanCard.move', $order );
        $columns     = KanbanColumn::query()
            ->whereIn( 'board_id', $assignments->pluck( 'board_id' )->unique()->all() )
            ->with( 'substatus' )
            ->get()
            ->keyBy( static fn ( KanbanColumn $column ): string => $column->board_id . ':' . $column->substatus_id );

        return $assignments->map( static function ( OrderBoardAssignment $assignment ) use ( $columns, $order, $user, $canMove ): array {
            $board  = $assignment->board;
            $column = $columns->get( $assignment->board_id . ':' . $assignment->substatus_id );
            $label  = null !== $column ? $column->displayLabel() : $assignment->substatus?->label;
            $color  = null !== $column ? ( $column->color_override ?? $column->substatus?->color ) : $assignment->substatus?->color;
            $since  = $assignment->moved_at ?? $assignment->assigned_at;
            $name   = (string) ( $board?->name ?? __( 'Deleted board' ) );

            return [
                'boardId'     => (int) $assignment->board_id,
                'boardName'   => $name,
                'columnLabel' => is_string( $label ) && '' !== $label ? $label : null,
                'columnColor' => is_string( $color ) && 1 === preg_match( '/^#[0-9A-Fa-f]{6}$/D', $color ) ? $color : null,
                'since'       => null === $since ? null : [
                    'iso'   => $since->toIso8601String(),
                    'label' => __( 'In this column for :duration', [ 'duration' => $since->diffForHumans( [ 'syntax' => CarbonInterface::DIFF_ABSOLUTE ] ) ] ),
                    'full'  => LocalizedDate::format( $since ),
                ],
                'url'         => null !== $board && Authorization::allows( $user, 'kanbanBoard.view', $board )
                    ? KanbanBoards::boardUrl( $board, [ 'card' => (int) $order->id ] )
                    : null,
                'removeUrl'   => $canMove ? AdminRoutes::url( 'orders.boards.destroy', [ 'order' => $order->getKey(), 'board' => $assignment->board_id ] ) : null,
            ];
        } )->values()->all();
    }

    /**
     * The payment gateway's label, its key when it isn't installed, or null.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    private function gatewayLabel(): ?string
    {
        $key = (string) $this->order->payment_gateway_key;

        if ( '' === $key ) {
            return null;
        }

        try {
            return app( PaymentGatewayRegistry::class )->find( $key )?->label() ?? $key;
        } catch ( Throwable ) {
            return $key;
        }
    }

    /**
     * The customer's admin page, for a user who may view it.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    private function customerUrl(): ?string
    {
        $order = $this->order;

        if ( null === $order->customer_id || null === $order->customer || ! AdminRoutes::has( 'customers.show' ) || ! Gate::forUser( $this->user )->allows( 'view', $order->customer ) ) {
            return null;
        }

        return AdminRoutes::url( 'customers.show', [ 'customer' => $order->customer_id ] );
    }
}
