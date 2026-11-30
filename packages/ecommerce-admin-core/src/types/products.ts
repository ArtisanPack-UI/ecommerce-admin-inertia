/**
 * The product screens' props: the products list
 * (`EcommerceAdmin/Products/Index`), the product form
 * (`EcommerceAdmin/Products/Form`) with its type panels, and the CSV import
 * (`EcommerceAdmin/Products/Import`).
 *
 * @since 1.0.0
 */

import type { TimelineProps } from './activity';
import type { MoneyProps } from './common';
import type { PickerFieldProps, ProductTypeWarningProps } from './forms';
import type { AdminPageProps } from './shared';
import type { ControlOption, ResourceTableProps } from './table';

/**
 * The products list's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface ProductsTableCells extends Record<string, unknown> {
  /** `productThumb` cell: the featured image, or null for the placeholder named `label`. */
  image: { url: string | null; alt: string; label: string };
  /** `productName` cell: the name linking to `url`, with the variant count or the SKU below. */
  name: { name: string; url: string | null; variants: string | null; sku: string | null };
  /** `productType` cell: an outline badge, or a warning badge (`missing`) with `type` and `warning`. */
  type: { type: string; label: string; missing: boolean; warning: string | null };
  /** `productStatus` cell: a dotted badge. */
  status: {
    value: 'draft' | 'active' | 'archived' | string;
    label: string;
    color: 'success' | 'warning' | 'neutral';
  };
  /** `productPrice` cell: one price, a range (`range`), or `empty` ("No price"). */
  price: { min: MoneyProps | null; max: MoneyProps | null; range: boolean; empty: string | null };
  /**
   * `productStock` cell: units available (summed over variants). At zero or
   * below show an "Out of stock" badge, keeping a negative count beside it;
   * untracked stock shows `label` ("Not tracked").
   */
  stock: { tracked: boolean; available: number; outOfStock: boolean; label: string };
  /** `productFeatured` cell: a star named by `label`. */
  featured: { featured: boolean; label: string };
}

/**
 * The category and tag choices of the inline bulk actions.
 *
 * Draw `inlineActions` beside the category and tag selects (and not in the
 * bulk bar), posting the bulk action with `category_id` or `tag_id`.
 *
 * @since 1.0.0
 */
export interface ProductsBulkOptions {
  categories: ControlOption[];
  tags: ControlOption[];
  inlineActions: string[];
}

/**
 * The products list's props.
 *
 * @since 1.0.0
 */
export type ProductsIndexPageProps = AdminPageProps<{
  table: ResourceTableProps<ProductsTableCells>;
  bulkOptions: ProductsBulkOptions;
  canCreate: boolean;
  canImport: boolean;
  urls: {
    /** The new-product form, or null without `product.create`. */
    create: string | null;
    /** The import screen, or null for users who may neither create nor update products. */
    import: string | null;
    /** `GET` with the table's query for the filtered catalog CSV (a download; see `exportLimit()`). */
    exportCatalog: string | null;
  };
}>;

/**
 * A price row of the product form. Base rows (one per enabled currency) have
 * `scheduled` false; scheduled rows have a start, an end, or both.
 *
 * @since 1.0.0
 */
export interface ProductPriceRow {
  /** A row key for the client's `key`. */
  _uid: string;
  currency: string;
  /** Minor units, or null for no price in this currency. */
  price_amount: number | null;
  compare_at_amount: number | null;
  cost_amount: number | null;
  /** `YYYY-MM-DDTHH:mm`, or empty. */
  starts_at: string;
  ends_at: string;
  scheduled: boolean;
}

/**
 * A gallery image: a media-library item or a URL.
 *
 * @since 1.0.0
 */
export interface ProductGalleryRow {
  /** A row key for the client's `key` (and `previews.gallery`). */
  uid: string;
  /** The saved image's id, or null for a new one. */
  id: number | null;
  media_id: number | null;
  image_url: string;
  alt_text: string;
}

/**
 * The linked-products relation types.
 *
 * @since 1.0.0
 */
export type ProductRelationType = 'upsell' | 'cross_sell' | 'related';

/**
 * The product form's fields, under the names validation errors use. Post
 * them all back to `urls.save`.
 *
 * @since 1.0.0
 */
export interface ProductFormValues {
  name: string;
  slug: string;
  type: string;
  shortDescription: string;
  description: string;
  status: 'draft' | 'active' | 'archived';
  /** `YYYY-MM-DDTHH:mm`, or empty. */
  publishedAt: string;
  prices: ProductPriceRow[];
  sku: string;
  barcode: string;
  trackInventory: boolean;
  quantity: number | null;
  /** The quantity the page opened with; send it back unchanged (the save applies the difference). */
  quantityLoaded: number;
  /** Required when a saved product's quantity changes. */
  stockReason: string;
  /**
   * The one-time token a save that changes stock (the product's or a
   * variant's) spends; null for a new product. Opaque: it carries the
   * signed `quantityLoaded` and each saved variant's `stock_loaded`, which
   * the save checks row by row (removing variants is fine). Send it back
   * unchanged. After a
   * save, reset the form from the reloaded page's `form` (fresh
   * `quantityLoaded`, `stock_loaded` and token): a second stock save with
   * the old values is refused ("That action was already submitted").
   */
  stockToken: string | null;
  allowBackorder: boolean;
  lowStockThreshold: number | null;
  weight: number | string | null;
  weightUnit: string;
  length: number | string | null;
  width: number | string | null;
  height: number | string | null;
  dimUnit: string;
  isTaxable: boolean;
  taxClassKey: string;
  categoryIds: number[];
  /** Tag names; new names are created on save (for users who may create products). */
  tagNames: string[];
  isFeatured: boolean;
  catalogPosition: number | string | null;
  featuredMediaId: number | null;
  featuredImageUrl: string;
  gallery: ProductGalleryRow[];
  relations: Record<ProductRelationType, number[]>;
  /** The type panel's state (see the panel's `state`). */
  panelState: Record<string, unknown>;
}

/**
 * A product form tab.
 *
 * @since 1.0.0
 */
export type ProductFormTab =
  | 'general'
  | 'pricing'
  | 'inventory'
  | 'shipping'
  | 'tax'
  | 'organization'
  | 'linked'
  | 'media'
  | 'panel'
  | 'activity';

/**
 * A type panel (`ProductTypePanelRegistry::present()`).
 *
 * Draw it with the component registered under `component` in the
 * `productTypePanels` registry, editing `form.panelState` (which starts as
 * `state`). Its errors arrive under `panelState.*`.
 *
 * @since 1.0.0
 */
export interface ProductTypePanelProps<
  TState extends Record<string, unknown> = Record<string, unknown>,
  TProps extends Record<string, unknown> = Record<string, unknown>,
> {
  type: string;
  component: string;
  label: string;
  state: TState;
  props: TProps;
}

/**
 * A linked-products list.
 *
 * @since 1.0.0
 */
export interface ProductRelationList {
  type: ProductRelationType;
  label: string;
  hint: string;
  products: Array<{ id: number; name: string; sku: string | null }>;
}

/**
 * The product form's props.
 *
 * @since 1.0.0
 */
export type ProductFormPageProps = AdminPageProps<{
  /** The saved product, or null on the new-product form. */
  product: { id: number; name: string; type: string; title: string; savedAt: string | null } | null;
  /** "New product" or "Edit …". */
  title: string;
  form: ProductFormValues;
  /** The product's type is not installed, or the user may not update it: disable every field. */
  readOnly: boolean;
  canWrite: boolean;
  typeWarning: ProductTypeWarningProps | null;
  tabs: ProductFormTab[];
  tabLabels: Record<ProductFormTab, string>;
  /** The type panels by type: every type with a panel on the new-product form, the product's own type when editing. */
  panels: Record<string, ProductTypePanelProps>;
  /** Every registered type; a type outside it shows the "no settings panel" notice. */
  panelTypes: string[];
  options: {
    types: ControlOption[];
    statuses: ControlOption[];
    taxClasses: ControlOption[];
    weightUnits: ControlOption[];
    dimUnits: ControlOption[];
    /** The enabled currencies, store currency first. */
    currencies: string[];
  };
  baseCurrency: string;
  /** The types that keep stock of their own; others hide the stock fields. */
  stockTypes: string[];
  /** Without `inventory.adjust` the stock fields are read-only. */
  canAdjustStock: boolean;
  mediaLibrary: boolean;
  /** Saved images' thumbnails: the featured image, and gallery rows by `uid`. */
  previews: { featured: string | null; gallery: Record<string, string> };
  categoryPicker: PickerFieldProps;
  /** The linked-products picker (the product itself excluded). */
  productPicker: PickerFieldProps;
  relationLists: ProductRelationList[];
  maxRelations: number;
  /** The Activity tab, on a saved product. */
  timeline: TimelineProps | null;
  urls: {
    index: string | null;
    /** `POST` (new product) or `PUT` (saved product) the form here. */
    save: string;
    timeline: string | null;
  };
}>;

/**
 * A variable product's attribute value.
 *
 * @since 1.0.0
 */
export interface VariableAttributeValue {
  /** A client id that variants point at until saved; required, unique across all values. */
  uid: string;
  id: number | null;
  value: string | null;
  label: string;
  /** A colour (`#hex` or a name) or an image path, or empty. */
  swatch: string;
}

/**
 * A variable product's attribute.
 *
 * @since 1.0.0
 */
export interface VariableAttribute {
  /** A client id that variants point at until saved; required and unique. */
  uid: string;
  id: number | null;
  key: string;
  label: string;
  /** Used to make variants. */
  is_variation: boolean;
  values: VariableAttributeValue[];
}

/**
 * A variable product's variant row.
 *
 * @since 1.0.0
 */
export interface VariableVariant {
  /** The saved variant's id, or null for a new one. */
  id: number | null;
  name: string;
  sku: string;
  /** Attribute uid → value uid. */
  options: Record<string, string>;
  /** Minor units per enabled currency, or null. */
  prices: Record<string, number | string | null>;
  stock: number | string | null;
  /**
   * The stock the page opened with (null for a new variant; required for a
   * saved one). Send it back unchanged; the form's `stockToken` is signed
   * over it.
   */
  stock_loaded: number | null;
  image_media_id: number | null;
  image_url: string;
}

/**
 * The `variable` panel's state.
 *
 * @since 1.0.0
 */
export interface VariablePanelState extends Record<string, unknown> {
  attributes: VariableAttribute[];
  variants: VariableVariant[];
  /** Required when a saved variant's stock changes. */
  stock_reason: string;
}

/**
 * The `variable` panel's props.
 *
 * @since 1.0.0
 */
export interface VariablePanelProps extends Record<string, unknown> {
  currencies: string[];
  baseCurrency: string;
  /** Most variants a product may have. */
  maxVariants: number;
  /** Generating more new variants than this asks first. */
  confirmAbove: number;
  canAdjustStock: boolean;
  mediaLibrary: boolean;
  /** Saved variants' image thumbnails by variant id. */
  previews: Record<string, string>;
}

/**
 * A `digital` panel file row.
 *
 * @since 1.0.0
 */
export interface DigitalPanelFile {
  id: number | null;
  label: string;
  /** A saved file's version can't be cleared; bumping it tells past buyers. */
  version: string;
  is_streaming_only: boolean;
  is_archived: boolean;
  source: 'path' | 'media';
  disk: string | null;
  path: string;
  media_id: number | null;
}

/**
 * The `digital` panel's state.
 *
 * @since 1.0.0
 */
export interface DigitalPanelState extends Record<string, unknown> {
  files: DigitalPanelFile[];
  /** Empty uses the store default; 0 means no cap. */
  download_limit: string;
  download_expiry_days: string;
  licensing_enabled: boolean;
  activations_limit: string;
  license_expires_in_days: string;
}

/**
 * The `digital` panel's props.
 *
 * @since 1.0.0
 */
export interface DigitalPanelProps extends Record<string, unknown> {
  /** Chosen media files' names and sizes, by media id. */
  mediaDetails: Record<string, { name: string; size: string | null }>;
  mediaLibrary: boolean;
  diskOptions: ControlOption[];
  defaultDisk: string;
  defaultLimit: number;
  defaultExpiry: number;
}

/**
 * A `children` panel row (grouped and bundled products).
 *
 * @since 1.0.0
 */
export interface ChildrenPanelRow {
  uid?: string;
  product_id: number | null;
  /** A variant id, or empty for the product itself. Clear it when the product changes. */
  variant_id: string;
  quantity: number | string;
}

/**
 * The `children` panel's state.
 *
 * @since 1.0.0
 */
export interface ChildrenPanelState extends Record<string, unknown> {
  children: ChildrenPanelRow[];
}

/**
 * The `children` panel's props.
 *
 * @since 1.0.0
 */
export interface ChildrenPanelProps extends Record<string, unknown> {
  /** The product picker for each row (the product itself excluded). */
  picker: PickerFieldProps;
  /** The picked products' variants, by product id. */
  variantOptions: Record<string, ControlOption[]>;
  /** `GET` a product's variants (`{ options }`), with `{product}` replaced by its id. */
  variantsUrl: string | null;
  maxChildren: number;
}

/**
 * The `products.variants` JSON response.
 *
 * @since 1.0.0
 */
export interface ProductVariantsResponse {
  options: ControlOption[];
}

/**
 * A product import's step.
 *
 * @since 1.0.0
 */
export type ProductImportStep =
  'upload' | 'mapping' | 'checked' | 'queued' | 'running' | 'completed' | 'failed';

/**
 * A dry-run row.
 *
 * @since 1.0.0
 */
export interface ProductImportReportRow {
  /** The row's line in the file. */
  line: number;
  /** `create`, `update`, `create-variant`, `update-variant`, … or `error`. */
  action: string;
  label?: string;
  error?: string;
  [key: string]: unknown;
}

/**
 * The product import screen's props.
 *
 * While `step` is `queued` or `running`, poll `urls.progress` every five
 * seconds and reload the page when the status changes.
 *
 * @since 1.0.0
 */
export type ProductImportPageProps = AdminPageProps<{
  step: ProductImportStep;
  import: {
    id: string;
    fileName: string;
    status: Exclude<ProductImportStep, 'upload'>;
    headers: string[];
    total: number;
    processed: number;
    counts: { created?: number; updated?: number; failed?: number };
    message: string | null;
    /** Failed rows in the error report. */
    errors: number;
    canResume: boolean;
  } | null;
  /** The column per header, in file order (`''` skips it); post it back as `mapping`. */
  mapping: string[];
  columnOptions: ControlOption[];
  /** Map at least one of these so rows can be matched. */
  keyColumns: string[];
  /** The file's first row, each cell cut to 80 characters. */
  sample: string[];
  reportCounts: { create?: number; update?: number; error?: number };
  reportErrors: ProductImportReportRow[];
  /** The first 100 rows that will be imported. */
  reportPreview: ProductImportReportRow[];
  /** Post with "Import" as `token`; one use. */
  applyToken: string | null;
  /** Post with "Resume" as `token`; one use. */
  resumeToken: string | null;
  progress: number;
  /** For the live region: changes at quarter marks only. */
  announcement: string;
  /** Rows whose stock columns were skipped (no `inventory.adjust`). */
  stockSkipped: number;
  /** Warn before importing that stock columns will be skipped. */
  stockWarning: boolean;
  maxRows: number;
  maxUploadMb: number;
  /** The file input's `accept`. */
  accept: string;
  urls: {
    index: string | null;
    show: string | null;
    /** `POST` the file as multipart `csv`. */
    upload: string | null;
    sample: string | null;
    /** `POST` `mapping`. */
    check: string | null;
    /** `POST`: back to the column matching. */
    mapping: string | null;
    /** `POST` `token`. */
    apply: string | null;
    /** `POST` `token`. */
    resume: string | null;
    /** `DELETE`. */
    discard: string | null;
    /** `GET`: the error report CSV. */
    errors: string | null;
    /** `GET`: {@link ProductImportProgress}. */
    progress: string | null;
  };
}>;

/**
 * The polled `products.import.progress` response.
 *
 * @since 1.0.0
 */
export interface ProductImportProgress {
  status: Exclude<ProductImportStep, 'upload'>;
  processed: number;
  total: number;
  progress: number;
  announcement: string;
  /** Still `queued` or `running`: keep polling. */
  active: boolean;
}
