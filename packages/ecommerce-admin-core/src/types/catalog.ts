/**
 * The catalog list screens' props: categories
 * (`EcommerceAdmin/Categories/Index`), tags (`EcommerceAdmin/Tags/Index`),
 * inventory (`EcommerceAdmin/Inventory/Index`), digital files
 * (`EcommerceAdmin/DigitalFiles/Index`), license keys
 * (`EcommerceAdmin/LicenseKeys/Index`) and reviews
 * (`EcommerceAdmin/Reviews/Index`), with the JSON their dialogs and drawers
 * load.
 *
 * @since 1.0.0
 */

import type { TimeProps } from './activity';
import type { StatusBadgeProps } from './common';
import type { PickerFieldProps, ProductTypeWarningProps } from './forms';
import type { AdminPageProps } from './shared';
import type { ControlOption, ResourceTableProps } from './table';

// Categories.

/**
 * A row of the category tree, in display order.
 *
 * @since 1.0.0
 */
export interface CategoryTreeRow {
  id: number;
  parentId: number | null;
  name: string;
  slug: string;
  icon: string | null;
  /** 0 for a top-level category; for `aria-level`, add one. */
  depth: number;
  /** The depth, capped at 8, for the indent. */
  indent: number;
  first: boolean;
  last: boolean;
  /** Its place among its siblings (`aria-posinset`). */
  position: number;
  /** How many siblings it has (`aria-setsize`). */
  siblings: number;
  /** How many subcategories it has. */
  children: number;
  /** "1 subcategory", or null without any. */
  childrenLabel: string | null;
  products: number;
  /** "2 products". */
  productsLabel: string;
  labels: { add: string; up: string; down: string; edit: string; delete: string };
  urls: {
    /** `GET` the edit form (`CategoryForm`); null without `product.update`. */
    edit: string | null;
    /** `POST` `direction` (-1 up, 1 down); null without `product.update`. */
    move: string | null;
    /** `GET` the delete confirmation (`CategoryDeletion`); null without `product.delete`. */
    delete: string | null;
  };
}

/**
 * The category form's fields.
 *
 * @since 1.0.0
 */
export interface CategoryFormValues {
  name: string;
  slug: string;
  parent_id: number | null;
  description: string;
  icon: string;
  image_media_id: number | null;
}

/**
 * The category tree's props.
 *
 * @since 1.0.0
 */
export type CategoriesPageProps = AdminPageProps<{
  tree: CategoryTreeRow[];
  total: number;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  /** Every category, indented by depth, for a new category's parent. */
  parentOptions: ControlOption[];
  /** Whether the media library is installed, for the image choice. */
  mediaLibrary: boolean;
  /** The media modal's context for the image. */
  mediaContext: string;
  urls: {
    /** `POST` the `CategoryFormValues` of a new category. */
    store: string;
  };
}>;

/**
 * A category's edit form (`GET categories/{category}/edit`).
 *
 * @since 1.0.0
 */
export interface CategoryForm {
  id: number;
  values: CategoryFormValues;
  /** The parent choices, without the category and its descendants. */
  parentOptions: ControlOption[];
  /** The saved image's thumbnail. */
  imageUrl: string | null;
  /** `PUT` the `CategoryFormValues`. */
  url: string;
}

/**
 * A category's delete confirmation (`GET categories/{category}/delete`).
 *
 * @since 1.0.0
 */
export interface CategoryDeletion {
  id: number;
  title: string;
  /** How many subcategories it has; with any, ask where they go. */
  children: number;
  /** Its parent ("Up to …"); null at the top level, where "parent" and "top" are one choice. */
  parent: { id: number; name: string } | null;
  /** The categories subcategories may move under (`children_target` `other`). */
  targetOptions: ControlOption[];
  /** The row to focus once it is deleted; null when the tree will be empty. */
  focusAfter: number | null;
  token: string;
  /** `DELETE` `token`, and with subcategories `children_target` (`parent`, `top` or `other`) and `children_target_id`. */
  url: string;
}

// Tags.

/**
 * The tags list's cells.
 *
 * @since 1.0.0
 */
export interface TagsTableCells extends Record<string, unknown> {
  name: string;
  slug: string;
  /** `tagProducts` cell: the count, linking to the products list filtered by the tag. */
  products: { count: number; url: string | null; label: string };
  /** `tagActions` cell. */
  actions: {
    /** `PATCH` `name` and `slug`; null without `product.update`. */
    renameUrl: string | null;
    /** Whether Delete is offered (the bulk `delete` action on the row). */
    deletable: boolean;
    labels: { rename: string; delete: string };
  };
}

/**
 * The tags list's props.
 *
 * Merge sends `merge_target_id` with the bulk action and needs the token
 * `urls.merge` answers for that target.
 *
 * @since 1.0.0
 */
export type TagsPageProps = AdminPageProps<{
  table: ResourceTableProps<TagsTableCells>;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  /** The tag to merge into. */
  mergeTarget: PickerFieldProps;
  productsUrl: string | null;
  urls: {
    /** `POST` `name`. */
    store: string;
    /** `GET` with `target` for its `TagMergeConfirmation`. */
    merge: string;
  };
}>;

/**
 * The merge confirmation for a target tag.
 *
 * @since 1.0.0
 */
export interface TagMergeConfirmation {
  confirm: string;
  token: string;
}

// Inventory.

/**
 * The inventory list's cells.
 *
 * @since 1.0.0
 */
export interface InventoryTableCells extends Record<string, unknown> {
  /** `inventoryItem` cell. */
  item: {
    name: string;
    /** The product's form. */
    url: string | null;
    variant: string | null;
    /** Set when the product's type is not installed: the stock is read only. */
    readOnly: ProductTypeWarningProps | null;
    /** False shows "Not tracked". */
    tracked: boolean;
  };
  sku: string;
  on_hand: string;
  reserved: string;
  /** `inventoryAvailable` cell, with the Out of stock or Low stock flag. */
  available: { available: number; stock: 'out' | 'low' | null };
  /** `inventoryThreshold` cell. */
  threshold: {
    threshold: number | null;
    /** `PATCH` `threshold` (empty clears it); null when it can't be changed. */
    url: string | null;
    labels: { field: string; edit: string };
  };
  /** `inventoryBackorder` cell: a switch, disabled without `url`. */
  backorder: {
    allowed: boolean;
    /** `PATCH` `allow_backorder`. */
    url: string | null;
    /** Its hidden name: "backorders of …". */
    label: string;
  };
  /** `inventoryActions` cell. */
  actions: {
    /** `GET` the `InventoryAdjustment`; null when the stock can't be changed. */
    adjustUrl: string | null;
    label: string;
  };
}

/**
 * The inventory list's props.
 *
 * @since 1.0.0
 */
export type InventoryPageProps = AdminPageProps<{
  table: ResourceTableProps<InventoryTableCells>;
  canAdjust: boolean;
  /** "Bulk adjust from CSV": post `file`, `mode` and `reason` multipart. */
  bulk: {
    maxRows: number;
    maxUploadKb: number;
    /** `POST` for the `InventoryBulkReport` (JSON); changes nothing. */
    checkUrl: string;
    /** `POST` the same fields with the report's `token`. */
    applyUrl: string;
  };
}>;

/**
 * The Adjust dialog (`GET inventory/{item}/adjust`).
 *
 * @since 1.0.0
 */
export interface InventoryAdjustment {
  id: number;
  title: string;
  onHand: number;
  reserved: number;
  available: number;
  /** "On hand: 1. Reserved: 1. Available: 0." */
  levels: string;
  token: string;
  /** `POST` `mode` (`delta` or `set`), `quantity`, `reason` and `token`. */
  url: string;
}

/**
 * A row of a checked bulk adjustment.
 *
 * @since 1.0.0
 */
export interface InventoryBulkReportRow {
  /** The file's line. */
  line: number;
  sku: string;
  /** The product (and variant). */
  label: string;
  /** Null when the SKU matched nothing or the user may not adjust that item. */
  onHand: number | null;
  change: number | null;
  result: number | null;
  /** Why the row will be skipped. */
  error: string | null;
}

/**
 * A checked bulk adjustment.
 *
 * @since 1.0.0
 */
export interface InventoryBulkReport {
  rows: InventoryBulkReportRow[];
  valid: number;
  skipped: number;
  summary: string;
  skips: string | null;
  /** The apply button's label; null when nothing would change. */
  apply: string | null;
  /** The apply token, bound to this file, mode and reason. */
  token: string | null;
}

// Digital files.

/**
 * The digital files list's cells.
 *
 * @since 1.0.0
 */
export interface DigitalFilesTableCells extends Record<string, unknown> {
  /** `digitalFileProduct` cell: the product (or "product — variant"). */
  product: { label: string; url: string | null; deleted: boolean };
  label: string;
  version: string;
  /** `disk:path`, or the media library file. */
  file: string;
  /** `digitalFileStatus` cell. */
  status: { status: 'offered' | 'streaming' | 'archived'; label: string };
  updated: string;
  /** `digitalFileActions` cell. */
  actions: {
    /** `GET` the `DigitalFileForm`; null without `digitalFile.update`. */
    editUrl: string | null;
    deletable: boolean;
    labels: { edit: string; delete: string };
  };
}

/**
 * The digital file form's fields.
 *
 * @since 1.0.0
 */
export interface DigitalFileFormValues {
  product_id: number | null;
  product_variant_id: number | null;
  label: string;
  version: string;
  is_streaming_only: boolean;
  /** `path` (a private disk) or `media` (the media library). */
  source: 'path' | 'media';
  disk: string;
  path: string;
  media_id: number | null;
  is_archived: boolean;
}

/**
 * The digital files list's props.
 *
 * @since 1.0.0
 */
export type DigitalFilesPageProps = AdminPageProps<{
  table: ResourceTableProps<DigitalFilesTableCells>;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  canViewProducts: boolean;
  /** Files a delete kept because customers bought them: offer the bulk `archive` on them. */
  keptIds: number[];
  productPicker: PickerFieldProps;
  diskOptions: ControlOption[];
  /** A new file's fields. */
  defaults: DigitalFileFormValues;
  mediaLibrary: boolean;
  mediaContext: string;
  urls: {
    /** `POST` the `DigitalFileFormValues` of a new file. */
    store: string;
    /** `GET` with `product` for its variants (`{ options }`). */
    variants: string;
  };
}>;

/**
 * A file's drawer form (`GET digital-files/{file}/edit`).
 *
 * @since 1.0.0
 */
export interface DigitalFileForm {
  id: number;
  values: DigitalFileFormValues;
  /** Warn ("Save and notify customers") when a saved version changes. */
  savedVersion: string | null;
  productPicker: PickerFieldProps;
  variantOptions: ControlOption[];
  mediaName: string | null;
  /** `PUT` the `DigitalFileFormValues`. */
  url: string;
}

// License keys.

/**
 * A key's activation usage.
 *
 * @since 1.0.0
 */
export interface LicenseKeyUsage {
  used: number;
  /** Null for no limit. */
  limit: number | null;
  /** Percent used in steps of ten, for the bar; null with no limit or a limit of 0. */
  level: number | null;
  /** Every slot is used: warn. */
  full: boolean;
  /** "2 of 5", or "1, no limit". */
  label: string;
}

/**
 * A key's status badge.
 *
 * @since 1.0.0
 */
export interface LicenseKeyStatus {
  status: 'active' | 'revoked' | 'expired';
  label: string;
  color: 'success' | 'error' | 'neutral';
}

/**
 * The revoke confirmation of a key.
 *
 * @since 1.0.0
 */
export interface LicenseKeyRevocation {
  title: string;
  token: string;
  /** `POST` an optional `reason` and `token`. */
  url: string;
}

/**
 * The license keys list's cells.
 *
 * @since 1.0.0
 */
export interface LicenseKeysTableCells extends Record<string, unknown> {
  /** The key, masked for users who may only revoke. */
  key: string;
  product: string;
  /** `licenseKeyOrder` cell; null when the order was deleted. */
  order: { number: string; url: string | null } | null;
  customer: string;
  /** `licenseKeyActivations` cell. */
  activations: LicenseKeyUsage;
  expires: string;
  /** `licenseKeyStatus` cell. */
  status: LicenseKeyStatus;
  /** `licenseKeyActions` cell. */
  actions: {
    /** `GET` the `LicenseKeyActivationsDrawer`. */
    activationsUrl: string;
    /** Null for a revoked key or without `licenseKey.revoke`. */
    revoke: LicenseKeyRevocation | null;
    labels: { activations: string; revoke: string };
  };
}

/**
 * The license keys list's props.
 *
 * @since 1.0.0
 */
export type LicenseKeysPageProps = AdminPageProps<{
  table: ResourceTableProps<LicenseKeysTableCells>;
  searchHint: string;
  canViewKeys: boolean;
  canRevoke: boolean;
}>;

/**
 * A machine a key is active on.
 *
 * @since 1.0.0
 */
export interface LicenseKeyMachine {
  id: number;
  /** The fingerprint, or for users who may not view keys "…0042, activated …". */
  machine: string;
  fingerprint: string | null;
  ipAddress: string | null;
  activated: string | null;
  lastSeen: TimeProps | null;
  /** Null without `licenseKey.revoke`. */
  deactivate: {
    label: string;
    title: string;
    token: string;
    /** `DELETE` `token`. */
    url: string;
  } | null;
}

/**
 * The activations drawer (`GET license-keys/{key}/activations`).
 *
 * @since 1.0.0
 */
export interface LicenseKeyActivationsDrawer {
  id: number;
  key: string;
  /** "Photo Editor · Maya Chen · #A100". */
  details: string;
  revoked: boolean;
  revokedReason: string | null;
  usage: LicenseKeyUsage & { summary: string };
  canViewKeys: boolean;
  machines: LicenseKeyMachine[];
  revoke: LicenseKeyRevocation | null;
}

// Reviews.

/**
 * A rating, with its accessible name ("4 out of 5").
 *
 * @since 1.0.0
 */
export interface ReviewRating {
  value: number;
  max: number;
  label: string;
}

/**
 * A moderation button: each but the review's own status.
 *
 * @since 1.0.0
 */
export interface ReviewModerationAction {
  action: 'approve' | 'reject' | 'spam' | 'requeue';
  label: string;
  ariaLabel: string;
  /** `POST` `action` (approve, spam, requeue), or for `reject` an optional `reason`. */
  url: string;
}

/**
 * The reviews list's cells.
 *
 * @since 1.0.0
 */
export interface ReviewsTableCells extends Record<string, unknown> {
  /** `reviewProduct` cell; null for a deleted product. */
  product: { name: string; url: string | null } | null;
  /** `reviewRating` cell. */
  rating: ReviewRating;
  author: string;
  /** `reviewVerified` cell. */
  verified: { verified: boolean };
  /** The title and body as plain text, to clamp. */
  excerpt: string;
  status: StatusBadgeProps | null;
  submitted: string;
  /** `reviewActions` cell. */
  actions: {
    /** `GET` the `ReviewDetail`; null without `review.view`. */
    viewUrl: string | null;
    /** Without the drawer, the row's moderation buttons. */
    moderation: ReviewModerationAction[];
    deletable: boolean;
    labels: { view: string; delete: string };
  };
}

/**
 * The reviews list's props.
 *
 * The list opens on pending reviews: without `filters[status]` the server
 * filters on `statusFilter.default`; send `filters[status]` as
 * `statusFilter.any` to list every status. The bulk `reject` reads an
 * optional `reason`.
 *
 * @since 1.0.0
 */
export type ReviewsPageProps = AdminPageProps<{
  table: ResourceTableProps<ReviewsTableCells>;
  canView: boolean;
  canModerate: boolean;
  canDelete: boolean;
  statusFilter: { default: string; any: string };
}>;

/**
 * The review drawer (`GET reviews/{review}`). The title and body are plain
 * text: escape them.
 *
 * @since 1.0.0
 */
export interface ReviewDetail {
  id: number;
  title: string;
  status: StatusBadgeProps | null;
  verified: boolean;
  product: { name: string; url: string | null } | null;
  rating: ReviewRating;
  author: string;
  email: string | null;
  order: { number: string; url: string | null } | null;
  submitted: string | null;
  reviewTitle: string | null;
  body: string;
  media: Array<{ id: number; url: string | null; alt: string; label: string }>;
  moderation: ReviewModerationAction[];
  deletable: boolean;
  deleteLabel: string;
}
