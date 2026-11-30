/**
 * The promotion screens' props: the promotions list
 * (`EcommerceAdmin/Promotions/Index`) and the promotion form
 * (`EcommerceAdmin/Promotions/Form`) with its rule builder and its coupons,
 * usage and activity tabs.
 *
 * @since 1.0.0
 */

import type { TimelineProps } from './activity';
import type { MoneyProps } from './common';
import type { ConfigFormProps } from './forms';
import type { OrderDate } from './orders';
import type { AdminPageProps } from './shared';
import type { ResourceTableProps, TablePagination } from './table';

/**
 * A promotion state.
 *
 * @since 1.0.0
 */
export type PromotionState = 'active' | 'scheduled' | 'expired' | 'disabled';

/**
 * A promotion's state badge (`PromotionPresenter::stateBadge()`).
 *
 * @since 1.0.0
 */
export interface PromotionStateBadge {
  state: PromotionState;
  label: string;
  color: 'success' | 'info' | 'neutral' | 'warning';
  /** A decorative icon, so the states read apart in grayscale. */
  icon: string | null;
  /** The visually hidden prefix, "Promotion state:". */
  typeLabel: string;
}

/**
 * A promotion's source badge (`PromotionPresenter::sourceBadge()`).
 *
 * @since 1.0.0
 */
export interface PromotionSourceBadge {
  /** `automatic`, `coupon` or a satellite's source key. */
  source: string;
  label: string;
  /** `zap` for automatic, `tag` for coupon, null for other sources. */
  icon: string | null;
}

/**
 * The promotions list's cells (keys are the column keys).
 *
 * @since 1.0.0
 */
export interface PromotionsTableCells extends Record<string, unknown> {
  /** `promotionName` cell: the name linking to the form; `codes` ("2 codes") under coupon promotions. */
  name: { name: string; url: string | null; codes: string | null };
  /** `promotionSource` cell. */
  source: PromotionSourceBadge;
  /** `promotionState` cell. */
  state: PromotionStateBadge;
  /** "Always", "From :start", "Until :end" or ":start – :end". */
  window: string;
  /** Times used, "used / limit" when there is a total limit. */
  uses: string;
  priority: string;
  /** `promotionExclusive` cell: an accent badge, or a dash named "Not exclusive". */
  exclusive: { exclusive: boolean; label: string };
}

/**
 * The promotions list's props.
 *
 * @since 1.0.0
 */
export type PromotionsIndexPageProps = AdminPageProps<{
  table: ResourceTableProps<PromotionsTableCells>;
  /** The new promotion form, for users who may create promotions. */
  createUrl: string | null;
}>;

/**
 * A rule type the builder offers.
 *
 * @since 1.0.0
 */
export interface RuleBuilderOption {
  /** The registry key. */
  value: string;
  label: string;
  /** The type's empty settings form, for a new row. */
  form: ConfigFormProps;
}

/**
 * One rule row.
 *
 * The row's settings form posts under `config`: prefix its field paths and
 * ids with the row's list and place (`rules.actions.0.`), since rows move on
 * the client.
 *
 * @since 1.0.0
 */
export interface RuleBuilderRow {
  type: string;
  /** The type's label, or "Unavailable (:type)". */
  label: string;
  /** False when the type is no longer registered; saving then fails until the row is removed. */
  available: boolean;
  /** The row as a lower-case phrase. */
  description: string;
  form: ConfigFormProps;
}

/**
 * One list of rules (`conditions` or `actions`).
 *
 * @since 1.0.0
 */
export interface RuleBuilderList {
  key: string;
  /** The config-form registry, such as `promotion-condition`. */
  registry: string;
  label: string;
  description: string | null;
  /** The add button's label. */
  add: string;
  /** What an empty list says. */
  empty: string;
  options: RuleBuilderOption[];
  rows: RuleBuilderRow[];
}

/**
 * The rule builder (`Support\RuleBuilder::present()`).
 *
 * Post every list, even an empty one, as
 * `rules[{list}][{index}] = { type, config }`: saving replaces the stored
 * rules, and a missing list or malformed row is refused. A type whose form
 * is in `json` mode posts `config` as a JSON object string (at most 20000
 * characters). Errors come back
 * by the posted index as `rules.{list}.{index}.type`,
 * `rules.{list}.{index}.config`, `rules.{list}.{index}.config.{field}` and
 * `rules.{list}` (missing, or too many rows).
 *
 * @since 1.0.0
 */
export interface RuleBuilderProps {
  lists: RuleBuilderList[];
  /** The plain-language summary of the stored rows. */
  summary: string;
  /** The most rows one list accepts. */
  maxRules: number;
}

/**
 * The rule summary preview's response (`POST` `{ rules }` to `urls.summary`).
 *
 * @since 1.0.0
 */
export interface RuleSummaryResponse {
  summary: string;
  /** Each row's phrase, by list, in the order posted. */
  descriptions: Record<string, string[]>;
}

/**
 * The promotion form's fields.
 *
 * @since 1.0.0
 */
export interface PromotionFormValues {
  name: string;
  /** Kebab-case; on the create form, follows the name until it is typed. */
  key: string;
  description: string;
  source_type: string;
  is_active: boolean;
  is_exclusive: boolean;
  priority: number;
  /** `YYYY-MM-DDTHH:mm` in `timezone`, or empty. */
  starts_at: string;
  ends_at: string;
  usage_limit_total: number | null;
  usage_limit_per_customer: number | null;
}

/**
 * A promotion form tab.
 *
 * @since 1.0.0
 */
export type PromotionFormTab = 'details' | 'rules' | 'coupons' | 'usage' | 'activity';

/**
 * A coupon code row.
 *
 * @since 1.0.0
 */
export interface PromotionCouponRow {
  id: number;
  code: string;
  created: OrderDate | null;
  /** Uses of this code, when a satellite records them (`showUses`). */
  uses: number | null;
  /** `PATCH` `{ code }` here to rename it. */
  updateUrl: string | null;
  /** `DELETE` `{ token: deleteToken }` here to delete it, after confirming. */
  deleteUrl: string | null;
  /** The one-shot token deleting this code sends; null without `coupon.delete`. */
  deleteToken: string | null;
}

/**
 * The coupons tab (`CouponsPresenter::present()`). Reload `coupons` with
 * `code` (the search) and `codes-page`.
 *
 * @since 1.0.0
 */
export interface PromotionCouponsProps {
  /** False for a promotion that applies automatically: lead with a warning. */
  isCoupon: boolean;
  /** The normalized search. */
  search: string;
  total: number;
  /** ":count codes in all". */
  totalLabel: string;
  /** The promotion's uses, for the "counted per promotion" note. */
  timesUsed: number;
  /** Show a "Uses" column instead of the note. */
  showUses: boolean;
  codes: PromotionCouponRow[];
  pagination: TablePagination;
  can: { create: boolean; update: boolean; delete: boolean; export: boolean };
  urls: {
    /** `POST` `{ code }`. */
    store: string | null;
    /** `POST` `{ count, prefix, length }`. */
    generate: string | null;
    /** `GET` the CSV of every code (outside Inertia). */
    export: string | null;
  };
  limits: {
    maxGenerate: number;
    maxLength: number;
    maxPrefix: number;
    minRandom: number;
    maxRandom: number;
    defaultCount: number;
    defaultRandom: number;
  };
}

/**
 * The usage tab (`UsagePresenter::present()`). Reload `usage` with `usage-page`.
 *
 * @since 1.0.0
 */
export interface PromotionUsageProps {
  totals: Array<{
    currency: string;
    discounted: MoneyProps | null;
    uses: number;
    /** "Discounted on :count orders in :currency". */
    description: string;
  }>;
  rows: Array<{
    id: number;
    /** Null when the order was deleted ("Deleted order", no link). */
    order: { number: string; url: string | null } | null;
    /** Null for a guest; `hidden` when the user may not view customers. */
    customer: { label: string; url: string | null; hidden: boolean } | null;
    /** Negative, never toned. */
    discounted: MoneyProps | null;
    date: OrderDate | null;
  }>;
  pagination: TablePagination;
}

/**
 * The promotion form's props.
 *
 * @since 1.0.0
 */
export type PromotionFormPageProps = AdminPageProps<{
  isCreate: boolean;
  /** The user may view but not change the promotion: disable every control. */
  readOnly: boolean;
  tabs: PromotionFormTab[];
  /** The open tab (the `tab` query parameter). */
  tab: PromotionFormTab;
  /** The edit page's header; null while creating. */
  promotion: {
    id: number;
    name: string;
    /** "Edit :name". */
    title: string;
    state: PromotionStateBadge;
    source: PromotionSourceBadge;
    timelineUrl: string | null;
  } | null;
  values: PromotionFormValues;
  sourceOptions: Array<{ value: string; label: string; icon: string | null }>;
  /** The promotion still has codes, so its source stays `coupon`. */
  sourceLocked: boolean;
  ruleBuilder: RuleBuilderProps;
  /** The app time zone the window fields are in. */
  timezone: string;
  urls: {
    index: string | null;
    /** `POST` (create) or `PUT` (update) the values and `rules`; null when read-only. */
    save: string | null;
    /** `POST` `{ rules }` for a {@link RuleSummaryResponse}; null when read-only. */
    summary: string | null;
  };
  /** Coupon promotions only, once saved. */
  coupons?: PromotionCouponsProps;
  /** Once saved. */
  usage?: PromotionUsageProps;
  /** Once saved. */
  timeline?: TimelineProps;
}>;
