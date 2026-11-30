/**
 * The dashboard's props (`EcommerceAdmin/Dashboard`).
 *
 * @since 1.0.0
 */

import type { BroadcastReload, MoneyProps, StatusBadgeProps } from './common';
import type { AdminPageProps } from './shared';

/**
 * One key figure.
 *
 * @since 1.0.0
 */
export interface DashboardKpi {
  key: 'sales-today' | 'sales-30-days' | 'awaiting-fulfillment' | 'low-stock' | 'pending-reviews';
  /** Whether to emphasize it (orders waiting to ship). */
  emphasis: boolean;
  label: string;
  value: string;
  description: string;
  url: string | null;
  /** A design-system (Lucide) icon name. */
  icon: string;
  /** The link's visually hidden text: "Label: value. Description". */
  accessibleName: string;
}

/**
 * The sales sparkline's geometry, on a `width`×`height` viewBox.
 *
 * @since 1.0.0
 */
export interface SparklineChart {
  width: number;
  height: number;
  baseline: number;
  /** The line's path data. */
  line: string;
  /** The filled area's path data. */
  area: string;
  /** The best day's dot and label, or null when nothing sold. */
  best: {
    x: number;
    y: number;
    labelX: number;
    labelY: number;
    anchor: 'start' | 'end';
    label: string;
  } | null;
}

/**
 * The 30-day sales widget.
 *
 * @since 1.0.0
 */
export interface DashboardSalesProps {
  /** Daily totals in major units, oldest first. */
  values: number[];
  total: string;
  chart: SparklineChart;
  axis: { start: string; end: string };
  /** The figure's caption, also its text alternative. */
  summary: string;
  url: string | null;
}

/**
 * One low-stock row.
 *
 * @since 1.0.0
 */
export interface DashboardLowStockRow {
  id: number;
  label: string;
  sku: string | null;
  /** The inventory screen searched to the SKU, or null. */
  url: string | null;
  available: number;
  threshold: number;
  outOfStock: boolean;
  /** The level bar, 0–100 in steps of 10. */
  level: number;
  levelColor: 'error' | 'warning';
}

/**
 * The lowest-stock widget.
 *
 * @since 1.0.0
 */
export interface DashboardLowStockProps {
  viewAllUrl: string | null;
  rows: DashboardLowStockRow[];
}

/**
 * One recent order.
 *
 * @since 1.0.0
 */
export interface DashboardRecentOrder {
  id: number;
  number: string;
  url: string | null;
  /** ISO 8601. */
  placedAt: string | null;
  placedAtFormatted: string | null;
  /** The customer's name, else the order email, else null. */
  customer: string | null;
  status: StatusBadgeProps | null;
  fulfillment: StatusBadgeProps | null;
  total: MoneyProps | null;
}

/**
 * The recent-orders widget.
 *
 * @since 1.0.0
 */
export interface DashboardRecentOrdersProps {
  viewAllUrl: string | null;
  /** The table's caption. */
  caption: string;
  rows: DashboardRecentOrder[];
}

/**
 * One dashboard widget. Core widgets use their key as `component`; others
 * are drawn by the component registered under `component` in the
 * `dashboardWidgets` client registry.
 *
 * @since 1.0.0
 */
export type DashboardWidget =
  | {
      key: string;
      label: string;
      width: 'full' | 'half';
      component: 'kpis';
      props: { items: DashboardKpi[] };
    }
  | {
      key: string;
      label: string;
      width: 'full' | 'half';
      component: 'sales';
      props: DashboardSalesProps;
    }
  | {
      key: string;
      label: string;
      width: 'full' | 'half';
      component: 'low-stock';
      props: DashboardLowStockProps;
    }
  | {
      key: string;
      label: string;
      width: 'full' | 'half';
      component: 'recent-orders';
      props: DashboardRecentOrdersProps;
    }
  | {
      key: string;
      label: string;
      width: 'full' | 'half';
      component: string;
      props: Record<string, unknown>;
    };

/**
 * A section of links, for a role that sees no widget.
 *
 * @since 1.0.0
 */
export interface DashboardLinkSection {
  key: string;
  label: string;
  items: Array<{ key: string; label: string; icon: string; url: string }>;
}

/**
 * The dashboard's own props.
 *
 * @since 1.0.0
 */
export interface DashboardProps {
  /** Today's date in the store time zone, for the page header. */
  today: string;
  /** A store with no products and no orders: show the welcome card. */
  firstRun: boolean;
  /** "Add your first product", when the welcome card shows and the user may. */
  createUrl: string | null;
  importUrl: string | null;
  /** Links for a role that sees no widget (empty otherwise). */
  sections: DashboardLinkSection[];
  widgets: DashboardWidget[];
  /** What to reload on each admin broadcast (empty when real-time is off). */
  broadcasts: BroadcastReload[];
}

/**
 * The dashboard page's props.
 *
 * @since 1.0.0
 */
export type DashboardPageProps = AdminPageProps<DashboardProps>;
