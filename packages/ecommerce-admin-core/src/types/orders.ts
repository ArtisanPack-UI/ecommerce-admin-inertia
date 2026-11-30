/**
 * The order screens' props: the orders list (`EcommerceAdmin/Orders/Index`),
 * an order's page (`EcommerceAdmin/Orders/Show`) with its panels, and the
 * order statuses manager (`EcommerceAdmin/OrderStatuses/Index`).
 *
 * @since 1.0.0
 */

import type { NotesProps, TimelineProps } from './activity';
import type { BroadcastReload, MoneyProps, StatusBadgeProps } from './common';
import type { AddressProps, PickerFieldProps } from './forms';
import type { AdminPageProps } from './shared';
import type { ControlOption, ResourceTableProps } from './table';

/**
 * A localized date, with its ISO form for `<time datetime>`.
 *
 * @since 1.0.0
 */
export interface OrderDate {
  iso: string;
  label: string;
}

/**
 * The orders list's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface OrdersTableCells extends Record<string, unknown> {
  /** `orderNumber` cell: the number, its page and whether it is new. */
  number: { number: string; url: string | null; isNew: boolean };
  /** `orderCustomer` cell: the name (null for a guest), what to show, and the email. */
  customer: { name: string | null; label: string; email: string };
  placed: string;
  system_status: StatusBadgeProps | null;
  substatus: StatusBadgeProps | null;
  payment_status: StatusBadgeProps | null;
  fulfillment_status: StatusBadgeProps | null;
  items: string;
  total: MoneyProps | null;
}

/**
 * The "Change sub-status" bulk action's choices.
 *
 * Offer it when every selected order (or, for "all matching",
 * `matchingStatuses`) shares one status with sub-statuses; see
 * `bulkSubstatusOptions()`.
 *
 * @since 1.0.0
 */
export interface OrdersBulkSubstatusProps {
  /** Each status's sub-statuses. */
  options: Record<string, ControlOption[]>;
  /** The statuses of every order the search and filters match. */
  matchingStatuses: string[];
}

/**
 * The "new orders" notice.
 *
 * On an order broadcast, reload `newOrders` with `data: { since: latestOrderId }`
 * (the id when the page opened, or when the notice was last shown or dismissed).
 * "Show new orders" visits the list with `highlight_after` (that id) and
 * `highlight_up_to` (the reloaded `latestOrderId`), the sort cleared and page 1.
 *
 * @since 1.0.0
 */
export interface OrdersNewOrdersProps {
  /** The newest order's id now. */
  latestOrderId: number;
  /** The id counted from. */
  since: number;
  /** Orders after `since` that the search and filters let into the table. */
  count: number;
}

/**
 * The orders list's props.
 *
 * @since 1.0.0
 */
export type OrdersIndexPageProps = AdminPageProps<{
  table: ResourceTableProps<OrdersTableCells>;
  bulkSubstatus: OrdersBulkSubstatusProps;
  newOrders: OrdersNewOrdersProps;
  broadcasts: BroadcastReload[];
}>;

/**
 * An order's four status badges.
 *
 * @since 1.0.0
 */
export interface OrderBadges {
  system: StatusBadgeProps | null;
  substatus: StatusBadgeProps | null;
  payment: StatusBadgeProps | null;
  fulfillment: StatusBadgeProps | null;
}

/**
 * One item row on the order page.
 *
 * @since 1.0.0
 */
export interface OrderItemRow {
  id: number;
  name: string;
  /** "Label: value" lines. */
  options: string[];
  sku: string | null;
  /** The product was deleted from the catalog. */
  gone: boolean;
  quantity: number;
  unitPrice: MoneyProps | null;
  /** Shown negative; zero when there was none. */
  discount: MoneyProps | null;
  /** Mute the discount cell. */
  discountZero: boolean;
  tax: MoneyProps | null;
  total: MoneyProps | null;
  fulfillment: StatusBadgeProps | null;
}

/**
 * One totals line.
 *
 * @since 1.0.0
 */
export interface OrderTotalLine {
  key: string;
  label: string;
  amount: MoneyProps | null;
  /** The amount in the store currency, for a foreign-currency order. */
  base: MoneyProps | null;
  emphasis: boolean;
}

/**
 * The order's own details.
 *
 * @since 1.0.0
 */
export interface OrderDetailProps {
  id: number;
  number: string;
  /** "Order #number", the page's h1 and title. */
  title: string;
  /** "Placed date", or null. */
  placed: string | null;
  badges: OrderBadges;
  customer: {
    label: string;
    url: string | null;
    email: string;
    phone: string | null;
    isGuest: boolean;
    claimed: boolean;
  };
  shipping: AddressProps;
  billing: AddressProps;
  billingSameAsShipping: boolean;
  payment: { gateway: string | null; reference: string | null; badge: StatusBadgeProps | null };
  /** The tax column's heading. */
  taxLabel: string;
  items: OrderItemRow[];
  totals: {
    currency: string;
    baseCurrency: string | null;
    baseHeading: string | null;
    rateNote: string | null;
    caption: string;
    lines: OrderTotalLine[];
  };
  digital: {
    downloads: Array<{
      id: number;
      label: string;
      expired: boolean;
      downloads: string;
      remaining: string;
      expires: string;
    }>;
    licenseKeys: Array<{
      id: number;
      key: string;
      masked: boolean;
      revoked: boolean;
      expired: boolean;
      activations: string;
    }>;
  } | null;
}

/**
 * One board the order is on.
 *
 * @since 1.0.0
 */
export interface OrderBoardAssignment {
  boardId: number;
  boardName: string;
  columnLabel: string | null;
  columnColor: string | null;
  since: { iso: string; label: string; full: string } | null;
  /** "Open board", focused on the order's card; null without the kanban satellite. */
  url: string | null;
  removeUrl: string | null;
}

/**
 * The Boards card.
 *
 * @since 1.0.0
 */
export interface OrderBoardsProps {
  assignments: OrderBoardAssignment[];
  canMove: boolean;
  /** Boards the order can be added to. */
  options: ControlOption[];
  /** POST `board_id`. */
  storeUrl: string | null;
}

/**
 * The status panel.
 *
 * @since 1.0.0
 */
export interface OrderStatusPanelProps {
  badges: OrderBadges;
  canUpdate: boolean;
  canCancel: boolean;
  statusOptions: ControlOption[];
  /** Board warnings for each target status. */
  targetWarnings: Record<string, string[]>;
  /** Shown instead of the status form when no move is possible. */
  terminalMessage: string | null;
  /** The order status's sub-statuses, then the others disabled. */
  substatusOptions: Array<ControlOption & { disabled: boolean }>;
  hasOtherSubstatus: boolean;
  substatusWarning: string | null;
  boardWarnings: string[];
  cancellation: {
    title: string;
    reservations: Array<{ label: string; quantity: number }>;
    units: number;
    voidsPayment: boolean;
    refundOwed: string | null;
  } | null;
  cancelToken: string | null;
  urls: {
    /** POST `target_status`, `reason`. */
    status: string;
    /** POST `substatus_id`. */
    substatus: string;
    /** POST `reason`, `token`. */
    cancel: string;
  };
}

/**
 * One shipment in the fulfillment panel.
 *
 * @since 1.0.0
 */
export interface OrderShipment {
  id: number;
  name: string;
  badge: StatusBadgeProps | null;
  status: string;
  labelPrinted: boolean;
  carrier: string | null;
  trackingNumber: string | null;
  /** An http(s) tracking link, or null. */
  trackingUrl: string | null;
  /** The stored tracking link, for the edit form. */
  trackingUrlValue: string | null;
  shipped: string | null;
  delivered: string | null;
  items: string[];
  /** Set when a label can be bought for it. */
  labelToken: string | null;
  urls: {
    /** PATCH `status`, `tracking_number`, `tracking_url`. */
    tracking: string;
    /** POST `provider`, `token`. */
    label: string;
  };
}

/**
 * The fulfillment panel (`fulfillment`).
 *
 * @since 1.0.0
 */
export interface OrderFulfillmentPanelProps {
  badge: StatusBadgeProps | null;
  unshippableReason: string | null;
  notice: string | null;
  canShip: boolean;
  canUpdate: boolean;
  shipments: OrderShipment[];
  /** Units left to ship, per item: the create form's starting quantities. */
  remaining: Array<{ itemId: number; name: string; left: number }>;
  methodOptions: ControlOption[];
  defaultMethod: string;
  statusOptions: ControlOption[];
  labelProviders: ControlOption[];
  shipmentToken: string | null;
  urls: {
    /** POST `quantities`, `method`, `carrier`, `service`, `tracking_number`, `tracking_url`, `token`. */
    store: string;
  };
}

/**
 * One item in the refund dialog.
 *
 * @since 1.0.0
 */
export interface OrderRefundItem {
  id: number;
  name: string;
  quantity: number;
  remainingUnits: number;
  totalAmount: number;
  remainingAmount: number;
  leftLabel: string;
}

/**
 * The refunds panel (`refunds`).
 *
 * @since 1.0.0
 */
export interface OrderRefundsPanelProps {
  currency: string;
  refundable: MoneyProps | null;
  canRefund: boolean;
  refundProblem: string | null;
  supportsPartial: boolean;
  fullOnlyMessage: string;
  /** Open the dialog on load (`?action=refund`). */
  open: boolean;
  defaultMode: 'items' | 'amount';
  title: string;
  description: string;
  fullBalanceLabel: string;
  items: OrderRefundItem[];
  refunds: Array<{
    id: number;
    date: OrderDate | null;
    amount: MoneyProps | null;
    status: string;
    statusLabel: string;
    statusColor: 'warning' | 'error' | 'success';
    reason: string | null;
    lines: string[];
    error: string | null;
    issuedBy: string;
    gatewayReference: string | null;
  }>;
  refundToken: string | null;
  urls: {
    /** POST `mode`, `amount` or `lines`, `reason`, `expected_total`, `token`. */
    store: string;
  };
}

/**
 * An order edit draft, as the editor keeps it and sends it.
 *
 * @since 1.0.0
 */
export interface OrderEditDraft {
  items: Record<string, { quantity: number; remove: boolean; variant_id: number | null }>;
  new_items: Array<{ product_id: number; variant_id: number | null; quantity: number }>;
  shipping: Record<string, string | null>;
  billing: Record<string, string | null>;
  shipping_method: string;
}

/**
 * An added line, as the server prices it.
 *
 * @since 1.0.0
 */
export interface OrderEditNewLine {
  available: boolean;
  name: string | null;
  options: string;
  quantity: number;
  unitPrice: string | null;
}

/**
 * The preview route's answer.
 *
 * @since 1.0.0
 */
export interface OrderEditPreviewResponse {
  preview: {
    lines: string[];
    before: string;
    after: string;
    totalLabel: string;
    paymentNote: string | null;
    refundNote: string | null;
    /** Send back as `preview_hash` to apply. */
    hash: string;
  };
  newLines: OrderEditNewLine[];
}

/**
 * The product route's answer.
 *
 * @since 1.0.0
 */
export interface OrderEditProductResponse {
  variants: ControlOption[];
  line: (OrderEditNewLine & { product_id: number; variant_id: number | null }) | null;
}

/**
 * The edit panel (`edits`).
 *
 * @since 1.0.0
 */
export interface OrderEditPanelProps {
  blockedReason: string | null;
  canEdit: boolean;
  fulfillmentStarted: boolean;
  edits: Array<{
    id: number;
    label: string;
    actor: string;
    date: OrderDate | null;
    reason: string | null;
    lines: string[];
    canRollback: boolean;
    rollbackTitle: string;
    rollbackToken: string | null;
    /** POST `token`. */
    rollbackUrl: string | null;
  }>;
  editor: {
    title: string;
    currency: string;
    draft: OrderEditDraft;
    itemNames: Record<string, string>;
    variantOptions: Record<string, ControlOption[]>;
    methodOptions: ControlOption[];
    productPicker: PickerFieldProps;
    editToken: string;
    urls: {
      /** GET `product_id`, `variant_id`, `quantity`, `add`. */
      product: string;
      /** POST the draft (JSON). */
      preview: string;
      /** POST the draft, `reason`, `preview_hash`, `token`. */
      apply: string;
    };
  } | null;
}

/**
 * One panel on the order page.
 *
 * @since 1.0.0
 */
export interface OrderPanel<TProps = Record<string, unknown>> {
  key: string;
  /** The `orderPanels` client component key. */
  component: string;
  props: TProps;
}

/**
 * An order's page props.
 *
 * After a write, reload `reload` (a redirect back reloads them all); it
 * includes the shared `ecommerceAdmin` prop, which carries the write's toast
 * and the fresh nav badges. On an order broadcast whose order is `orderId`,
 * reload `version`; when it changed, show the "changed elsewhere" banner.
 * Keep the timeline's filter and length in the URL as `timeline_filter` and
 * `timeline_limit` so reloads keep them.
 *
 * @since 1.0.0
 */
export type OrderShowPageProps = AdminPageProps<{
  orderId: number;
  version: string;
  order: OrderDetailProps;
  boards: OrderBoardsProps;
  statusPanel: OrderStatusPanelProps;
  panels: { main: OrderPanel[]; side: OrderPanel[] };
  notes: NotesProps;
  timeline: TimelineProps;
  reload: string[];
  broadcasts: BroadcastReload[];
}>;

/**
 * One sub-status row on the order statuses page.
 *
 * @since 1.0.0
 */
export interface OrderSubstatusRow {
  id: number;
  key: string;
  label: string;
  color: string | null;
  /** The chip color: the hex, or `transparent`. */
  chipColor: string;
  iconName: string | null;
  /** A design-system (Lucide) icon name, or null. */
  icon: string | null;
  terminal: boolean;
  badge: StatusBadgeProps | null;
  labels: { up: string; down: string; edit: string; delete: string };
  urls: {
    /** PUT `label`, `color`, `icon`, `is_terminal`. */
    update: string | null;
    /** POST `direction` (-1 or 1). */
    move: string | null;
    /** GET the delete confirmation. */
    delete: string | null;
  };
}

/**
 * The order statuses page's props.
 *
 * @since 1.0.0
 */
export type OrderStatusesPageProps = AdminPageProps<{
  groups: Array<{
    status: string;
    label: string;
    count: number;
    countLabel: string;
    addLabel: string;
    listLabel: string;
    /** New sub-statuses start terminal. */
    terminal: boolean;
    substatuses: OrderSubstatusRow[];
  }>;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  iconPicker: boolean;
  iconOptions: ControlOption[];
  /** Warn about low-contrast colors (see `colorContrastWarning()`). */
  contrastCheck: boolean;
  urls: {
    /** POST `system_status`, `key`, `label`, `color`, `icon`, `is_terminal`. */
    store: string;
  };
}>;

/**
 * The delete confirmation's answer.
 *
 * @since 1.0.0
 */
export interface OrderSubstatusDeletion {
  id: number;
  title: string;
  usage: { orders: number; assignments: number; columns: number };
  isLast: boolean;
  blocked: boolean;
  statusLabel: string;
  message: { title: string | null; description: string };
  token: string | null;
  /** DELETE `token`. */
  url: string;
}
