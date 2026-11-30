import {
  EXPORT_LIMIT_HEADER,
  ariaSort,
  bulkActionBody,
  exportLimit,
  isEmptyFilterValue,
  localityLabelsFor,
  offersSelectAll,
  pageSelectionState,
  sortIcon,
  tableQuery,
  togglePageSelection,
  toggleSort,
} from '../src';
import type { TableState } from '../src';

const state: TableState = {
  search: '',
  filters: {},
  sort: 'name',
  direction: 'asc',
  perPage: 25,
};

describe('tableQuery', () => {
  it('sends sort, direction and page size, leaving out an empty search and empty filters', () => {
    expect(tableQuery(state)).toEqual({ sort: 'name', dir: 'asc', per_page: 25 });
  });

  it('sends the search and the filters that are set', () => {
    expect(
      tableQuery({
        ...state,
        search: 'mug',
        filters: {
          status: 'paid',
          tags: [],
          placed: { from: '2026-01-01', to: null },
          total: { min: null, max: null },
          note: '  ',
        },
      }),
    ).toEqual({
      sort: 'name',
      dir: 'asc',
      per_page: 25,
      q: 'mug',
      filters: { status: 'paid', placed: { from: '2026-01-01', to: null } },
    });
  });
});

describe('isEmptyFilterValue', () => {
  it.each([
    [null, true],
    [undefined, true],
    ['', true],
    ['x', false],
    [[], true],
    [['a'], false],
    [{ from: null, to: '' }, true],
    [{ min: '1', max: null }, false],
  ])('%j → %s', (value, empty) => {
    expect(isEmptyFilterValue(value as never)).toBe(empty);
  });
});

describe('sorting', () => {
  it('sorts ascending first, then descending on a second click', () => {
    expect(toggleSort(state, 'email')).toMatchObject({ sort: 'email', direction: 'asc' });
    expect(toggleSort(state, 'name')).toMatchObject({ sort: 'name', direction: 'desc' });
    expect(toggleSort({ ...state, direction: 'desc' }, 'name')).toMatchObject({ direction: 'asc' });
  });

  it('reports aria-sort and the sort icon', () => {
    expect(ariaSort(state, 'name')).toBe('ascending');
    expect(ariaSort({ ...state, direction: 'desc' }, 'name')).toBe('descending');
    expect(ariaSort(state, 'email')).toBe('none');
    expect(sortIcon(state, 'name')).toBe('arrow-up');
    expect(sortIcon({ ...state, direction: 'desc' }, 'name')).toBe('arrow-down');
    expect(sortIcon(state, 'email')).toBe('chevrons-up-down');
  });
});

describe('selection', () => {
  it('works out the page checkbox from the selected keys', () => {
    expect(pageSelectionState([], ['1'])).toBe('unchecked');
    expect(pageSelectionState(['1', '2'], [])).toBe('unchecked');
    expect(pageSelectionState(['1', '2'], [1])).toBe('indeterminate');
    expect(pageSelectionState(['1', '2'], ['1', 2, '9'])).toBe('checked');
  });

  it('adds or removes the whole page, keeping other pages and the cap', () => {
    expect(togglePageSelection(['3', '4'], ['1', '3'], true)).toEqual(['1', '3', '4']);
    expect(togglePageSelection(['3', '4'], ['1', '3'], true, 2)).toEqual(['1', '3']);
    expect(togglePageSelection(['3', '4'], ['1', '3', '4'], false)).toEqual(['1']);
  });

  it('offers select-all only when the page is selected and more rows match', () => {
    expect(offersSelectAll(25, 25, 80, false)).toBe(true);
    expect(offersSelectAll(10, 25, 80, false)).toBe(false);
    expect(offersSelectAll(25, 25, 25, false)).toBe(false);
    expect(offersSelectAll(25, 25, 80, true)).toBe(false);
    expect(offersSelectAll(0, 0, 0, false)).toBe(false);
  });
});

describe('bulkActionBody', () => {
  const table = {
    state: { ...state, filters: { status: 'paid' } },
    bulkActions: [
      {
        key: 'archive',
        label: 'Archive',
        icon: 'archive',
        confirm: null,
        download: false,
        token: null,
      },
      {
        key: 'delete',
        label: 'Delete',
        icon: 'trash',
        confirm: 'Sure?',
        download: false,
        token: 'tok',
      },
    ],
  };

  it('sends the selection and the table state', () => {
    expect(bulkActionBody(table, 'archive', ['1', '2'], false)).toEqual({
      sort: 'name',
      dir: 'asc',
      per_page: 25,
      filters: { status: 'paid' },
      action: 'archive',
      selected: ['1', '2'],
      all_matching: false,
    });
  });

  it('sends every matching row instead of keys, with the action token', () => {
    expect(bulkActionBody(table, 'delete', ['1'], true)).toMatchObject({
      selected: [],
      all_matching: true,
      token: 'tok',
    });
  });
});

describe('exportLimit', () => {
  it('reads the cut-short header', () => {
    expect(exportLimit(new Headers({ [EXPORT_LIMIT_HEADER]: '10000' }))).toBe(10000);
    expect(exportLimit(new Headers())).toBeNull();
    expect(exportLimit(new Headers({ [EXPORT_LIMIT_HEADER]: 'many' }))).toBeNull();
  });
});

describe('localityLabelsFor', () => {
  const labels = {
    US: { region: 'State', postal_code: 'ZIP code' },
    '*': { region: 'State / region', postal_code: 'Postal code' },
  };

  it("picks the country's labels, or the default", () => {
    expect(localityLabelsFor(labels, 'us')).toEqual(labels.US);
    expect(localityLabelsFor(labels, 'FR')).toEqual(labels['*']);
    expect(localityLabelsFor(labels, null)).toEqual(labels['*']);
    expect(localityLabelsFor({}, 'US')).toEqual({ region: '', postal_code: '' });
  });
});
