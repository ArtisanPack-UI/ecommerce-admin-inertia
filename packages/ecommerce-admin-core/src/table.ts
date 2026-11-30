/**
 * Client helpers for resource tables.
 *
 * The server owns the rows, sorting, filters and paging; the client keeps
 * the selection and sends the table state back with bulk actions and
 * exports, under the query-string names ecommerce-admin-livewire uses
 * (`q`, `filters`, `sort`, `dir`, `per_page`).
 *
 * @since 1.0.0
 */

import type { ResourceTableProps, TableFilterValue, TableState } from './types/table';

/**
 * The response header an export carries when it was cut short: its row count.
 *
 * @since 1.0.0
 */
export const EXPORT_LIMIT_HEADER = 'X-Ecommerce-Admin-Export-Limit';

/**
 * The state of a "select every row on this page" checkbox.
 *
 * @since 1.0.0
 */
export type PageSelectionState = 'checked' | 'unchecked' | 'indeterminate';

/**
 * The table state as query parameters, leaving out empty values.
 *
 * @since 1.0.0
 *
 * @param state - The state.
 * @returns `{ q?, filters?, sort, dir, per_page }`.
 */
export function tableQuery(state: TableState): Record<string, unknown> {
  const query: Record<string, unknown> = {
    sort: state.sort,
    dir: state.direction,
    per_page: state.perPage,
  };

  if ('' !== state.search.trim()) {
    query.q = state.search;
  }

  const filters = Object.fromEntries(
    Object.entries(state.filters).filter(([, value]) => !isEmptyFilterValue(value)),
  );

  if (Object.keys(filters).length > 0) {
    query.filters = filters;
  }

  return query;
}

/**
 * Whether a filter value counts as "not set", as the server's
 * `ResourceQuery::isEmptyValue()` decides.
 *
 * @since 1.0.0
 *
 * @param value - The value.
 * @returns True for null, blank strings, empty lists and ranges with no ends.
 */
export function isEmptyFilterValue(value: TableFilterValue | null | undefined): boolean {
  if (null === value || undefined === value) {
    return true;
  }

  if ('string' === typeof value) {
    return '' === value.trim();
  }

  if (Array.isArray(value)) {
    return 0 === value.length;
  }

  return Object.values(value).every((end) => null === end || '' === end);
}

/**
 * The state after clicking a column's sort button: ascending first, then
 * descending on a second click, as the Livewire admin sorts.
 *
 * @since 1.0.0
 *
 * @param state - The current state.
 * @param column - The column key.
 * @returns The new state, back on page one.
 */
export function toggleSort(state: TableState, column: string): TableState {
  const direction = state.sort === column && 'asc' === state.direction ? 'desc' : 'asc';

  return { ...state, sort: column, direction };
}

/**
 * The `aria-sort` value of a column.
 *
 * @since 1.0.0
 *
 * @param state - The state.
 * @param column - The column key.
 * @returns `ascending`, `descending` or `none`.
 */
export function ariaSort(state: TableState, column: string): 'ascending' | 'descending' | 'none' {
  if (state.sort !== column) {
    return 'none';
  }

  return 'asc' === state.direction ? 'ascending' : 'descending';
}

/**
 * The sort icon of a column: `chevrons-up-down`, `arrow-up` or `arrow-down`.
 *
 * @since 1.0.0
 *
 * @param state - The state.
 * @param column - The column key.
 * @returns The design system icon name.
 */
export function sortIcon(
  state: TableState,
  column: string,
): 'chevrons-up-down' | 'arrow-up' | 'arrow-down' {
  if (state.sort !== column) {
    return 'chevrons-up-down';
  }

  return 'asc' === state.direction ? 'arrow-up' : 'arrow-down';
}

/**
 * The state of the page's "select all" checkbox.
 *
 * @since 1.0.0
 *
 * @param pageKeys - The keys of the rows on the page.
 * @param selected - The selected keys.
 * @returns The checkbox state.
 */
export function pageSelectionState(
  pageKeys: string[],
  selected: Array<string | number>,
): PageSelectionState {
  if (0 === pageKeys.length) {
    return 'unchecked';
  }

  const chosen = new Set(selected.map(String));
  const count = pageKeys.filter((key) => chosen.has(key)).length;

  if (0 === count) {
    return 'unchecked';
  }

  return count === pageKeys.length ? 'checked' : 'indeterminate';
}

/**
 * The selection after toggling the page's "select all" checkbox: every row
 * on the page added (up to the cap), or every row on the page removed.
 *
 * @since 1.0.0
 *
 * @param pageKeys - The keys of the rows on the page.
 * @param selected - The selected keys.
 * @param checked - Whether the checkbox is now checked.
 * @param max - The most rows that can be selected one by one.
 * @returns The new selection.
 */
export function togglePageSelection(
  pageKeys: string[],
  selected: string[],
  checked: boolean,
  max: number = Number.POSITIVE_INFINITY,
): string[] {
  if (!checked) {
    return selected.filter((key) => !pageKeys.includes(key));
  }

  return [...new Set([...selected, ...pageKeys])].slice(0, max);
}

/**
 * Whether to offer "Select all :count matching rows": the whole page is
 * selected and more rows match.
 *
 * @since 1.0.0
 *
 * @param count - How many rows are selected.
 * @param pageCount - How many rows the page shows.
 * @param total - How many rows match.
 * @param allMatching - Whether every matching row is already selected.
 * @returns True to offer it.
 */
export function offersSelectAll(
  count: number,
  pageCount: number,
  total: number,
  allMatching: boolean,
): boolean {
  return !allMatching && pageCount > 0 && count >= pageCount && total > count;
}

/**
 * The body of a bulk action request.
 *
 * @since 1.0.0
 *
 * @param table - The table.
 * @param action - The action key.
 * @param selected - The selected keys (ignored when `allMatching`).
 * @param allMatching - Whether every matching row is selected.
 * @returns The body to `POST` to `table.urls.bulk`.
 */
export function bulkActionBody(
  table: Pick<ResourceTableProps, 'state' | 'bulkActions'>,
  action: string,
  selected: string[],
  allMatching: boolean,
): Record<string, unknown> {
  const token = table.bulkActions.find((candidate) => candidate.key === action)?.token ?? null;

  return {
    ...tableQuery(table.state),
    action,
    selected: allMatching ? [] : selected,
    all_matching: allMatching,
    ...(null === token ? {} : { token }),
  };
}

/**
 * The row count of an export that was cut short, or null for a full export.
 *
 * @since 1.0.0
 *
 * @param headers - The export response's headers.
 * @returns The number of rows it holds when cut short.
 */
export function exportLimit(headers: { get(name: string): string | null }): number | null {
  const value = headers.get(EXPORT_LIMIT_HEADER);
  const limit = null === value ? Number.NaN : Number.parseInt(value, 10);

  return Number.isFinite(limit) && limit > 0 ? limit : null;
}

/**
 * The region and postal-code labels of an address form for a country.
 *
 * @since 1.0.0
 *
 * @param labels - The form's `localityLabels`.
 * @param country - The chosen country code.
 * @returns The labels.
 */
export function localityLabelsFor(
  labels: Record<string, { region: string; postal_code: string }>,
  country: string | null | undefined,
): { region: string; postal_code: string } {
  const code = (country ?? '').toUpperCase();

  return labels[code] ?? labels['*'] ?? { region: '', postal_code: '' };
}
