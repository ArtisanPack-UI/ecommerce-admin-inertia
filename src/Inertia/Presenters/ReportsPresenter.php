<?php

/**
 * Reports presenter.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */

declare( strict_types=1 );

namespace ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters;

use ArtisanPackUI\Ecommerce\Exceptions\ReportRangeException;
use ArtisanPackUI\Ecommerce\Registries\ReportRegistry;
use ArtisanPackUI\Ecommerce\Reports\ReportRange;
use ArtisanPackUI\Ecommerce\Reports\ReportRunner;
use ArtisanPackUI\Ecommerce\Support\MoneyFormatter;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Support\ReportPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Number;
use InvalidArgumentException;
use Throwable;

/**
 * One report on the shared report frame (spec §7.7): ported from
 * ecommerce-admin-livewire's `Livewire\Reports\Show`.
 *
 * The range and options live in the query string, as in Livewire, so a
 * report URL is shareable: `preset`, `from` and `to` (custom ranges only),
 * `interval`, `compare`, `metric` (sales), `sort` and `limit`. A preset
 * fills the dates; picking a preset goes to its entry in `presetQueries`,
 * which carries the interval change Livewire makes when the preset changes
 * (a year preset switches a daily interval to monthly, a preset of a month
 * or less switches a monthly one back to daily). Editing a date sends
 * `preset=custom`.
 *
 * Every value the screen prints is formatted here: KPIs, table cells, the
 * chart's geometry (the same as the Livewire SVG) and the bar list.
 *
 * @package    ArtisanPack_UI
 * @subpackage EcommerceAdminInertia
 *
 * @since      1.0.0
 */
final class ReportsPresenter
{
    /**
     * Date presets.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const PRESETS = [ 'today', 'yesterday', 'last-7-days', 'last-30-days', 'last-90-days', 'this-month', 'last-month', 'this-quarter', 'last-quarter', 'this-year', 'last-year', 'custom' ];

    /**
     * The default preset.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_PRESET = 'last-30-days';

    /**
     * The longest range, in days, that a preset resets a monthly interval
     * to daily for.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const SHORT_RANGE_DAYS = 31;

    /**
     * The value types the table right-aligns.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    public const NUMERIC_TYPES = [ 'int', 'money', 'percent', 'rate' ];

    /**
     * Why the report could not run, by field.
     *
     * @since 1.0.0
     *
     * @var array<string, array<int, string>>
     */
    private array $errors = [];

    /**
     * The report result, once per presenter.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>|null
     */
    private ?array $result = null;

    /**
     * Whether the report has run.
     *
     * @since 1.0.0
     *
     * @var bool
     */
    private bool $ran = false;

    /**
     * Creates the presenter.
     *
     * @since 1.0.0
     *
     * @param  string                                                                                                                       $report   The report key.
     * @param  array{preset: string, from: string, to: string, interval: string, compare: bool, metric: string, sort: string, limit: int}  $options  The normalized options.
     */
    public function __construct( private readonly string $report, private array $options )
    {
    }

    /**
     * The presenter for a request's query string.
     *
     * @since 1.0.0
     *
     * @param  string   $report   The report key.
     * @param  Request  $request  The request.
     *
     * @return self
     */
    public static function fromRequest( string $report, Request $request ): self
    {
        $string = static function ( string $key ) use ( $request ): string {
            $value = $request->query( $key );

            return is_scalar( $value ) ? trim( (string) $value ) : '';
        };
        $limit  = $string( 'limit' );
        $preset = $string( 'preset' );

        return new self( $report, self::normalize( [
            'preset'   => '' === $preset ? self::DEFAULT_PRESET : $preset,
            'from'     => $string( 'from' ),
            'to'       => $string( 'to' ),
            'interval' => $string( 'interval' ),
            'compare'  => $request->boolean( 'compare' ),
            'metric'   => '' === $string( 'metric' ) ? 'net' : $string( 'metric' ),
            'sort'     => $string( 'sort' ),
            'limit'    => ctype_digit( $limit ) ? (int) $limit : 0,
        ] ) );
    }

    /**
     * Fills the dates from a preset, as Livewire's mount does: an unknown
     * preset is the default, and a missing interval is the preset's default
     * (monthly for a year preset, daily otherwise). An interval the query
     * names is kept, so a daily year report stays daily.
     *
     * @since 1.0.0
     *
     * @param  array{preset: string, from: string, to: string, interval: string, compare: bool, metric: string, sort: string, limit: int}  $options  The options.
     *
     * @return array{preset: string, from: string, to: string, interval: string, compare: bool, metric: string, sort: string, limit: int}
     */
    public static function normalize( array $options ): array
    {
        if ( ! in_array( $options['preset'], self::PRESETS, true ) ) {
            $options['preset'] = self::DEFAULT_PRESET;
        }

        if ( ! in_array( $options['metric'], ReportPresenter::SALES_METRICS, true ) ) {
            $options['metric'] = 'net';
        }

        if ( '' === $options['interval'] ) {
            $options['interval'] = self::isYearPreset( $options['preset'] ) ? 'month' : 'day';
        }

        if ( 'custom' !== $options['preset'] ) {
            [ $options['from'], $options['to'] ] = self::presetRange( $options['preset'] );
        }

        return $options;
    }

    /**
     * Whether a preset covers a year, whose default interval is monthly.
     *
     * @since 1.0.0
     *
     * @param  string  $preset  Preset key.
     *
     * @return bool
     */
    public static function isYearPreset( string $preset ): bool
    {
        return in_array( $preset, [ 'this-year', 'last-year' ], true );
    }

    /**
     * Preset labels.
     *
     * @since 1.0.0
     *
     * @return array<string, string>
     */
    public static function presetLabels(): array
    {
        return [
            'today'        => __( 'Today' ),
            'yesterday'    => __( 'Yesterday' ),
            'last-7-days'  => __( 'Last 7 days' ),
            'last-30-days' => __( 'Last 30 days' ),
            'last-90-days' => __( 'Last 90 days' ),
            'this-month'   => __( 'This month' ),
            'last-month'   => __( 'Last month' ),
            'this-quarter' => __( 'This quarter' ),
            'last-quarter' => __( 'Last quarter' ),
            'this-year'    => __( 'This year' ),
            'last-year'    => __( 'Last year' ),
            'custom'       => __( 'Custom range' ),
        ];
    }

    /**
     * The first and last day of a preset, in the store time zone.
     *
     * @since 1.0.0
     *
     * @param  string                $preset  Preset key.
     * @param  CarbonImmutable|null  $today   Today (store time zone).
     *
     * @return array{0: string, 1: string}
     */
    public static function presetRange( string $preset, ?CarbonImmutable $today = null ): array
    {
        $today ??= CarbonImmutable::now( ReportRange::timezone() );

        [ $from, $to ] = match ( $preset ) {
            'today'        => [ $today, $today ],
            'yesterday'    => [ $today->subDay(), $today->subDay() ],
            'last-7-days'  => [ $today->subDays( 6 ), $today ],
            'last-90-days' => [ $today->subDays( 89 ), $today ],
            'this-month'   => [ $today->startOfMonth(), $today ],
            'last-month'   => [ $today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth() ],
            'this-quarter' => [ $today->startOfQuarter(), $today ],
            'last-quarter' => [ $today->subQuarterNoOverflow()->startOfQuarter(), $today->subQuarterNoOverflow()->endOfQuarter() ],
            'this-year'    => [ $today->startOfYear(), $today ],
            'last-year'    => [ $today->subYearNoOverflow()->startOfYear(), $today->subYearNoOverflow()->endOfYear() ],
            default        => [ $today->subDays( ReportRange::DEFAULT_DAYS - 1 ), $today ],
        };

        return [ $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) ];
    }

    /**
     * Whether there is nothing to report. Sales is empty only when neither
     * the range nor the compared period has orders or refunds, so a drop to
     * zero still shows; other reports when they have no rows and no
     * non-zero headline total.
     *
     * @since 1.0.0
     *
     * @param  string                     $report  Report key.
     * @param  array<string, mixed>       $result  Engine result.
     * @param  array<string, mixed>|null  $table   Table from {@see ReportPresenter::table()}.
     *
     * @return bool
     */
    public static function isEmpty( string $report, array $result, ?array $table ): bool
    {
        if ( 'sales' === $report ) {
            $quiet = static fn ( array $totals ): bool => 0 === (int) ( $totals['orders'] ?? 0 ) && 0 === (int) ( $totals['refunds'] ?? 0 );

            return $quiet( (array) ( $result['totals'] ?? [] ) ) && $quiet( (array) ( $result['previous']['totals'] ?? [] ) );
        }

        $figures = array_filter( (array) ( $result['totals'] ?? [] ), static fn ( mixed $value ): bool => is_int( $value ) && 0 !== $value );

        return ( null === $table || [] === $table['rows'] ) && [] === $figures;
    }

    /**
     * The page props.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $registry = app( ReportRegistry::class );
        $ranged   = $registry->get( $this->report )->ranged();
        $label    = (string) ( $registry->meta( $this->report )['label'] ?? $this->report );
        $result   = $this->run();
        $currency = (string) ( $result['currency'] ?? config( 'artisanpack.ecommerce.base_currency', 'USD' ) );
        $table    = null === $result ? null : ReportPresenter::table( $this->report, $result );
        $empty    = null !== $result && self::isEmpty( $this->report, $result, $table );
        $longer   = $ranged && $this->days() < 90;
        $query    = $this->query();
        $messages = array_merge( ...array_values( $this->errors ) );

        return [
            'report'        => $this->report,
            'label'         => $label,
            'description'   => __( 'Amounts are in :currency, the store\'s base currency.', [ 'currency' => $currency ] ),
            'currency'      => $currency,
            'ranged'        => $ranged,
            'tabs'          => $this->tabs(),
            'options'       => $this->options,
            'query'         => (object) $query,
            'presetQueries' => array_map( static fn ( array $preset ): object => (object) $preset, $this->presetQueries() ),
            'controls'      => [
                'presets'   => self::controlOptions( self::presetLabels() ),
                'intervals' => self::controlOptions( [ 'day' => __( 'Day' ), 'week' => __( 'Week' ), 'month' => __( 'Month' ) ] ),
                'metrics'   => 'sales' === $this->report ? self::controlOptions( ReportPresenter::salesMetricLabels() ) : [],
                'sorts'     => $this->sortOptions(),
                'limits'    => $this->limitOptions(),
            ],
            'exportUrl'     => null === $result ? null : AdminRoutes::url( 'reports.export', [ 'report' => $this->report, ...$this->exportQuery( $ranged ) ] ),
            'invalid'       => null === $result ? [
                'title'       => $messages[0] ?? __( 'This report could not be run.' ),
                'description' => count( $messages ) > 1 ? implode( ' ', array_slice( $messages, 1 ) ) : null,
                'fields'      => array_keys( $this->errors ),
            ] : null,
            'announcement'  => null === $result ? null : ( null === $result['range']
                ? __( ':report updated.', [ 'report' => $label ] )
                : __( ':report updated: :from to :to.', [ 'report' => $label, 'from' => $result['range']['from'], 'to' => $result['range']['to'] ] ) ),
            'notices'       => null === $result ? [] : $this->notices( $result, $currency ),
            'empty'         => $empty ? [
                'title'       => $ranged ? __( 'Nothing to report for this period.' ) : __( 'Nothing to report.' ),
                'description' => $longer ? __( 'Try a longer date range.' ) : null,
                'longer'      => $longer ? [
                    'label' => __( 'Last 90 days' ),
                    'url'   => AdminRoutes::url( 'reports.show', [ 'report' => $this->report, ...$this->presetQueries()['last-90-days'] ] ),
                ] : null,
            ] : null,
            'kpis'          => null === $result || $empty ? [] : $this->kpis( $result, $currency ),
            'chart'         => null === $result || $empty ? null : $this->chart( $result, $currency ),
            'table'         => null === $table || $empty ? null : $this->table( $table, $label, $currency ),
        ];
    }

    /**
     * The CSV export: the file name and its contents, or null when the
     * range is invalid.
     *
     * @since 1.0.0
     *
     * @return array{name: string, headers: array<int, string>, rows: array<int, array<int, string>>}|null
     */
    public function export(): ?array
    {
        $result = $this->run();

        if ( null === $result ) {
            return null;
        }

        [ $headers, $rows ] = ReportPresenter::csv( ReportPresenter::table( $this->report, $result ), (string) $result['currency'] );

        return [
            'name'    => sprintf(
                '%s-%s.csv',
                $this->report,
                null === $result['range'] ? Carbon::now()->format( 'Y-m-d' ) : $result['range']['from'] . '-to-' . $result['range']['to'],
            ),
            'headers' => $headers,
            'rows'    => $rows,
        ];
    }

    /**
     * Runs the report once, or records why it cannot.
     *
     * An unknown sort or limit value is dropped on its own; a valid one is
     * kept.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|null
     */
    private function run(): ?array
    {
        if ( $this->ran ) {
            return $this->result;
        }

        $this->ran = true;
        $report    = app( ReportRegistry::class )->get( $this->report );
        $range     = null;

        if ( $report->ranged() ) {
            $validator = Validator::make(
                [ 'from' => $this->options['from'], 'to' => $this->options['to'], 'interval' => $this->options['interval'] ],
                [
                    'from'     => [ 'required', 'date_format:Y-m-d' ],
                    'to'       => [ 'required', 'date_format:Y-m-d', 'after_or_equal:from' ],
                    'interval' => [ 'required', 'in:' . implode( ',', ReportRange::INTERVALS ) ],
                ],
                [ 'to.after_or_equal' => __( 'The end date must be on or after the start date.' ) ],
                [ 'from' => __( 'start date' ), 'to' => __( 'end date' ), 'interval' => __( 'interval' ) ],
            );

            if ( $validator->fails() ) {
                $this->errors = $validator->errors()->toArray();

                return null;
            }

            try {
                $range = ReportRange::make( $this->options['from'], $this->options['to'], $this->options['interval'], $this->options['compare'] );
            } catch ( ReportRangeException $exception ) {
                $this->errors = [ in_array( $exception->field, [ 'from', 'to', 'interval' ], true ) ? $exception->field : 'from' => [ $exception->getMessage() ] ];

                return null;
            } catch ( InvalidArgumentException ) {
                $this->errors = [ 'from' => [ __( 'Reports cover at most :days days. Choose a shorter range.', [ 'days' => ReportRange::MAX_DAYS ] ) ] ];

                return null;
            }
        }

        $given   = array_filter( [ 'sort' => '' === $this->options['sort'] ? null : $this->options['sort'], 'limit' => 0 === $this->options['limit'] ? null : $this->options['limit'] ], static fn ( $value ): bool => null !== $value );
        $options = Validator::make( $given, $report->optionRules() );

        if ( $options->fails() ) {
            foreach ( array_keys( $options->failed() ) as $field ) {
                unset( $given[ $field ] );
                $this->options[ $field ] = 'limit' === $field ? 0 : '';
            }

            $options = Validator::make( $given, $report->optionRules() );

            if ( $options->fails() ) {
                $this->options['sort']  = '';
                $this->options['limit'] = 0;

                return $this->result = app( ReportRunner::class )->run( $this->report, $range );
            }
        }

        return $this->result = app( ReportRunner::class )->run( $this->report, $range, array_intersect_key( $options->validated(), $report->optionRules() ) );
    }

    /**
     * The query string of the current options, without the defaults.
     * Dates are only sent for a custom range; a preset fills its own.
     * A year preset names a daily interval, since monthly is its default.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>|null  $options  The options; the current ones when null.
     *
     * @return array<string, int|string>
     */
    private function query( ?array $options = null ): array
    {
        $options ??= $this->options;

        return array_filter( [
            'preset'   => self::DEFAULT_PRESET === $options['preset'] ? null : $options['preset'],
            'from'     => 'custom' === $options['preset'] && '' !== $options['from'] ? $options['from'] : null,
            'to'       => 'custom' === $options['preset'] && '' !== $options['to'] ? $options['to'] : null,
            'interval' => 'day' === $options['interval'] && ! self::isYearPreset( $options['preset'] ) ? null : $options['interval'],
            'compare'  => $options['compare'] ? 1 : null,
            'metric'   => 'net' === $options['metric'] ? null : $options['metric'],
            'sort'     => '' === $options['sort'] ? null : $options['sort'],
            'limit'    => 0 === $options['limit'] ? null : $options['limit'],
        ], static fn ( mixed $value ): bool => null !== $value );
    }

    /**
     * The export link's query: a ranged report's preset is replaced by the
     * dates on screen, so a CSV taken after midnight (or after the month
     * turns) still matches the table it was taken from.
     *
     * @since 1.0.0
     *
     * @param  bool  $ranged  Whether the report takes a date range.
     *
     * @return array<string, int|string>
     */
    private function exportQuery( bool $ranged ): array
    {
        return $ranged ? $this->query( [ ...$this->options, 'preset' => 'custom' ] ) : $this->query();
    }

    /**
     * The query string each preset goes to from here: Livewire's
     * `updatedPreset`. A year preset makes a daily interval monthly; a
     * preset of a month or less makes a monthly interval daily. Custom
     * keeps the current dates.
     *
     * @since 1.0.0
     *
     * @return array<string, array<string, int|string>>
     */
    private function presetQueries(): array
    {
        $queries = [];

        foreach ( self::PRESETS as $preset ) {
            $options = [ ...$this->options, 'preset' => $preset ];

            if ( 'custom' !== $preset ) {
                [ $options['from'], $options['to'] ] = self::presetRange( $preset );

                if ( self::isYearPreset( $preset ) && 'day' === $options['interval'] ) {
                    $options['interval'] = 'month';
                } elseif ( 'month' === $options['interval'] && CarbonImmutable::parse( $options['from'] )->diffInDays( CarbonImmutable::parse( $options['to'] ) ) < self::SHORT_RANGE_DAYS ) {
                    $options['interval'] = 'day';
                }
            }

            $queries[ $preset ] = $this->query( $options );
        }

        return $queries;
    }

    /**
     * Days in the chosen range, or 0 when a date is missing or invalid.
     *
     * @since 1.0.0
     *
     * @return int
     */
    private function days(): int
    {
        try {
            return (int) CarbonImmutable::createFromFormat( '!Y-m-d', $this->options['from'] )->diffInDays( CarbonImmutable::createFromFormat( '!Y-m-d', $this->options['to'] ) ) + 1;
        } catch ( Throwable ) {
            return 0;
        }
    }

    /**
     * A link tab per report, without the dashboard's summary.
     *
     * @since 1.0.0
     *
     * @return array<int, array{key: string, label: string, url: string, current: bool}>
     */
    private function tabs(): array
    {
        $tabs = [];

        foreach ( app( ReportRunner::class )->available() as $available ) {
            if ( 'summary' === $available['key'] ) {
                continue;
            }

            $tabs[] = [
                'key'     => (string) $available['key'],
                'label'   => (string) $available['label'],
                'url'     => AdminRoutes::url( 'reports.show', [ 'report' => $available['key'] ] ),
                'current' => $available['key'] === $this->report,
            ];
        }

        return $tabs;
    }

    /**
     * The currency-conversion notices above the results.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $result    The report result.
     * @param  string                $currency  The base currency.
     *
     * @return array<int, array{key: string, color: string, icon: string, title: string, count: int}>
     */
    private function notices( array $result, string $currency ): array
    {
        $notices     = [];
        $converted   = (int) ( $result['notices']['converted_orders'] ?? 0 );
        $unconverted = (int) ( $result['notices']['unconverted_orders'] ?? 0 );

        if ( $converted > 0 ) {
            $notices[] = [
                'key'   => 'converted-orders',
                'color' => 'info',
                'icon'  => 'info',
                'title' => trans_choice(
                    ':count order was placed under a different base currency. It is converted to :currency at today\'s exchange rate, so its amount can change.|:count orders were placed under a different base currency. They are converted to :currency at today\'s exchange rate, so their amounts can change.',
                    $converted,
                    [ 'count' => $converted, 'currency' => $currency ],
                ),
                'count' => $converted,
            ];
        }

        if ( $unconverted > 0 ) {
            $notices[] = [
                'key'   => 'unconverted-orders',
                'color' => 'warning',
                'icon'  => 'triangle-alert',
                'title' => trans_choice(
                    ':count order is left out because there is no exchange rate from its base currency to :currency.|:count orders are left out because there is no exchange rate from their base currency to :currency.',
                    $unconverted,
                    [ 'count' => $unconverted, 'currency' => $currency ],
                ),
                'count' => $unconverted,
            ];
        }

        return $notices;
    }

    /**
     * The key figures, each with its change against the previous period
     * written out in words.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $result    The report result.
     * @param  string                $currency  The base currency.
     *
     * @return array<int, array{key: string, label: string, value: string, change: string|null, icon: string|null, tone: string|null, toneLabel: string|null}>
     */
    private function kpis( array $result, string $currency ): array
    {
        $kpis = [];

        foreach ( ReportPresenter::kpis( $this->report, $result ) as $kpi ) {
            $words = null;
            $icon  = null;

            if ( null !== $kpi['previous'] ) {
                $previous = self::display( $kpi['previous'], $kpi['type'], $currency );
                $change   = Number::format( abs( (float) $kpi['change'] ), maxPrecision: 1, locale: app()->getLocale() );
                $words    = match ( true ) {
                    null === $kpi['change'] => __( 'Previous period: :value', [ 'value' => $previous ] ),
                    $kpi['change'] > 0      => __( 'Up :change% from :value', [ 'change' => $change, 'value' => $previous ] ),
                    $kpi['change'] < 0      => __( 'Down :change% from :value', [ 'change' => $change, 'value' => $previous ] ),
                    default                 => __( 'Same as the previous period (:value)', [ 'value' => $previous ] ),
                };
                $icon     = match ( true ) {
                    null === $kpi['change'] => null,
                    $kpi['change'] > 0      => 'arrow-up-right',
                    $kpi['change'] < 0      => 'arrow-down-right',
                    default                 => 'minus',
                };
            }

            $kpis[] = [
                'key'       => $kpi['key'],
                'label'     => $kpi['label'],
                'value'     => self::display( $kpi['value'], $kpi['type'], $currency ),
                'change'    => $words,
                'icon'      => $icon,
                'tone'      => $kpi['tone'],
                'toneLabel' => match ( $kpi['tone'] ) {
                    'good'  => __( '(improvement)' ),
                    'bad'   => __( '(decline)' ),
                    default => null,
                },
            ];
        }

        return $kpis;
    }

    /**
     * The chart: a plot over time (the Livewire SVG's geometry) or a ranked
     * bar list, or null when the report has neither.
     *
     * @since 1.0.0
     *
     * @param  array<string, mixed>  $result    The report result.
     * @param  string                $currency  The base currency.
     *
     * @return array<string, mixed>|null
     */
    private function chart( array $result, string $currency ): ?array
    {
        $chart = ReportPresenter::chart( $this->report, $result, $this->options['metric'] );

        if ( null === $chart ) {
            return null;
        }

        if ( 'bar' === $chart['type'] ) {
            $bars = ReportPresenter::bars( $chart, $currency );

            return [] === $bars ? null : [
                'kind'    => 'bars',
                'title'   => $chart['title'],
                'summary' => $chart['summary'],
                'legend'  => [],
                'plot'    => null,
                'bars'    => $bars,
            ];
        }

        if ( [] === $chart['categories'] ) {
            return null;
        }

        $compared = count( $chart['series'] ) > 1;

        return [
            'kind'    => 'plot',
            'title'   => $chart['title'],
            'summary' => $chart['summary'],
            'legend'  => $compared ? [
                [ 'label' => __( 'This period' ), 'series' => 1 ],
                [ 'label' => __( 'Previous period' ), 'series' => 2 ],
            ] : [],
            'plot'    => ReportPresenter::plot( $chart, $currency ),
            'bars'    => [],
        ];
    }

    /**
     * The table with every cell formatted as Livewire prints it.
     *
     * The row header is the first column, or the product name on top
     * products (whose rank column is muted). Discounts and refunds carry a
     * minus sign and are muted. Low stock adds an action column.
     *
     * @since 1.0.0
     *
     * @param  array{columns: array<int, array<string, mixed>>, rows: array<int, array<string, mixed>>, totals: array<string, mixed>|null}  $table     The filtered table.
     * @param  string                                                                                                                     $label     The report label (the caption).
     * @param  string                                                                                                                     $currency  The base currency.
     *
     * @return array<string, mixed>
     */
    private function table( array $table, string $label, string $currency ): array
    {
        $columns  = array_values( $table['columns'] );
        $ranked   = 'top-products' === $this->report;
        $actions  = 'low-stock' === $this->report;
        $cells    = static fn ( array $row ): array => array_map(
            static fn ( array $column ): string => self::cell( $row[ $column['key'] ] ?? null, $column, $currency ),
            $columns,
        );
        $rows     = [];

        foreach ( array_values( $table['rows'] ) as $index => $row ) {
            $texts = $cells( $row );

            if ( $ranked && '—' === ( $texts[0] ?? null ) ) {
                $texts[0] = '';
            }

            $rows[] = [
                'key'    => $index,
                'indent' => (bool) ( $row['indent'] ?? false ),
                'cells'  => $texts,
                'action' => $actions && is_array( $row['action'] ?? null ) ? [
                    'label' => (string) $row['action']['label'],
                    'aria'  => (string) $row['action']['aria'],
                    'url'   => (string) $row['action']['url'],
                ] : null,
            ];
        }

        $totals = null;

        if ( null !== $table['totals'] ) {
            $totals = array_map(
                static fn ( string $text, int $index ): string => '—' === $text ? ( 0 === $index ? __( 'Totals' ) : '' ) : $text,
                $cells( (array) $table['totals'] ),
                array_keys( $columns ),
            );
        }

        return [
            'caption'   => $label,
            'columns'   => array_map( static fn ( array $column ): array => [
                'key'       => (string) $column['key'],
                'label'     => (string) $column['label'],
                'type'      => (string) $column['type'],
                'numeric'   => in_array( $column['type'], self::NUMERIC_TYPES, true ),
                'deduction' => (bool) ( $column['deduction'] ?? false ),
            ], $columns ),
            'rowHeader' => $ranked ? 1 : 0,
            'actions'   => $actions,
            'rows'      => $rows,
            'totals'    => $totals,
        ];
    }

    /**
     * Sort choices for the report, if it has any; the first is the report's default.
     *
     * @since 1.0.0
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function sortOptions(): array
    {
        $sorts = match ( $this->report ) {
            'top-products' => [ 'net_revenue' => __( 'Net revenue' ), 'units' => __( 'Units sold' ) ],
            'inventory'    => [ 'stock_value' => __( 'Stock value' ), 'available' => __( 'Available' ), 'on_hand' => __( 'On hand' ), 'reserved' => __( 'Reserved' ), 'name' => __( 'Name' ) ],
            default        => [],
        };

        return [] === $sorts ? [] : self::controlOptions( [ '' => __( 'Default' ), ...$sorts ] );
    }

    /**
     * Row-limit choices for the report, if it has any; the first (0) is the report's default.
     *
     * @since 1.0.0
     *
     * @return array<int, array{value: int, label: string}>
     */
    private function limitOptions(): array
    {
        $limits = match ( $this->report ) {
            'top-products'           => [ 10, 25, 50, 100 ],
            'inventory', 'low-stock' => [ 100, 250, 500, 1000 ],
            default                  => [],
        };

        if ( [] === $limits ) {
            return [];
        }

        return [
            [ 'value' => 0, 'label' => __( 'Default' ) ],
            ...array_map( static fn ( int $count ): array => [ 'value' => $count, 'label' => Number::format( $count, locale: app()->getLocale() ) ], $limits ),
        ];
    }

    /**
     * Labels by value as control options.
     *
     * @since 1.0.0
     *
     * @param  array<string, string>  $labels  Labels by value.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private static function controlOptions( array $labels ): array
    {
        $options = [];

        foreach ( $labels as $value => $label ) {
            $options[] = [ 'value' => (string) $value, 'label' => $label ];
        }

        return $options;
    }

    /**
     * A value as the screen prints it: money in the currency, counts in the
     * app locale, an em dash for nothing.
     *
     * @since 1.0.0
     *
     * @param  mixed   $value     The value.
     * @param  string  $type      The column type.
     * @param  string  $currency  The base currency.
     *
     * @return string
     */
    private static function display( mixed $value, string $type, string $currency ): string
    {
        if ( null === $value || '' === $value ) {
            return '—';
        }

        return match ( $type ) {
            'money' => MoneyFormatter::format( (int) $value, $currency ),
            'int'   => Number::format( (int) $value, locale: app()->getLocale() ),
            default => ReportPresenter::plain( $value, $type, $currency ),
        };
    }

    /**
     * A table cell: deductions above zero carry a minus sign (U+2212).
     *
     * @since 1.0.0
     *
     * @param  mixed                 $value     The value.
     * @param  array<string, mixed>  $column    The column.
     * @param  string                $currency  The base currency.
     *
     * @return string
     */
    private static function cell( mixed $value, array $column, string $currency ): string
    {
        $text = self::display( $value, (string) $column['type'], $currency );

        return ( $column['deduction'] ?? false ) && is_numeric( $value ) && $value > 0 ? '−' . $text : $text;
    }
}
