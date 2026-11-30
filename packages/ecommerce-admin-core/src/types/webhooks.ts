/**
 * The webhook screens' props (`EcommerceAdmin/Webhooks/Index` and
 * `EcommerceAdmin/Webhooks/Show`).
 *
 * @since 1.0.0
 */

import type { TimeProps } from './activity';
import type { AdminPageProps } from './shared';
import type { ControlOption, ResourceTableProps, TableRow } from './table';

/**
 * The values a subscription's drawer posts. The signing secret is never
 * sent; the engine generates it.
 *
 * @since 1.0.0
 */
export interface WebhookSubscriptionForm {
  name: string;
  url: string;
  /** Wire names, or `*` for all events. */
  events: string[];
  is_active: boolean;
}

/**
 * A confirmed one-time write (rotate secret, delete): show `title` in an
 * alert dialog, then send `token` to `url`.
 *
 * @since 1.0.0
 */
export interface WebhookConfirmation {
  title: string;
  token: string;
  /** POST (rotate) or DELETE (delete) `token`. */
  url: string;
}

/**
 * A subscription's events: one "All events" badge, or each event.
 *
 * @since 1.0.0
 */
export interface WebhookEvents {
  all: boolean;
  /** The events besides `*`. */
  events: string[];
}

/**
 * A subscription's state badge.
 *
 * @since 1.0.0
 */
export interface WebhookState {
  active: boolean;
  /** "Active" or "Disabled". */
  label: string;
  color: 'success' | 'warning';
}

/**
 * The subscriptions table's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface WebhookSubscriptionsTableCells extends Record<string, unknown> {
  /** `webhookName`: the name (linking to `showUrl`) with the URL below in mono. */
  name: { name: string; url: string; showUrl: string | null };
  /** `webhookEvents`: two badges, then "+N more". */
  events: WebhookEvents;
  /** `webhookState`. */
  state: WebhookState;
  /** `webhookTime`: empty reads "Never". */
  last_success: TimeProps | '';
  /** `webhookTime`: empty reads "Never". */
  last_failure: TimeProps | '';
  /** `webhookFailures`: muted at 0, error-toned otherwise. */
  failures: { count: number };
  /** `webhookActions`. */
  actions: {
    /** Offer Edit (opens the drawer with the row's `form`). */
    canEdit: boolean;
    /** POST to re-enable; set only on a disabled subscription the user may edit. */
    enable: string | null;
    rotate: WebhookConfirmation | null;
    delete: WebhookConfirmation | null;
    labels: { enable: string; rotate: string; edit: string; delete: string };
  };
}

/**
 * A subscriptions table row, with the edit drawer's values (null when the
 * user may not edit it).
 *
 * @since 1.0.0
 */
export type WebhookSubscriptionRow = TableRow<WebhookSubscriptionsTableCells> & {
  form: WebhookSubscriptionForm | null;
  urls: {
    /** PUT a {@link WebhookSubscriptionForm}. */
    update: string | null;
  };
};

/**
 * The subscriptions list's props.
 *
 * `revealedSecret` is a new or rotated signing secret, set on the one page
 * load after the write: show it once in a dialog the user must acknowledge,
 * and don't keep it in client state after.
 *
 * @since 1.0.0
 */
export type WebhooksPageProps = AdminPageProps<{
  table: ResourceTableProps<WebhookSubscriptionsTableCells>;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  /** The subscription `?edit=` opens the drawer on, or null. */
  editing: { id: number; form: WebhookSubscriptionForm; url: string } | null;
  /** All events first, then the configured events, then any others in use. */
  eventOptions: ControlOption[];
  /** A new subscription's values. */
  defaults: WebhookSubscriptionForm;
  revealedSecret: string | null;
  urls: {
    /** POST a {@link WebhookSubscriptionForm}. */
    store: string;
  };
}>;

/**
 * A delivery's status badge, with the endpoint's HTTP code ("HTTP 502").
 *
 * @since 1.0.0
 */
export interface WebhookDeliveryStatus {
  status: 'delivered' | 'pending' | 'retrying' | 'failed';
  label: string;
  color: 'success' | 'neutral' | 'warning' | 'error';
  /** A Lucide icon name. */
  icon: string;
  httpStatus: string | null;
}

/**
 * The deliveries table's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface WebhookDeliveriesTableCells extends Record<string, unknown> {
  event: string;
  /** `webhookDeliveryStatus`. */
  status: WebhookDeliveryStatus;
  attempts: string;
  /** `webhookTime`: relative ("now" once past); empty reads as a dash. */
  next_retry: TimeProps | '';
  created: string;
  /** `webhookDeliveryActions`: GET `url` for a {@link WebhookDeliveryDrawer}. */
  actions: { url: string; label: string };
}

/**
 * A delivery's drawer (JSON).
 *
 * @since 1.0.0
 */
export interface WebhookDeliveryDrawer {
  id: number;
  title: string;
  event: string;
  status: WebhookDeliveryStatus;
  attempts: number;
  nextRetry: TimeProps | null;
  deliveredAt: TimeProps | null;
  /** Pretty-printed JSON; show left to right in mono. */
  payload: string;
  /** Null: "No response recorded yet." */
  response: { status: string; body: string | null } | null;
  /** Null when the user may not replay. While `blocked` (the subscription is disabled), disable Replay. */
  replay: { blocked: boolean; token: string; url: string } | null;
}

/**
 * Why a subscription is off.
 *
 * @since 1.0.0
 */
export interface WebhookDisabledNotice {
  /** True when failures switched it off (Re-enable becomes the primary action). */
  byEngine: boolean;
  title: string;
  description: string;
}

/**
 * A subscription's page props.
 *
 * @since 1.0.0
 */
export type WebhookShowPageProps = AdminPageProps<{
  subscription: {
    id: number;
    name: string;
    url: string;
    events: WebhookEvents;
    state: WebhookState;
    lastSuccess: TimeProps | null;
    lastFailure: TimeProps | null;
    consecutiveFailures: number;
  };
  /** Null while active. */
  disabled: WebhookDisabledNotice | null;
  canUpdate: boolean;
  /** Parked deliveries of an active subscription: offer "Send missed deliveries" above 0. */
  parkedCount: number;
  rotate: WebhookConfirmation | null;
  table: ResourceTableProps<WebhookDeliveriesTableCells>;
  revealedSecret: string | null;
  urls: {
    index: string | null;
    /** The list with this subscription's drawer open. */
    edit: string | null;
    /** POST to re-enable. */
    enable: string | null;
    /** POST to send the parked deliveries. */
    sendMissed: string | null;
  };
}>;
