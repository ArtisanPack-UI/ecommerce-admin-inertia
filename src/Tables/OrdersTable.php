<?php

/**
 * Orders table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Exceptions\IncompatibleBoardSubstatusException;
use ArtisanPackUI\Ecommerce\Exceptions\SubstatusTransitionRejectedException;
use ArtisanPackUI\Ecommerce\Models\KanbanBoard;
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\Ecommerce\Models\OrderSubstatus;
use ArtisanPackUI\Ecommerce\Services\OrderStatusMachine;
use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\StatusBadgePresenter;
use ArtisanPackUI\EcommerceAdminInertia\Queries\OrdersQuery;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\MinorUnits;
use ArtisanPackUI\EcommerceAdminInertia\Support\NavBadges;
use ArtisanPackUI\EcommerceAdminInertia\Support\OrderItems;
use ArtisanPackUI\EcommerceAdminInertia\Support\StatusPresenter;
use ArtisanPackUI\EcommerceAdminInertia\Support\StoreCurrencies;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The orders list (spec §6.1), ported from ecommerce-admin-livewire's
 * `Orders\Index`.
 *
 * Columns, filters and sorting match the Livewire table. The bulk "Change
 * sub-status" action takes `substatus_id` with the bulk request; the client
 * offers it only when every selected order shares one status (see
 * {@see self::bulkSubstatusProps()}), and the server checks that again.
 *
 * Rows carry `url`, `systemStatus` and `isNew`. An order is new when its id
 * falls in the range the "Show new orders" link asked for
 * (`highlight_after` < id ≤ `highlight_up_to`).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
class OrdersTable extends ResourceTable
{
    /**
     * The bulk action that moves orders to a sub-status.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CHANGE_SUBSTATUS = 'change-substatus';

    /**
     * Creates the table.
     *
     * @since 1.0.0
     *
     * @param  int|null  $highlightAfterId  Orders after this id are marked new …
     * @param  int|null  $highlightUpToId   … up to and including this id.
     */
    public function __construct( private readonly ?int $highlightAfterId = null, private readonly ?int $highlightUpToId = null )
    {
    }

    /**
     * The table's screen key.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function screen(): string
    {
        return 'orders';
    }

    /**
     * The orders the filters and search match with ids in `( $after, $upTo ]`.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The table state.
     * @param  int         $after  The id after which to count.
     * @param  int         $upTo   The last id to count.
     *
     * @return int
     */
    public function matchingBetween( TableState $state, int $after, int $upTo ): int
    {
        if ( $upTo <= $after ) {
            return 0;
        }

        $id = ( new Order() )->qualifyColumn( 'id' );

        return $this->filteredQuery( $state )->reorder()->where( $id, '>', $after )->where( $id, '<=', $upTo )->count();
    }

    /**
     * What the client needs to offer the sub-status bulk change.
     *
     * `options` lists each status's sub-statuses; `matchingStatuses` the
     * statuses of every order the filters match (for "all matching"). The
     * action fits a selection whose orders all share one status that has
     * sub-statuses.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The table state.
     *
     * @return array{options: array<string, array<int, array{value: string, label: string}>>, matchingStatuses: array<int, string>}
     */
    public function bulkSubstatusProps( TableState $state ): array
    {
        $options = [];

        foreach ( OrderSubstatus::query()->orderBy( 'position' )->orderBy( 'id' )->get() as $substatus ) {
            $options[ (string) $substatus->system_status ][] = [ 'value' => (string) $substatus->id, 'label' => (string) $substatus->label ];
        }

        $statuses = $this->filteredQuery( $state )
            ->reorder()
            ->select( ( new Order() )->qualifyColumn( 'system_status' ) )
            ->distinct()
            ->pluck( 'system_status' )
            ->map( static fn ( mixed $status ): string => (string) $status )
            ->values()
            ->all();

        return [
            'options'          => (object) $options,
            'matchingStatuses' => $statuses,
        ];
    }

    /**
     * Moves the selection to a sub-status (the `change-substatus` bulk action).
     *
     * @since 1.0.0
     *
     * @param  Builder  $selection  The selected orders.
     *
     * @throws ValidationException When the sub-status is missing or doesn't fit every order.
     *
     * @return string|null The success message, or null after an error toast.
     */
    public function changeSubstatus( Builder $selection ): ?string
    {
        $data = Validator::make(
            [ 'substatus_id' => request()->input( 'substatus_id' ) ],
            [ 'substatus_id' => [ 'required', 'integer', Rule::exists( OrderSubstatus::class, 'id' ) ] ],
            [],
            [ 'substatus_id' => __( 'sub-status' ) ],
        )->validate();

        $substatus = OrderSubstatus::query()->findOrFail( (int) $data['substatus_id'] );

        if ( ( clone $selection )->where( $selection->qualifyColumn( 'system_status' ), '!=', $substatus->system_status )->exists() ) {
            throw ValidationException::withMessages( [
                'substatus_id' => __( '":substatus" does not fit every selected order. Pick a sub-status of the orders\' current status.', [ 'substatus' => $substatus->label ] ),
            ] );
        }

        // Collect the ids first: paging through the selection while moving
        // orders would skip rows whenever the move takes them out of a filter.
        $ids     = ( clone $selection )->reorder()->pluck( $selection->qualifyColumn( 'id' ) )->all();
        $machine = app( OrderStatusMachine::class );
        $actorId = auth()->id();
        $gate    = Gate::forUser( $this->user() );
        $allowed = [];
        $denied  = 0;

        foreach ( array_chunk( $ids, 200 ) as $chunk ) {
            foreach ( Order::query()->whereKey( $chunk )->get() as $order ) {
                if ( $gate->allows( 'update', $order ) ) {
                    $allowed[] = (int) $order->id;
                } else {
                    ++$denied;
                }
            }
        }

        try {
            DB::transaction( static function () use ( $allowed, $substatus, $machine, $actorId ): void {
                foreach ( array_chunk( $allowed, 200 ) as $chunk ) {
                    foreach ( Order::query()->whereKey( $chunk )->get() as $order ) {
                        $machine->setSubstatus( $order, $substatus, is_numeric( $actorId ) ? (int) $actorId : null, __( 'Bulk change from the orders list' ) );
                    }
                }
            } );
        } catch ( IncompatibleBoardSubstatusException | SubstatusTransitionRejectedException $exception ) {
            Toasts::error( __( 'No orders were changed.' ), $exception->getMessage() );

            return null;
        }

        NavBadges::flush();

        $moved = count( $allowed );

        return self::withDeniedNote( trans_choice(
            ':count order moved to ":substatus".|:count orders moved to ":substatus".',
            $moved,
            [ 'count' => $moved, 'substatus' => $substatus->label ],
        ), $denied );
    }

    /**
     * The orders query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    protected function query(): ResourceQuery
    {
        return new OrdersQuery();
    }

    /**
     * The ability the table needs.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function ability(): string
    {
        return 'order.viewAny';
    }

    /**
     * The table caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    protected function caption(): string
    {
        return __( 'Orders' );
    }

    /**
     * Where the bulk and export routes live.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return 'orders';
    }

    /**
     * A row's accessible name: the order number.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The order.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return __( 'Order #:number', [ 'number' => $row->getAttribute( 'order_number' ) ] );
    }

    /**
     * Extra row data: the order URL, its status and whether it is new.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The order.
     *
     * @return array{url: string|null, systemStatus: string, isNew: bool}
     */
    protected function rowData( Model $row ): array
    {
        return [
            'url'          => AdminRoutes::has( 'orders.show' ) ? AdminRoutes::url( 'orders.show', [ 'order' => $row->getKey() ] ) : null,
            'systemStatus' => (string) $row->getAttribute( 'system_status' ),
            'isNew'        => $this->isNew( $row ),
        ];
    }

    /**
     * The columns, as in the Livewire orders table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function columns(): array
    {
        return [
            [
                'key'       => 'number',
                'label'     => __( 'Order' ),
                'sortable'  => true,
                'component' => 'orderNumber',
                'value'     => fn ( Order $order ): array => [
                    'number' => (string) $order->order_number,
                    'url'    => AdminRoutes::has( 'orders.show' ) ? AdminRoutes::url( 'orders.show', [ 'order' => $order->getKey() ] ) : null,
                    'isNew'  => $this->isNew( $order ),
                ],
                'export'    => static fn ( Order $order ): string => (string) $order->order_number,
            ],
            [
                'key'       => 'customer',
                'label'     => __( 'Customer' ),
                'sortable'  => true,
                'component' => 'orderCustomer',
                'value'     => static fn ( Order $order ): array => [
                    'name'  => OrderItems::customerName( $order ),
                    'label' => OrderItems::customerName( $order ) ?? __( 'Guest' ),
                    'email' => (string) $order->email,
                ],
                'export'    => static fn ( Order $order ): string => OrderItems::customerName( $order ) ?? (string) $order->email,
            ],
            [
                'key'      => 'placed',
                'label'    => __( 'Placed' ),
                'sortable' => true,
                'value'    => static fn ( Order $order ): string => null === $order->placed_at ? '' : LocalizedDate::format( $order->placed_at ),
                'export'   => static fn ( Order $order ): string => $order->placed_at?->format( DATE_ATOM ) ?? '',
            ],
            [
                'key'       => 'system_status',
                'label'     => __( 'Status' ),
                'sortable'  => true,
                'component' => 'statusBadge',
                'value'     => static fn ( Order $order ): ?array => StatusBadgePresenter::present( 'system', (string) $order->system_status ),
                'export'    => static fn ( Order $order ): string => StatusPresenter::present( 'system', (string) $order->system_status )['label'],
            ],
            [
                'key'       => 'substatus',
                'label'     => __( 'Sub-status' ),
                'component' => 'statusBadge',
                'value'     => static fn ( Order $order ): ?array => StatusBadgePresenter::substatus( $order->substatus ),
                'export'    => static fn ( Order $order ): string => (string) ( $order->substatus?->label ?? '' ),
            ],
            [
                'key'       => 'payment_status',
                'label'     => __( 'Payment' ),
                'sortable'  => true,
                'component' => 'statusBadge',
                'value'     => static fn ( Order $order ): ?array => StatusBadgePresenter::present( 'payment', (string) $order->payment_status ),
                'export'    => static fn ( Order $order ): string => StatusPresenter::present( 'payment', (string) $order->payment_status )['label'],
            ],
            [
                'key'       => 'fulfillment_status',
                'label'     => __( 'Fulfillment' ),
                'sortable'  => true,
                'component' => 'statusBadge',
                'value'     => static fn ( Order $order ): ?array => StatusBadgePresenter::present( 'fulfillment', (string) $order->fulfillment_status ),
                'export'    => static fn ( Order $order ): string => StatusPresenter::present( 'fulfillment', (string) $order->fulfillment_status )['label'],
            ],
            [
                'key'      => 'items',
                'label'    => __( 'Items' ),
                'sortable' => true,
                'class'    => 'text-end',
                'value'    => static fn ( Order $order ): int => (int) ( $order->items_sum_quantity ?? 0 ),
            ],
            [
                'key'       => 'total',
                'label'     => __( 'Total' ),
                'sortable'  => true,
                'class'     => 'text-end',
                'component' => 'money',
                'value'     => static fn ( Order $order ): ?array => MoneyPresenter::present( (int) $order->total_amount, (string) $order->total_currency ),
                'export'    => static fn ( Order $order ): string => MinorUnits::toMajor( (int) $order->total_amount, (string) $order->total_currency ) . ' ' . $order->total_currency,
            ],
        ];
    }

    /**
     * The filters, as in the Livewire orders table.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [
            [ 'key' => 'system_status', 'label' => __( 'Status' ), 'type' => 'select', 'options' => self::statusOptions( 'system' ) ],
            [ 'key' => 'substatus', 'label' => __( 'Sub-status' ), 'type' => 'select', 'options' => self::substatusOptions() ],
            [ 'key' => 'payment_status', 'label' => __( 'Payment' ), 'type' => 'select', 'options' => self::statusOptions( 'payment' ) ],
            [ 'key' => 'fulfillment_status', 'label' => __( 'Fulfillment' ), 'type' => 'multiselect', 'options' => self::statusOptions( 'fulfillment' ) ],
            [ 'key' => 'awaiting', 'label' => __( 'Awaiting fulfillment' ), 'type' => 'boolean' ],
            [ 'key' => 'placed', 'label' => __( 'Placed' ), 'type' => 'date-range' ],
            [ 'key' => 'total', 'label' => __( 'Total (:currency)', [ 'currency' => StoreCurrencies::base() ] ), 'type' => 'number-range' ],
            [ 'key' => 'currency', 'label' => __( 'Currency' ), 'type' => 'select', 'options' => self::currencyOptions() ],
            [ 'key' => 'board', 'label' => __( 'Board' ), 'type' => 'select', 'options' => self::boardOptions() ],
        ];
    }

    /**
     * The bulk actions: change sub-status (needs `order.update`) and export.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [
            [
                'key'     => self::CHANGE_SUBSTATUS,
                'label'   => __( 'Change sub-status' ),
                'icon'    => 'arrow-right-left',
                'ability' => 'order.update',
                'handler' => fn ( Builder $selection ): ?string => $this->changeSubstatus( $selection ),
            ],
            $this->exportBulkAction(),
        ];
    }

    /**
     * Whether an order falls in the highlighted range.
     *
     * @since 1.0.0
     *
     * @param  Model  $order  The order.
     *
     * @return bool
     */
    private function isNew( Model $order ): bool
    {
        return null !== $this->highlightAfterId
            && null !== $this->highlightUpToId
            && (int) $order->getKey() > $this->highlightAfterId
            && (int) $order->getKey() <= $this->highlightUpToId;
    }

    /**
     * A status type's filter options.
     *
     * @since 1.0.0
     *
     * @param  string  $type  The status type.
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function statusOptions( string $type ): array
    {
        return array_values( array_map(
            static fn ( string $value, array $status ): array => [ 'id' => $value, 'name' => $status[0] ],
            array_keys( StatusPresenter::statuses( $type ) ),
            StatusPresenter::statuses( $type ),
        ) );
    }

    /**
     * Every sub-status, named with its status.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function substatusOptions(): array
    {
        return OrderSubstatus::query()
            ->orderBy( 'system_status' )
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get()
            ->map( static fn ( OrderSubstatus $substatus ): array => [
                'id'   => (string) $substatus->id,
                'name' => __( ':status: :substatus', [
                    'status'    => StatusPresenter::present( 'system', (string) $substatus->system_status )['label'],
                    'substatus' => $substatus->label,
                ] ),
            ] )
            ->all();
    }

    /**
     * The currencies orders were placed in.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function currencyOptions(): array
    {
        return Order::query()->distinct()->orderBy( 'currency' )->pluck( 'currency' )
            ->map( static fn ( string $currency ): array => [ 'id' => $currency, 'name' => $currency ] )
            ->values()
            ->all();
    }

    /**
     * The kanban boards.
     *
     * @since 1.0.0
     *
     * @return array<int, array{id: string, name: string}>
     */
    private static function boardOptions(): array
    {
        return KanbanBoard::query()
            ->orderBy( 'position' )
            ->orderBy( 'id' )
            ->get( [ 'id', 'name' ] )
            ->map( static fn ( KanbanBoard $board ): array => [ 'id' => (string) $board->id, 'name' => (string) $board->name ] )
            ->all();
    }
}
