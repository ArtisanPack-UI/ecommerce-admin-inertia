/**
 * The reports screen's props (`EcommerceAdmin/Reports/Show`).
 *
 * @since 1.0.0
 */

import type { AdminPageProps } from './shared';
import type { ControlOption } from './table';

/**
 * A date preset.
 *
 * @since 1.0.0
 */
export type ReportPreset =
  | 'today'
  | 'yesterday'
  | 'last-7-days'
  | 'last-30-days'
  | 'last-90-days'
  | 'this-month'
  | 'last-month'
  | 'this-quarter'
  | 'last-quarter'
  | 'this-year'
  | 'last-year'
  | 'custom';

/**
 * A bucket size.
 *
 * @since 1.0.0
 */
export type ReportInterval = 'day' | 'week' | 'month';

/**
 * The report's range and options, normalized by the server. For a preset,
 * `from` and `to` are the preset's dates.
 *
 * @since 1.0.0
 */
export interface ReportOptions {
  preset: ReportPreset;
  /** `Y-m-d`. */
  from: string;
  /** `Y-m-d`. */
  to: string;
  /** As sent: an unknown interval makes the report invalid. */
  interval: string;
  compare: boolean;
  /** The sales metric the chart plots. */
  metric: string;
  /** `''` is the report's default. */
  sort: string;
  /** `0` is the report's default. */
  limit: number;
}

/**
 * A report's query string, without the defaults: what the screen sends to
 * `reports.show` (and `reports.export`). Change one option by merging it
 * into `query`; pick a preset with its entry in `presetQueries`; editing a
 * date sends `preset: 'custom'` with both dates.
 *
 * @since 1.0.0
 */
export interface ReportQuery {
  preset?: ReportPreset;
  from?: string;
  to?: string;
  /**
   * Left out for the preset's default (monthly for a year preset, daily
   * otherwise); a year preset sends `day` to stay daily.
   */
  interval?: string;
  compare?: 1;
  metric?: string;
  sort?: string;
  limit?: number;
}

/**
 * A link tab to a report.
 *
 * @since 1.0.0
 */
export interface ReportTab {
  key: string;
  label: string;
  url: string;
  /** Marks the tab `aria-current="page"`. */
  current: boolean;
}

/**
 * The report's select options. Empty lists hide their control; date
 * controls (presets, dates, interval, compare) show only when `ranged`.
 *
 * @since 1.0.0
 */
export interface ReportControls {
  presets: ControlOption[];
  intervals: ControlOption[];
  /** Sales only. */
  metrics: ControlOption[];
  /** The first (`''`) is the report's default. */
  sorts: ControlOption[];
  /** The first (`0`) is the report's default. */
  limits: ControlOption[];
}

/**
 * Why the report could not run: shown as a warning alert in place of the
 * results, with Export disabled.
 *
 * @since 1.0.0
 */
export interface ReportInvalid {
  title: string;
  description: string | null;
  /** The controls at fault (`from`, `to`, `interval`): mark them invalid. */
  fields: string[];
}

/**
 * A currency-conversion notice above the results.
 *
 * @since 1.0.0
 */
export interface ReportNotice {
  key: 'converted-orders' | 'unconverted-orders';
  color: 'info' | 'warning';
  /** A design-system (Lucide) icon name. */
  icon: string;
  title: string;
  count: number;
}

/**
 * Nothing to report: the empty state, with a longer range to try.
 *
 * @since 1.0.0
 */
export interface ReportEmpty {
  title: string;
  description: string | null;
  longer: { label: string; url: string } | null;
}

/**
 * A key figure. The change is in words, so it does not rely on colour.
 *
 * @since 1.0.0
 */
export interface ReportKpi {
  key: string;
  label: string;
  value: string;
  /** "Up 20% from $100.00", or null without a previous period. */
  change: string | null;
  /** `arrow-up-right`, `arrow-down-right` or `minus`, or null. */
  icon: string | null;
  /** Colours the icon: good news (green) or bad (red). */
  tone: 'good' | 'bad' | 'flat' | null;
  /** Visually hidden "(improvement)" or "(decline)", or null. */
  toneLabel: string | null;
}

/**
 * The plot of a chart over time: the design system's chart geometry, the
 * same the Livewire admin draws. Coordinates are strings with one decimal.
 * The x axis keeps about eight category labels; `marks` has one focusable
 * column per category.
 *
 * @since 1.0.0
 */
export interface ReportPlot {
  type: 'area' | 'line';
  width: number;
  height: number;
  left: string;
  right: string;
  tickX: string;
  labelY: string;
  ticks: Array<{ y: string; textY: string; label: string }>;
  categories: Array<{ x: string; label: string }>;
  legend: Array<{ name: string; series: number; value: null }>;
  marks: Array<{
    index: number;
    series: number;
    x: string;
    y: string;
    width: string;
    height: string;
    title: string;
    body: string;
    /** The column's accessible name. */
    label: string;
    anchorX: string;
    anchorY: string;
  }>;
  lines: Array<{ series: number; d: string }>;
  areas: Array<{ series: number; d: string }>;
  points: Array<{
    index: number;
    x: string;
    top: string;
    bottom: string;
    dots: Array<{ series: number; cx: string; cy: string }>;
  }>;
}

/**
 * One bar of a ranked list.
 *
 * @since 1.0.0
 */
export interface ReportBar {
  name: string;
  value: string;
  /** The bar's length, 0–100, as a share of the largest value. */
  percent: number;
}

/**
 * The chart: a plot over time, or a ranked bar list. `summary` names the
 * chart for screen readers and captions it.
 *
 * @since 1.0.0
 */
export interface ReportChart {
  kind: 'plot' | 'bars';
  /** An `h2`. */
  title: string;
  summary: string;
  /** This period and the previous one, when compared; else empty. */
  legend: Array<{ label: string; series: number }>;
  plot: ReportPlot | null;
  bars: ReportBar[];
}

/**
 * A table column.
 *
 * @since 1.0.0
 */
export interface ReportColumn {
  key: string;
  label: string;
  type: 'text' | 'int' | 'money' | 'percent' | 'rate' | string;
  /** Right-aligned, LTR digits. */
  numeric: boolean;
  /** Discounts and refunds: muted, with a minus sign. */
  deduction: boolean;
}

/**
 * A table row: one formatted cell per column.
 *
 * @since 1.0.0
 */
export interface ReportRow {
  key: number;
  /** A variant under its product (top products). */
  indent: boolean;
  cells: string[];
  /** The low-stock row's link to adjust its stock, or null. */
  action: { label: string; aria: string; url: string } | null;
}

/**
 * The report's table, the chart's data equivalent.
 *
 * @since 1.0.0
 */
export interface ReportTable {
  /** The table's visually hidden caption and card title. */
  caption: string;
  columns: ReportColumn[];
  /** The column that is each row's header (`th scope="row"`). */
  rowHeader: number;
  /** Whether rows carry an `action` column. */
  actions: boolean;
  rows: ReportRow[];
  /** The totals row's cells, or null. */
  totals: string[] | null;
}

/**
 * The props of one report.
 *
 * @since 1.0.0
 */
export interface ReportProps {
  report: string;
  label: string;
  /** The page header's description: the base currency. */
  description: string;
  currency: string;
  /** Whether the report has a date range (inventory does not). */
  ranged: boolean;
  tabs: ReportTab[];
  options: ReportOptions;
  query: ReportQuery;
  /** The query each preset goes to from the current options. */
  presetQueries: Record<ReportPreset, ReportQuery>;
  controls: ReportControls;
  /**
   * The CSV download, or null while the range is invalid. A ranged report's
   * link carries the dates on screen as a custom range.
   */
  exportUrl: string | null;
  invalid: ReportInvalid | null;
  /** What the live region reads after the report updates, or null. */
  announcement: string | null;
  notices: ReportNotice[];
  empty: ReportEmpty | null;
  kpis: ReportKpi[];
  chart: ReportChart | null;
  table: ReportTable | null;
}

/**
 * The page props of `EcommerceAdmin/Reports/Show`.
 *
 * @since 1.0.0
 */
export type ReportPageProps = AdminPageProps<ReportProps>;
