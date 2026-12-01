<?php

/**
 * Resource table.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Tables;

use ArtisanPackUI\Ecommerce\Support\LocalizedDate;
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\ControlOptions;
use ArtisanPackUI\EcommerceAdminInertia\Support\Csv;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use DateTimeInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Stringable;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * The table behind an index screen: search, filters, sorting, paging,
 * selection, bulk actions and CSV export (spec §5.1).
 *
 * The Inertia counterpart of ecommerce-admin-livewire's `WithResourceTable`.
 * Each list screen has one subclass that names its screen, its
 * {@see ResourceQuery}, the ability that opens it, its columns, filters and
 * bulk actions. The screen's controller renders {@see self::props()} into the
 * page and handles the bulk and export routes with
 * {@see \ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable}.
 *
 * The client keeps the selection; the server trusts none of it. Selected keys
 * are capped ({@see self::maxSelection()}), "every matching row" re-runs the
 * filters the client sends, unknown filters, sorts and page sizes fall back
 * to the defaults, each bulk action re-checks its ability, and an action with
 * a confirmation needs the one-shot token its props carry.
 *
 * Columns, filters and bulk actions pass through the
 * `ap.ecommerceAdminInertia.table.{screen}.columns`, `.filters` and
 * `.bulkActions` filters, with the screen in camelCase (and again in kebab
 * case, when that differs).
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
abstract class ResourceTable
{
    /**
     * The key of the built-in "Export selection" bulk action.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const EXPORT_ACTION = 'export';

    /**
     * The response header an export that hit `tables.export_max_rows` carries:
     * the number of rows it holds.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TRUNCATED_HEADER = 'X-Ecommerce-Admin-Export-Limit';

    /**
     * The filter types a filter definition may use.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const FILTER_TYPES = [ 'select', 'multiselect', 'text', 'boolean', 'date-range', 'number-range' ];

    /**
     * The query, built once per table.
     *
     * @since 1.0.0
     *
     * @var ResourceQuery|null
     */
    private ?ResourceQuery $resourceQuery = null;

    /**
     * The screen key, such as `orders` or `digital-files`.
     *
     * @since 1.0.0
     *
     * @return string
     */
    abstract public function screen(): string;

    /**
     * Refuses (403) a user without the table's ability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function authorize(): void
    {
        if ( ! Authorization::allows( $this->user(), $this->ability() ) ) {
            self::deny();
        }
    }

    /**
     * The context the table's action tokens are scoped to.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function tokenContext(): string
    {
        return 'table.' . $this->screen();
    }

    /**
     * The table prop the screen's page renders (typed as `ResourceTableProps`
     * in `@artisanpack-ui/ecommerce-admin-core`).
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The requested state.
     *
     * @return array<string, mixed>
     */
    public function props( TableState $state ): array
    {
        $rows             = $this->paginate( $state );
        [ $sort, $order ] = $this->currentSort( $state );
        $columns          = array_values( array_filter( $this->columnDefinitions(), static fn ( array $column ): bool => $column['listed'] ) );
        $bulkActions      = $this->visibleBulkActions();
        $filters          = $this->normalizedFilters( $state );

        return [
            'screen'        => $this->screen(),
            'caption'       => $this->caption(),
            'columns'       => array_map( static fn ( array $column ): array => [
                'key'         => $column['key'],
                'label'       => $column['label'],
                'sortable'    => $column['sortable'],
                'class'       => $column['class'],
                'numeric'     => $column['numeric'],
                'component'   => $column['component'],
                'labelHidden' => $column['labelHidden'],
            ], $columns ),
            'rows'          => array_map( fn ( Model $row ): array => $this->presentRow( $row, $columns ), $rows->items() ),
            'filters'       => array_map( static fn ( array $filter ): array => [
                'key'     => $filter['key'],
                'label'   => $filter['label'],
                'type'    => $filter['type'],
                'options' => ControlOptions::from( $filter['options'] ),
            ], $this->filterDefinitions() ),
            'bulkActions'   => array_values( array_map( fn ( array $action ): array => [
                'key'      => $action['key'],
                'label'    => $action['label'],
                'icon'     => $action['icon'],
                'confirm'  => $action['confirm'],
                'download' => $action['download'],
                'token'    => null === $action['confirm'] ? null : ActionGuard::issue( $this->tokenContext(), 'bulk.' . $action['key'], $this->bulkActionTokenSubject( $action['key'] ) ),
            ], $bulkActions ) ),
            'state'         => [
                'search'    => trim( mb_substr( $state->search, 0, ResourceQuery::MAX_SEARCH_LENGTH ) ),
                'filters'   => (object) $filters,
                'sort'      => $sort,
                'direction' => $order,
                'perPage'   => $this->perPageValue( $state ),
            ],
            'perPageValues' => $this->perPageValues(),
            'filtersActive' => '' !== trim( $state->search ) || [] !== $filters,
            'filterCount'   => count( $filters ),
            'pagination'    => [
                'currentPage' => $rows->currentPage(),
                'lastPage'    => $rows->lastPage(),
                'perPage'     => $rows->perPage(),
                'total'       => $rows->total(),
                'from'        => $rows->firstItem(),
                'to'          => $rows->lastItem(),
                'prevUrl'     => $rows->previousPageUrl(),
                'nextUrl'     => $rows->nextPageUrl(),
            ],
            'selection'     => [
                'selectable' => [] !== $bulkActions,
                'max'        => $this->maxSelection(),
            ],
            'urls'          => [
                'bulk'   => $this->routeUrl( 'bulk' ),
                'export' => $this->routeUrl( 'export' ),
            ],
        ];
    }

    /**
     * The query for the state's search, filters and sort.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return Builder
     */
    public function filteredQuery( TableState $state ): Builder
    {
        [ $sort, $direction ] = $this->currentSort( $state );

        return $this->resourceQuery()
            ->withFilters( $this->extensionFilterCallbacks() )
            ->build( $state->search, $this->normalizedFilters( $state ), $sort, $direction );
    }

    /**
     * The rows a bulk action acts on: the selected keys, or every row
     * matching the state when `$allMatching`.
     *
     * @since 1.0.0
     *
     * @param  TableState         $state        The state.
     * @param  array<int, mixed>  $selected     The selected keys the client sent.
     * @param  bool               $allMatching  Whether every matching row is selected.
     *
     * @return Builder
     */
    public function selectionQuery( TableState $state, array $selected, bool $allMatching ): Builder
    {
        if ( $allMatching ) {
            return $this->filteredQuery( $state );
        }

        [ $sort, $direction ] = $this->currentSort( $state );

        return $this->resourceQuery()->build( '', [], $sort, $direction )->whereKey( $this->normalizedSelection( $selected ) );
    }

    /**
     * Runs a bulk action on the selection.
     *
     * Refuses (403) an unknown action or one the user may not run; warns when
     * nothing is selected; runs an action that asks for confirmation only with
     * its unspent token ({@see ActionGuard}).
     *
     * @since 1.0.0
     *
     * @param  string             $key          The action key.
     * @param  TableState         $state        The state the selection was made in.
     * @param  array<int, mixed>  $selected     The selected keys.
     * @param  bool               $allMatching  Whether every matching row is selected.
     * @param  string|null        $token        The action token, for an action that confirms.
     *
     * @return Response|null A download, or null (the outcome is a toast).
     */
    public function runBulkAction( string $key, TableState $state, array $selected, bool $allMatching, ?string $token = null ): ?Response
    {
        $this->authorize();

        $action = $this->bulkActionDefinitions()[ $key ] ?? null;

        if ( null === $action || ( null !== $action['ability'] && ! Authorization::allows( $this->user(), $action['ability'] ) ) ) {
            self::deny();
        }

        if ( ! $allMatching && [] === $this->normalizedSelection( $selected ) ) {
            Toasts::warning( __( 'Select at least one row first.' ) );

            return null;
        }

        $execute = fn (): ?Response => $this->executeBulkAction( $action, $this->selectionQuery( $state, $selected, $allMatching ) );

        if ( null === $action['confirm'] ) {
            return $execute();
        }

        $result = ActionGuard::run( (string) $token, $this->tokenContext(), 'bulk.' . $key, $execute, $this->bulkActionTokenSubject( $key ) );

        return $result instanceof Response ? $result : null;
    }

    /**
     * The CSV export of a query's rows, capped at `tables.export_max_rows`.
     *
     * An export that was cut short carries {@see self::TRUNCATED_HEADER}
     * with the number of rows it holds.
     *
     * @since 1.0.0
     *
     * @param  Builder  $query  The rows: the filtered table or a selection.
     *
     * @return Response
     */
    public function export( Builder $query ): Response
    {
        $columns   = array_values( array_filter( $this->columnDefinitions(), static fn ( array $column ): bool => $column['exportable'] ) );
        $limit     = max( 1, (int) config( 'artisanpack.ecommerce-admin-inertia.tables.export_max_rows', 10_000 ) );
        $rows      = [];
        $truncated = false;

        foreach ( $query->lazy( 500 ) as $model ) {
            if ( count( $rows ) === $limit ) {
                $truncated = true;

                break;
            }

            $row = [];

            foreach ( $columns as $column ) {
                $row[] = self::exportCell( $this->exportValue( $model, $column ) );
            }

            $rows[] = $row;
        }

        $filename = $this->screen() . '-' . Carbon::now()->format( 'Y-m-d-His' ) . '.csv';
        $headers  = [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        if ( $truncated ) {
            $headers[ self::TRUNCATED_HEADER ] = (string) $limit;
        }

        return response( Csv::build( array_column( $columns, 'label' ), $rows ), 200, $headers );
    }

    /**
     * The column definitions, normalized, after the columns filter.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    public function columnDefinitions(): array
    {
        $columns = $this->applyTableFilter( 'columns', $this->columns() );
        $query   = $this->resourceQuery();
        $result  = [];

        foreach ( $columns as $column ) {
            if ( ! is_array( $column ) || ! isset( $column['key'], $column['label'] ) ) {
                continue;
            }

            $key = (string) $column['key'];

            $result[ $key ] = [
                'key'         => $key,
                'label'       => (string) $column['label'],
                'sortable'    => (bool) ( $column['sortable'] ?? false ) && $query->canSortBy( $key ),
                'class'       => (string) ( $column['class'] ?? '' ),
                'numeric'     => (bool) ( $column['numeric'] ?? str_contains( (string) ( $column['class'] ?? '' ), 'text-end' ) ),
                'component'   => isset( $column['component'] ) && is_string( $column['component'] ) && '' !== $column['component'] ? $column['component'] : null,
                'value'       => isset( $column['value'] ) && is_callable( $column['value'] ) ? $column['value'] : null,
                'export'      => isset( $column['export'] ) && is_callable( $column['export'] ) ? $column['export'] : null,
                'exportable'  => (bool) ( $column['exportable'] ?? true ),
                'listed'      => (bool) ( $column['listed'] ?? true ),
                'labelHidden' => (bool) ( $column['labelHidden'] ?? false ),
            ];
        }

        return array_values( $result );
    }

    /**
     * The filter definitions, normalized, after the filters filter.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    public function filterDefinitions(): array
    {
        $filters = $this->applyTableFilter( 'filters', $this->filters() );
        $result  = [];

        foreach ( $filters as $filter ) {
            if ( ! is_array( $filter ) || ! isset( $filter['key'], $filter['label'] ) || ! in_array( $filter['type'] ?? 'select', self::FILTER_TYPES, true ) ) {
                continue;
            }

            $type = (string) ( $filter['type'] ?? 'select' );

            $result[ (string) $filter['key'] ] = [
                'key'     => (string) $filter['key'],
                'label'   => (string) $filter['label'],
                'type'    => $type,
                'options' => 'boolean' === $type
                    ? [ [ 'id' => '1', 'name' => __( 'Yes' ) ], [ 'id' => '0', 'name' => __( 'No' ) ] ]
                    : array_values( array_map(
                        static fn ( array $option ): array => [ 'id' => (string) $option['id'], 'name' => (string) $option['name'] ],
                        array_filter( (array) ( $filter['options'] ?? [] ), static fn ( mixed $option ): bool => is_array( $option ) && isset( $option['id'], $option['name'] ) ),
                    ) ),
                'apply'   => isset( $filter['apply'] ) && is_callable( $filter['apply'] ) ? $filter['apply'] : null,
            ];
        }

        return array_values( $result );
    }

    /**
     * The bulk action definitions, normalized, after the bulkActions filter.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function bulkActionDefinitions(): array
    {
        $actions = $this->applyTableFilter( 'bulkActions', $this->bulkActions() );
        $result  = [];

        foreach ( $actions as $action ) {
            if ( ! is_array( $action ) || ! isset( $action['key'], $action['label'], $action['handler'] ) || ! is_callable( $action['handler'] ) ) {
                continue;
            }

            $result[ (string) $action['key'] ] = [
                'key'      => (string) $action['key'],
                'label'    => (string) $action['label'],
                'icon'     => (string) ( $action['icon'] ?? 'zap' ),
                'ability'  => isset( $action['ability'] ) && '' !== $action['ability'] ? (string) $action['ability'] : null,
                'confirm'  => isset( $action['confirm'] ) && '' !== $action['confirm'] ? (string) $action['confirm'] : null,
                'download' => (bool) ( $action['download'] ?? false ),
                'handler'  => $action['handler'],
            ];
        }

        return $result;
    }

    /**
     * The bulk actions the user may run.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, mixed>>
     */
    public function visibleBulkActions(): array
    {
        return array_filter(
            $this->bulkActionDefinitions(),
            fn ( array $action ): bool => null === $action['ability'] || Authorization::allows( $this->user(), $action['ability'] ),
        );
    }

    /**
     * The valid, non-empty filter values of a state.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return array<string, mixed>
     */
    public function normalizedFilters( TableState $state ): array
    {
        $values = [];

        foreach ( $this->filterDefinitions() as $filter ) {
            $value = self::normalizeFilterValue( $filter, $state->filters[ $filter['key'] ] ?? null );

            if ( ! ResourceQuery::isEmptyValue( $value ) ) {
                $values[ $filter['key'] ] = $value;
            }
        }

        return $values;
    }

    /**
     * The sort to apply: the requested one when the query supports it, else
     * the query's default.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return array{0: string, 1: string} The sort key and direction.
     */
    public function currentSort( TableState $state ): array
    {
        $query = $this->resourceQuery();

        if ( ! $query->canSortBy( $state->sort ) ) {
            return $query->defaultSort();
        }

        return [ $state->sort, 'desc' === $state->direction ? 'desc' : 'asc' ];
    }

    /**
     * The page sizes a user may pick (`tables.per_page_values`).
     *
     * @since 1.0.0
     *
     * @return array<int, int>
     */
    public function perPageValues(): array
    {
        $values = array_values( array_filter(
            array_map( 'intval', (array) config( 'artisanpack.ecommerce-admin-inertia.tables.per_page_values', [ 10, 25, 50, 100 ] ) ),
            static fn ( int $value ): bool => $value > 0,
        ) );

        return [] === $values ? [ 25 ] : $values;
    }

    /**
     * The page size to use: the requested one when allowed, else `tables.per_page`.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return int
     */
    public function perPageValue( TableState $state ): int
    {
        $values  = $this->perPageValues();
        $default = (int) config( 'artisanpack.ecommerce-admin-inertia.tables.per_page', 25 );

        if ( is_numeric( $state->perPage ) && in_array( (int) $state->perPage, $values, true ) ) {
            return (int) $state->perPage;
        }

        return in_array( $default, $values, true ) ? $default : $values[0];
    }

    /**
     * The selected keys: positive integers, unique, at most {@see self::maxSelection()}.
     *
     * @since 1.0.0
     *
     * @param  array<int, mixed>  $selected  The keys the client sent.
     *
     * @return array<int, int>
     */
    public function normalizedSelection( array $selected ): array
    {
        $keys = array_slice( array_filter(
            $selected,
            static fn ( mixed $key ): bool => ( is_int( $key ) || ( is_string( $key ) && ctype_digit( $key ) ) ) && (int) $key > 0,
        ), 0, $this->maxSelection() * 2 );

        return array_slice( array_values( array_unique( array_map( 'intval', $keys ) ) ), 0, $this->maxSelection() );
    }

    /**
     * How many rows can be selected one by one (`tables.max_selection`, or
     * the largest page size times 50).
     *
     * @since 1.0.0
     *
     * @return int
     */
    public function maxSelection(): int
    {
        $configured = (int) config( 'artisanpack.ecommerce-admin-inertia.tables.max_selection', 0 );

        return $configured > 0 ? $configured : max( $this->perPageValues() ) * 50;
    }

    /**
     * Appends ":count rows skipped because you may not change them." to a
     * bulk action's message.
     *
     * @since 1.0.0
     *
     * @param  string  $message  The message.
     * @param  int     $denied   How many rows were skipped.
     *
     * @return string
     */
    public static function withDeniedNote( string $message, int $denied ): string
    {
        if ( $denied < 1 ) {
            return $message;
        }

        return trim( $message . ' ' . trans_choice( ':count row skipped because you may not change it.|:count rows skipped because you may not change them.', $denied, [ 'count' => $denied ] ) );
    }

    /**
     * The screen's query.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    abstract protected function query(): ResourceQuery;

    /**
     * The engine ability (`{resource}.{action}`) that opens the table.
     *
     * @since 1.0.0
     *
     * @return string
     */
    abstract protected function ability(): string;

    /**
     * The columns: `{ key, label, sortable?, class?, numeric?, component?,
     * value?(Model): mixed, export?(Model): mixed, exportable?, listed?,
     * labelHidden? }`.
     *
     * `component` names the client cell renderer (a key of the React or Vue
     * admin's `tableCells` registry); its `value` may then be an array of
     * props. Without one the cell is text.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    abstract protected function columns(): array;

    /**
     * The table's accessible caption.
     *
     * @since 1.0.0
     *
     * @return string
     */
    abstract protected function caption(): string;

    /**
     * The filters: `{ key, label, type, options?, apply?(Builder, mixed): void }`,
     * `type` one of {@see self::FILTER_TYPES}. `apply` is for filters the
     * query class doesn't know (a satellite's, for example).
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function filters(): array
    {
        return [];
    }

    /**
     * The bulk actions: `{ key, label, icon?, ability?, confirm?, download?,
     * handler(Builder $selection, ResourceTable $table): string|Response|null }`.
     *
     * A string result is shown as a success toast; a response (a download) is
     * returned as it is. `confirm` is the question asked first; an action with
     * one needs its token.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    protected function bulkActions(): array
    {
        return [];
    }

    /**
     * The route-name base of the screen's bulk and export routes, such as
     * `orders` for `orders.bulk` and `orders.export`, or null for none.
     *
     * @since 1.0.0
     *
     * @return string|null
     */
    protected function routeBase(): ?string
    {
        return null;
    }

    /**
     * The name a row's checkbox reads: "Select :row".
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The row.
     *
     * @return string
     */
    protected function rowLabel( Model $row ): string
    {
        return (string) $row->getKey();
    }

    /**
     * Extra data sent with each row, such as its URL.
     *
     * @since 1.0.0
     *
     * @param  Model  $row  The row.
     *
     * @return array<string, mixed>
     */
    protected function rowData( Model $row ): array
    {
        return [];
    }

    /**
     * The subject a bulk action's token is scoped to (a parent record, for
     * a table nested in a detail page).
     *
     * @since 1.0.0
     *
     * @param  string  $key  The action key.
     *
     * @return mixed
     */
    protected function bulkActionTokenSubject( string $key ): mixed
    {
        return null;
    }

    /**
     * The signed-in user.
     *
     * @since 1.0.0
     *
     * @return Authenticatable|null
     */
    protected function user(): ?Authenticatable
    {
        $user = auth()->user();

        return $user instanceof Authenticatable ? $user : null;
    }

    /**
     * The built-in "Export selection" bulk action, for a screen's
     * {@see self::bulkActions()}.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    protected function exportBulkAction(): array
    {
        return [
            'key'      => self::EXPORT_ACTION,
            'label'    => __( 'Export selection' ),
            'icon'     => 'download',
            'download' => true,
            'handler'  => fn ( Builder $selection ): Response => $this->export( $selection ),
        ];
    }

    /**
     * The rows on the requested page.
     *
     * @since 1.0.0
     *
     * @param  TableState  $state  The state.
     *
     * @return LengthAwarePaginator<int, Model>
     */
    protected function paginate( TableState $state ): LengthAwarePaginator
    {
        return $this->filteredQuery( $state )
            ->paginate( $this->perPageValue( $state ), [ '*' ], 'page', $state->page )
            ->withQueryString();
    }

    /**
     * One row of the table prop.
     *
     * @since 1.0.0
     *
     * @param  Model                             $row      The row.
     * @param  array<int, array<string, mixed>>  $columns  The listed columns.
     *
     * @return array<string, mixed>
     */
    protected function presentRow( Model $row, array $columns ): array
    {
        $cells = [];

        foreach ( $columns as $column ) {
            $cells[ $column['key'] ] = $this->cellValue( $row, $column );
        }

        return [
            ...$this->rowData( $row ),
            'key'   => (string) $row->getKey(),
            'label' => $this->rowLabel( $row ),
            'cells' => $cells,
        ];
    }

    /**
     * A cell's value: its `value` callback's result (or the attribute), with
     * dates localized and text cast to strings. An array is kept for a
     * column's cell component.
     *
     * @since 1.0.0
     *
     * @param  Model                 $row     The row.
     * @param  array<string, mixed>  $column  The column.
     *
     * @return mixed
     */
    protected function cellValue( Model $row, array $column ): mixed
    {
        try {
            $value = null !== $column['value'] ? ( $column['value'] )( $row ) : data_get( $row, $column['key'] );
        } catch ( Throwable $exception ) {
            report( $exception );

            return '';
        }

        if ( $value instanceof DateTimeInterface ) {
            return LocalizedDate::format( $value, __( 'M j, Y g:i A' ) );
        }

        if ( is_array( $value ) || null === $value ) {
            return $value ?? '';
        }

        return is_scalar( $value ) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * Applies a part's `ap.ecommerceAdminInertia.table.{screen}.{part}` filter.
     *
     * @since 1.0.0
     *
     * @param  string                $part   `columns`, `filters` or `bulkActions`.
     * @param  array<int, mixed>     $value  The definitions.
     *
     * @return array<int, mixed>
     */
    protected function applyTableFilter( string $part, array $value ): array
    {
        $screen = $this->screen();
        $camel  = Str::camel( $screen );

        /**
         * Filters an admin table's columns, filters or bulk actions.
         *
         * The hook name carries the screen (camelCase, then kebab case when
         * that differs) and the part: `ap.ecommerceAdminInertia.table.orders.columns`.
         *
         * @since 1.0.0
         *
         * @hook ap.ecommerceAdminInertia.table.{screen}.{part}
         *
         * @param  array<int, mixed>  $value  The definitions.
         * @param  ResourceTable      $table  The table.
         *
         * @return array<int, mixed>
         */
        $value = (array) applyFilters( 'ap.ecommerceAdminInertia.table.' . $camel . '.' . $part, $value, $this );

        if ( $camel === $screen ) {
            return $value;
        }

        return (array) applyFilters( 'ap.ecommerceAdminInertia.table.' . $screen . '.' . $part, $value, $this );
    }

    /**
     * Refuses the request with a 403.
     *
     * @since 1.0.0
     *
     * @return never
     */
    protected static function deny(): never
    {
        abort( 403, __( 'You are not allowed to do that.' ) );
    }

    /**
     * The query, built once.
     *
     * @since 1.0.0
     *
     * @return ResourceQuery
     */
    private function resourceQuery(): ResourceQuery
    {
        return $this->resourceQuery ??= $this->query();
    }

    /**
     * Runs a bulk action's handler.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $action     The action.
     * @param  Builder               $selection  The selected rows.
     *
     * @return Response|null
     */
    private function executeBulkAction( array $action, Builder $selection ): ?Response
    {
        $result = ( $action['handler'] )( $selection, $this );

        if ( $result instanceof Response ) {
            return $result;
        }

        if ( is_string( $result ) && '' !== $result ) {
            Toasts::success( $result );
        }

        return null;
    }

    /**
     * The URL of one of the screen's table routes, when registered.
     *
     * @since 1.0.0
     *
     * @param  string  $name  `bulk` or `export`.
     *
     * @return string|null
     */
    private function routeUrl( string $name ): ?string
    {
        $base = $this->routeBase();

        if ( null === $base || ! AdminRoutes::has( $base . '.' . $name ) ) {
            return null;
        }

        return AdminRoutes::url( $base . '.' . $name );
    }

    /**
     * The `apply` callbacks of filters the query class doesn't know.
     *
     * @since 1.0.0
     *
     * @return array<string, callable>
     */
    private function extensionFilterCallbacks(): array
    {
        $callbacks = [];

        foreach ( $this->filterDefinitions() as $filter ) {
            if ( null !== $filter['apply'] ) {
                $callbacks[ $filter['key'] ] = $filter['apply'];
            }
        }

        return $callbacks;
    }

    /**
     * A row's value for a column in an export.
     *
     * @since 1.0.0
     *
     * @param  Model                 $model   The row.
     * @param  array<string, mixed>  $column  The column.
     *
     * @return mixed
     */
    private function exportValue( Model $model, array $column ): mixed
    {
        try {
            return match ( true ) {
                null !== $column['export'] => ( $column['export'] )( $model ),
                null !== $column['value']  => ( $column['value'] )( $model ),
                default                    => data_get( $model, $column['key'] ),
            };
        } catch ( Throwable $exception ) {
            report( $exception );

            return '';
        }
    }

    /**
     * A value as a CSV cell: numbers kept, booleans as 1/0, dates as ATOM.
     * Formula prefixes are neutralized by {@see Csv::cell()}.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The value.
     *
     * @return float|int|string
     */
    private static function exportCell( mixed $value ): int|float|string
    {
        if ( is_int( $value ) || is_float( $value ) ) {
            return $value;
        }

        if ( is_bool( $value ) ) {
            return $value ? 1 : 0;
        }

        if ( $value instanceof DateTimeInterface ) {
            return $value->format( DATE_ATOM );
        }

        return is_scalar( $value ) || $value instanceof Stringable ? (string) $value : '';
    }

    /**
     * A filter value, validated against its definition.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $filter  The filter.
     * @param  mixed                 $value   The raw value.
     *
     * @return mixed
     */
    private static function normalizeFilterValue( array $filter, mixed $value ): mixed
    {
        $optionIds = array_column( $filter['options'], 'id' );

        return match ( $filter['type'] ) {
            'select', 'boolean' => is_scalar( $value ) && in_array( (string) $value, $optionIds, true ) ? (string) $value : null,
            'multiselect'       => array_values( array_intersect( $optionIds, array_map( 'strval', array_filter( (array) $value, 'is_scalar' ) ) ) ),
            'text'              => is_string( $value ) ? trim( mb_substr( $value, 0, ResourceQuery::MAX_SEARCH_LENGTH ) ) : null,
            'date-range'        => [
                'from' => self::validDate( is_array( $value ) ? ( $value['from'] ?? null ) : null ),
                'to'   => self::validDate( is_array( $value ) ? ( $value['to'] ?? null ) : null ),
            ],
            'number-range'      => [
                'min' => self::validNumber( is_array( $value ) ? ( $value['min'] ?? null ) : null ),
                'max' => self::validNumber( is_array( $value ) ? ( $value['max'] ?? null ) : null ),
            ],
            default             => null,
        };
    }

    /**
     * A number-range bound: up to 15 digits and 4 decimals, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return string|null
     */
    private static function validNumber( mixed $value ): ?string
    {
        if ( is_int( $value ) || is_float( $value ) ) {
            $value = (string) $value;
        }

        if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{1,15}(\.\d{1,4})?$/D', trim( $value ) ) ) {
            return null;
        }

        return trim( $value );
    }

    /**
     * A `Y-m-d` calendar date, or null.
     *
     * @since 1.0.0
     *
     * @param  mixed  $value  The raw value.
     *
     * @return string|null
     */
    private static function validDate( mixed $value ): ?string
    {
        if ( ! is_string( $value ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
            return null;
        }

        [ $year, $month, $day ] = array_map( 'intval', explode( '-', $value ) );

        return checkdate( $month, $day, $year ) ? $value : null;
    }
}
