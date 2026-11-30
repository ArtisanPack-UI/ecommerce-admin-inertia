/**
 * Resource table props (`Tables\ResourceTable::props()` on the server).
 *
 * @since 1.0.0
 */

/**
 * An option in the design system's shape (`Support\ControlOptions`).
 *
 * @since 1.0.0
 */
export interface ControlOption {
  value: string | number;
  label: string;
  description?: string | null;
  disabled?: boolean;
}

/**
 * A table column.
 *
 * @since 1.0.0
 */
export interface TableColumn {
  key: string;
  label: string;
  sortable: boolean;
  class: string;
  /** Aligns the column to the inline end. */
  numeric: boolean;
  /** The `tableCells` registry key that draws the cell, or null for text. */
  component: string | null;
  /** Keeps the label for screen readers only. */
  labelHidden: boolean;
}

/**
 * A table row: its key, the name its checkbox reads ("Select :row"), its
 * cells by column key, and any extra data the screen adds (such as `url`).
 *
 * @since 1.0.0
 */
export interface TableRow<TCells extends Record<string, unknown> = Record<string, unknown>> {
  key: string;
  label: string;
  cells: TCells;
  [extra: string]: unknown;
}

/**
 * A filter's type.
 *
 * @since 1.0.0
 */
export type TableFilterType =
  'select' | 'multiselect' | 'text' | 'boolean' | 'date-range' | 'number-range';

/**
 * A table filter.
 *
 * @since 1.0.0
 */
export interface TableFilter {
  key: string;
  label: string;
  type: TableFilterType;
  options: ControlOption[];
}

/**
 * A filter's value: a string (`select`, `boolean`, `text`), a list
 * (`multiselect`), or a range (`date-range`, `number-range`).
 *
 * @since 1.0.0
 */
export type TableFilterValue =
  | string
  | string[]
  | { from: string | null; to: string | null }
  | { min: string | null; max: string | null };

/**
 * A bulk action.
 *
 * @since 1.0.0
 */
export interface TableBulkAction {
  key: string;
  label: string;
  icon: string;
  /** The question to ask first; such an action is destructive and needs `token`. */
  confirm: string | null;
  /** The action answers with a file: post it outside Inertia. */
  download: boolean;
  /** The one-shot token for an action that confirms. */
  token: string | null;
}

/**
 * What the table shows, as the server understood the request.
 *
 * @since 1.0.0
 */
export interface TableState {
  search: string;
  filters: Record<string, TableFilterValue>;
  sort: string;
  direction: 'asc' | 'desc';
  perPage: number;
}

/**
 * The table's paging.
 *
 * @since 1.0.0
 */
export interface TablePagination {
  currentPage: number;
  lastPage: number;
  perPage: number;
  total: number;
  from: number | null;
  to: number | null;
  prevUrl: string | null;
  nextUrl: string | null;
}

/**
 * A resource table.
 *
 * @since 1.0.0
 */
export interface ResourceTableProps<
  TCells extends Record<string, unknown> = Record<string, unknown>,
> {
  screen: string;
  caption: string;
  columns: TableColumn[];
  rows: TableRow<TCells>[];
  filters: TableFilter[];
  bulkActions: TableBulkAction[];
  state: TableState;
  perPageValues: number[];
  filtersActive: boolean;
  filterCount: number;
  pagination: TablePagination;
  selection: {
    /** Whether rows can be selected (the user may run a bulk action). */
    selectable: boolean;
    /** The most rows that can be ticked one by one. */
    max: number;
  };
  urls: {
    /** `POST` bulk actions here. */
    bulk: string | null;
    /** `GET` the CSV export of the filtered table here. */
    export: string | null;
  };
}
