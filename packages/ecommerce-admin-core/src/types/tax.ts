/**
 * The tax screen's props (`EcommerceAdmin/Tax/Index`).
 *
 * @since 1.0.0
 */

import type { AdminPageProps } from './shared';
import type { ControlOption, ResourceTableProps, TableRow } from './table';

/**
 * The active tax provider. When it is not the built-in manual provider
 * (`manual` false) the rates on the page are not used: show `title` and
 * `description` as a warning instead of an info alert.
 *
 * @since 1.0.0
 */
export interface TaxProviderProps {
  key: string;
  label: string;
  manual: boolean;
  title: string;
  description: string | null;
}

/**
 * What uses a tax class.
 *
 * @since 1.0.0
 */
export interface TaxClassUsage {
  rates: number;
  products: number;
  methods: number;
}

/**
 * A tax class row.
 *
 * @since 1.0.0
 */
export interface TaxClassRow {
  id: number;
  /** Fixed once created. */
  key: string;
  label: string;
  usage: TaxClassUsage;
  /** "1 rate · 0 products · 0 shipping methods". */
  usageSummary: string;
  labels: { edit: string; delete: string };
  urls: {
    /** PUT `label`. */
    update: string | null;
    /** GET the delete confirmation ({@link TaxClassDeletion}). */
    delete: string | null;
  };
}

/**
 * The values a rate's form or row posts.
 *
 * @since 1.0.0
 */
export interface TaxRateForm {
  tax_class_key: string;
  country_code: string;
  region_code: string;
  postal_pattern: string;
  /** The rate in the engine's units (see `PERCENT_SCALE`); null while empty. */
  rate_ubps: number | null;
  label: string;
  is_compound: boolean;
  is_shipping_taxable: boolean;
  priority: number;
  is_active: boolean;
}

/**
 * The rates table's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface TaxRatesTableCells extends Record<string, unknown> {
  class: string;
  /** `taxRateCountry`: the code, read out as the name. */
  country: { code: string; name: string };
  /** `taxRateCode`: null reads as a muted dash ("All"). */
  region: { code: string | null };
  /** `taxRateCode`. */
  postal: { code: string | null };
  /** Such as `8.875%`. */
  rate: string;
  label: string;
  /** `taxRateFlag`. */
  compound: { value: boolean };
  /** `taxRateFlag`. */
  shipping: { value: boolean };
  priority: string;
  /** `taxRateActive`. */
  active: { active: boolean; label: string };
  /** `taxRateActions`: draw from the row's `labels` and `urls`. */
  actions: Record<string, never>;
}

/**
 * A rates table row: the values the row's edit controls start from, the
 * update URL and its action names. Deleting a rate runs the table's `delete`
 * bulk action on that row alone.
 *
 * @since 1.0.0
 */
export type TaxRateRow = TableRow<TaxRatesTableCells> & {
  form: TaxRateForm;
  labels: { edit: string; delete: string };
  urls: {
    /** PUT a {@link TaxRateForm}. */
    update: string | null;
  };
};

/**
 * The tax page's props.
 *
 * @since 1.0.0
 */
export type TaxPageProps = AdminPageProps<{
  provider: TaxProviderProps;
  /** By label. */
  classes: TaxClassRow[];
  classOptions: ControlOption[];
  countryOptions: ControlOption[];
  table: ResourceTableProps<TaxRatesTableCells>;
  /** A new rate's values, prefilled from the class and country filters. */
  newRate: TaxRateForm;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  /** Offer "Download rates CSV". */
  hasRates: boolean;
  import: {
    maxRows: number;
    maxRowsHint: string;
    maxUploadKb: number;
    /** The CSV columns, in file order. */
    columns: string[];
    urls: {
      /** POST `rates_csv` (multipart) for a {@link TaxImportReport}. */
      check: string;
      /** POST `rates_csv` (multipart) and the report's `token`. */
      store: string;
      /** GET a sample file. */
      sample: string;
    };
  };
  urls: {
    /** POST a {@link TaxRateForm}. */
    storeRate: string;
    /** POST `key`, `label`. */
    storeClass: string;
    /** GET the filtered rates in the import format (send the table query). */
    downloadRates: string;
  };
}>;

/**
 * A tax class's delete confirmation. A blocked class offers only "Keep class".
 *
 * @since 1.0.0
 */
export interface TaxClassDeletion {
  id: number;
  key: string;
  title: string;
  blocked: boolean;
  message: { title: string | null; description: string };
  /** Null when blocked. */
  token: string | null;
  /** DELETE `token`. */
  url: string;
}

/**
 * The dry run of a rates CSV. Nothing changed; apply it by posting the same
 * file with `token` (bound to the file).
 *
 * @since 1.0.0
 */
export interface TaxImportReport {
  total: number;
  create: number;
  update: number;
  invalid: number;
  /** `create` + `update`. */
  importCount: number;
  /** The first rows with errors. */
  rows: Array<{ line: number; summary: string; errors: string[] }>;
  title: string;
  description: string | null;
  /** "And N more rows with errors.", or null. */
  moreRows: string | null;
  /** "Import N rates", or null when nothing would be imported. */
  applyLabel: string | null;
  /** Null when nothing would be imported. */
  token: string | null;
}
