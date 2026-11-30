/**
 * The customer screens' props: the customers list
 * (`EcommerceAdmin/Customers/Index`) and a customer's page
 * (`EcommerceAdmin/Customers/Show`) with its tabs.
 *
 * @since 1.0.0
 */

import type { NotesProps, TimelineProps } from './activity';
import type { MoneyProps, StatusBadgeProps } from './common';
import type { AddressFormProps, AddressProps } from './forms';
import type { OrderDate } from './orders';
import type { AdminPageProps } from './shared';
import type { ResourceTableProps, TablePagination } from './table';

/**
 * The customers list's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface CustomersTableCells extends Record<string, unknown> {
  /**
   * `customerName` cell: the name (null when neither name is set), what to
   * show ("No name" then, in muted italics), the link's accessible name for
   * an unnamed customer ("No name (email)"), and the customer's page. Draw a
   * decorative avatar from `name`.
   */
  name: { name: string | null; label: string; linkLabel: string | null; url: string | null };
  /** The email address; show it left-to-right. */
  email: string;
  /** The order count, formatted for the locale. */
  orders: string;
  /** `money` cell: lifetime spend in the customer's currency. */
  spent: MoneyProps | null;
  /** `customerLastOrder` cell: the last order's date, or `''` for "Never" (muted). */
  last_order: OrderDate | '';
  /** `customerMarketing` cell: a success badge only when subscribed. */
  marketing: { subscribed: boolean; label: string };
  /** `customerAccount` cell: "Has an account" (with a person icon) or "Guest". */
  account: { hasAccount: boolean; label: string };
}

/**
 * The customers list's props. Rows carry `url`, the customer's page.
 *
 * @since 1.0.0
 */
export type CustomersIndexPageProps = AdminPageProps<{
  table: ResourceTableProps<CustomersTableCells>;
}>;

/**
 * The customer's details, for the header and the Contact card.
 *
 * @since 1.0.0
 */
export interface CustomerDetails {
  id: number;
  /** The full name, or null when neither name is set. */
  name: string | null;
  /** The page title: the name, or the email. */
  title: string;
  /** The edit form's starting values. */
  firstName: string;
  lastName: string;
  email: string;
  phone: string | null;
  /** The linked user's id ("Linked to user #:id"), or null for a guest. */
  userId: number | null;
  hasAccount: boolean;
  acceptsMarketing: boolean;
  /** When consent was recorded, or null. */
  acceptsMarketingAt: OrderDate | null;
  /** "Customer since", or null. */
  createdAt: OrderDate | null;
}

/**
 * The header stats.
 *
 * @since 1.0.0
 */
export interface CustomerStats {
  currency: string;
  lifetimeValue: MoneyProps | null;
  orderCount: number;
  /** Null (a dash, read "None") when the customer has no orders. */
  averageOrderValue: MoneyProps | null;
  /** Null reads "None yet". */
  firstOrderAt: OrderDate | null;
  lastOrderAt: OrderDate | null;
}

/**
 * The delete-and-anonymize dialog. `DELETE url` with `confirmation` (the
 * email typed back; keep Delete customer disabled until it matches,
 * ignoring case and surrounding spaces) and `token`.
 *
 * @since 1.0.0
 */
export interface CustomerDeletion {
  url: string | null;
  email: string;
  token: string;
}

/**
 * A tab on the customer page.
 *
 * @since 1.0.0
 */
export interface CustomerTab {
  /** The tab key; also the page's `tab` query value. */
  key: string;
  label: string;
  /** The `customerTabs` client component key. */
  component: string;
}

/**
 * The open tab with its props. `props` is null when the tab's provider sent
 * nothing (or failed); show the tab empty.
 *
 * @since 1.0.0
 */
export interface CustomerTabContent<TProps = Record<string, unknown>> {
  key: string;
  component: string;
  props: TProps | null;
}

/**
 * A customer's page props.
 *
 * Switch tabs by visiting the page with `tab` (keeping state), reloading
 * `tab` and `tabContent`. After a write, reload `reload` (a redirect back
 * reloads them all); it includes the shared `ecommerceAdmin` prop, which
 * carries the write's toast.
 *
 * @since 1.0.0
 */
export type CustomerShowPageProps = AdminPageProps<{
  customerId: number;
  customer: CustomerDetails;
  stats: CustomerStats;
  can: { update: boolean; delete: boolean };
  /** Null for a user who may not delete. */
  deletion: CustomerDeletion | null;
  tabs: CustomerTab[];
  /** The open tab's key, or null without tabs. */
  tab: string | null;
  tabContent: CustomerTabContent | null;
  urls: {
    index: string | null;
    /** `PATCH` `first_name`, `last_name`, `phone` and `accepts_marketing` here. */
    update: string | null;
  };
  reload: string[];
}>;

/**
 * One order on the Orders tab.
 *
 * @since 1.0.0
 */
export interface CustomerOrderRow {
  id: number;
  number: string;
  url: string | null;
  placed: OrderDate | null;
  status: StatusBadgeProps | null;
  payment: StatusBadgeProps | null;
  fulfillment: StatusBadgeProps | null;
  items: number;
  total: MoneyProps | null;
}

/**
 * The Orders tab (`orders`). It pages with the `orders_page` query
 * parameter. Without `order.viewAny`, `canList` is false: say so beside a
 * lock instead of showing an empty table.
 *
 * @since 1.0.0
 */
export interface CustomerOrdersTabProps {
  canList: boolean;
  orders: CustomerOrderRow[];
  pagination: TablePagination | null;
}

/**
 * The address form's values (`label`, the default flags and the address
 * fields).
 *
 * @since 1.0.0
 */
export interface CustomerAddressValues {
  label: string;
  is_default_shipping: boolean;
  is_default_billing: boolean;
  first_name: string;
  last_name: string;
  company: string;
  phone: string;
  address1: string;
  address2: string;
  city: string;
  region: string;
  postal_code: string;
  country_code: string;
}

/**
 * A saved address.
 *
 * @since 1.0.0
 */
export interface CustomerSavedAddress {
  id: number;
  /** The label, or the first address line. */
  title: string;
  isDefaultShipping: boolean;
  isDefaultBilling: boolean;
  address: AddressProps;
  /** The edit form's starting values. */
  values: CustomerAddressValues;
  /**
   * The one-time token deleting this address sends, or null without
   * `customer.update`.
   */
  deleteToken: string | null;
  /**
   * `PATCH update` with the form, `POST default` with `kind`
   * (`shipping` or `billing`), `DELETE destroy` with `token`. Null without
   * `customer.update`.
   */
  urls: { update: string; default: string; destroy: string } | null;
}

/**
 * The Addresses tab (`addresses`).
 *
 * @since 1.0.0
 */
export interface CustomerAddressesTabProps {
  canUpdate: boolean;
  addresses: CustomerSavedAddress[];
  /** The address form's fields, or null without `customer.update`. */
  form: AddressFormProps | null;
  /** A new address's starting values. */
  empty: CustomerAddressValues;
  urls: {
    /** `POST` a new address here. */
    store: string | null;
  };
}

/**
 * The Notification preferences tab (`notifications`). `PUT url` with
 * `preferences[channel][category]`; `locked` (transactional) categories
 * read "Always on" and are never written.
 *
 * @since 1.0.0
 */
export interface CustomerPreferencesTabProps {
  canUpdate: boolean;
  channels: Array<{ key: string; label: string }>;
  categories: Array<{ key: string; label: string; locked: boolean }>;
  /** channel => category => enabled. */
  values: Record<string, Record<string, boolean>>;
  url: string | null;
}

/**
 * The built-in tabs' props by tab key: `notes` is `NotesProps` and
 * `activity` is `TimelineProps` (keep its filter and length in the URL as
 * `timeline_filter` and `timeline_limit`).
 *
 * @since 1.0.0
 */
export interface CustomerTabPropsMap {
  orders: CustomerOrdersTabProps;
  addresses: CustomerAddressesTabProps;
  notifications: CustomerPreferencesTabProps;
  notes: NotesProps;
  activity: TimelineProps;
}
