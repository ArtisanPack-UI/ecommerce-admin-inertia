/**
 * The kanban board setup screens' props (`EcommerceAdmin/KanbanBoards/Index`
 * and `EcommerceAdmin/KanbanBoards/Edit`).
 *
 * @since 1.0.0
 */

import type { ConfigFormProps } from './forms';
import type { RuleBuilderProps } from './promotions';
import type { AdminPageProps } from './shared';
import type { ControlOption } from './table';

/**
 * The values the new-board dialog posts (and starts from).
 *
 * Fill `key` from the name (lower-case, hyphenated) until it is typed; it
 * can't be changed after the board is created.
 *
 * @since 1.0.0
 */
export interface KanbanBoardCreateForm {
  name: string;
  key: string;
  description: string;
  is_active: boolean;
  /** True for the first board, which is always the default. */
  is_default: boolean;
}

/**
 * A board on the boards list, in routing order.
 *
 * @since 1.0.0
 */
export interface KanbanBoardRow {
  id: number;
  /** Its place in routing order, from 1. */
  number: number;
  name: string;
  key: string;
  description: string | null;
  active: boolean;
  default: boolean;
  hasRoutingRules: boolean;
  columnCount: number;
  /** ":count column(s)". */
  columnCountLabel: string;
  cardCount: number;
  /** ":count card(s)". */
  cardCountLabel: string;
  labels: {
    up: string;
    down: string;
    edit: string;
    delete: string;
    makeDefault: string;
    open: string;
  };
  urls: {
    edit: string | null;
    /** The board in the installed kanban UI; null without one. */
    open: string | null;
    /** POST; offered on switched-on boards that are not the default. */
    makeDefault: string | null;
    /** POST `direction` (-1 or 1). */
    move: string | null;
    /** GET the delete confirmation ({@link KanbanBoardDeletion}). */
    delete: string | null;
  };
}

/**
 * The boards list's props.
 *
 * @since 1.0.0
 */
export type KanbanBoardsPageProps = AdminPageProps<{
  boards: KanbanBoardRow[];
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  newBoard: KanbanBoardCreateForm;
  urls: {
    /** POST {@link KanbanBoardCreateForm}; redirects to the new board's page. */
    store: string;
  };
}>;

/**
 * A board's delete confirmation.
 *
 * @since 1.0.0
 */
export interface KanbanBoardDeletion {
  id: number;
  title: string;
  body: string;
  cards: number;
  /** How many orders lose their card; null without any. */
  cardsMessage: string | null;
  /** Which board becomes the default; null unless the default is deleted. */
  successor: string | null;
  /** The default board can't be deleted while every other board is off. */
  blocked: boolean;
  blockedMessage: string | null;
  confirmLabel: string;
  /** Null while blocked. */
  token: string | null;
  /** DELETE `token`. */
  url: string;
}

/**
 * The values a board's page posts, besides `rules` (the routing rules from
 * {@link RuleBuilderProps}) and `replace_complex_rules`.
 *
 * @since 1.0.0
 */
export interface KanbanBoardForm {
  name: string;
  description: string;
  is_active: boolean;
  /** Can only be turned on here; another board takes it with "Make default". */
  is_default: boolean;
}

/**
 * The values a column's drawer posts (and starts from when editing).
 *
 * @since 1.0.0
 */
export interface KanbanColumnForm {
  substatus_id: number | '';
  label_override: string;
  /** A hex code like `#3B82F6`, or empty for the sub-status color. */
  color_override: string;
  icon_override: string;
  wip_limit: number | '';
  /** Widget keys, top to bottom; empty uses the board default. */
  card_widgets: string[];
}

/**
 * A card widget on a column.
 *
 * @since 1.0.0
 */
export interface KanbanColumnWidget {
  key: string;
  /** The widget's label, or "Unavailable (:type)". */
  label: string;
  /** False when the widget is no longer registered; saving then fails until it is removed. */
  available: boolean;
}

/**
 * A column on a board, left to right.
 *
 * @since 1.0.0
 */
export interface KanbanColumnRow {
  id: number;
  /** Its place on the board, from 1. */
  number: number;
  substatusKey: string | null;
  label: string;
  /** "(Sub-status)" beside a custom label; null without one. */
  substatusLabel: string | null;
  /** The chip color: the override or sub-status hex, or `transparent`. */
  color: string;
  iconName: string | null;
  /** A design-system (Lucide) icon name, or null. */
  icon: string | null;
  cardCount: number;
  /** ":count card(s)", or ":count of :limit cards" with a WIP limit. */
  cardCountLabel: string;
  wipLimit: number | null;
  /** At its WIP limit: moves into it are refused. */
  full: boolean;
  widgets: KanbanColumnWidget[];
  /** "Card widgets: …" or "Card widgets: board default". */
  widgetsLabel: string;
  form: KanbanColumnForm;
  /** Its own sub-status and those no other column uses. */
  substatusOptions: ControlOption[];
  labels: { up: string; down: string; edit: string; delete: string };
  urls: {
    /** PUT {@link KanbanColumnForm}. */
    update: string | null;
    /** POST `direction` (-1 or 1). */
    move: string | null;
    /** GET the delete confirmation ({@link KanbanColumnDeletion}). */
    delete: string | null;
  };
}

/**
 * The columns section of a board's page.
 *
 * Widgets are added, removed and reordered in the drawer's form state; the
 * save validates the list (at most `maxWidgets`, each registered and listed
 * once).
 *
 * @since 1.0.0
 */
export interface KanbanColumnsProps {
  columns: KanbanColumnRow[];
  canUpdate: boolean;
  widgetOptions: ControlOption[];
  /** What an empty widget list falls back to. */
  defaultWidgets: string[];
  /** The widget list's hint, naming the default. */
  defaultWidgetsLabel: string;
  maxWidgets: number;
  /** The sub-statuses no column uses, for a new column. */
  substatusOptions: ControlOption[];
  newColumn: KanbanColumnForm;
  iconPicker: boolean;
  iconOptions: ControlOption[];
  /** Warn about low-contrast colors (see `colorContrastWarning()`). */
  contrastCheck: boolean;
  urls: {
    /** POST {@link KanbanColumnForm}. */
    store: string | null;
  };
}

/**
 * A column's delete confirmation.
 *
 * @since 1.0.0
 */
export interface KanbanColumnDeletion {
  id: number;
  title: string;
  body: string;
  cards: number;
  /** A column holding cards can't be deleted. */
  blocked: boolean;
  blockedMessage: string | null;
  /** Automations that start or end in it, deleted with it. */
  automations: number;
  automationsMessage: string | null;
  confirmLabel: string;
  /** Null while blocked. */
  token: string | null;
  /** DELETE `token`. */
  url: string;
}

/**
 * The values an automation's drawer posts, besides `config` (the trigger's
 * settings from its {@link ConfigFormProps}: an object, or JSON text in
 * `json` mode), `rules` (the conditions from {@link RuleBuilderProps}),
 * `clear_secret` and `replace_complex_conditions`.
 *
 * An empty `config.secret` keeps a stored signing secret while the trigger
 * stays the same.
 *
 * @since 1.0.0
 */
export interface KanbanAutomationForm {
  /** Empty for any column. */
  from_column_id: number | '';
  to_column_id: number | '';
  trigger_key: string;
  is_active: boolean;
}

/**
 * An automation on a board, with what its edit drawer starts from.
 *
 * @since 1.0.0
 */
export interface KanbanAutomationRow {
  id: number;
  /** The "from" column's label, or "Any column". */
  from: string;
  to: string;
  /** The trigger's label, or "Unavailable (:type)". */
  trigger: string;
  /** ":from to :to: :trigger". */
  name: string;
  /** The conditions as a sentence, or "Orders match nested conditions.". */
  conditions: string;
  active: boolean;
  form: KanbanAutomationForm;
  /** The trigger's settings, with any stored signing secret blanked. */
  configForm: ConfigFormProps | null;
  /** A signing secret is stored (and kept unless replaced or cleared). */
  secretIsSet: boolean;
  ruleBuilder: RuleBuilderProps;
  /** Conditions with `any` / `not` nesting, as JSON; kept until replaced. */
  complexConditions: string | null;
  labels: { edit: string; delete: string };
  urls: {
    /** PUT {@link KanbanAutomationForm} with `config` and `rules`. */
    update: string | null;
    /** POST to switch it on or off. */
    toggle: string | null;
    /** GET the delete confirmation ({@link KanbanAutomationDeletion}). */
    delete: string | null;
  };
}

/**
 * The automations section of a board's page.
 *
 * @since 1.0.0
 */
export interface KanbanAutomationsProps {
  automations: KanbanAutomationRow[];
  /** Automations need columns: without any, offer none. */
  hasColumns: boolean;
  canUpdate: boolean;
  columnOptions: ControlOption[];
  triggerOptions: ControlOption[];
  newAutomation: KanbanAutomationForm;
  /** The empty conditions builder for a new automation. */
  ruleBuilder: RuleBuilderProps;
  /**
   * The drawer a `?automation=` link asks for: `new`, an automation id, or
   * null.
   */
  open: 'new' | number | null;
  urls: {
    /** POST {@link KanbanAutomationForm} with `config` and `rules`. */
    store: string | null;
    /** GET `key` (and `automation` when editing) for {@link KanbanTriggerConfig}. */
    config: string | null;
    /** POST `{ rules }` for a `RuleSummaryResponse`. */
    summary: string | null;
  };
}

/**
 * A trigger's settings form, loaded when the trigger changes.
 *
 * @since 1.0.0
 */
export interface KanbanTriggerConfig {
  /** Null when no trigger is chosen. */
  configForm: ConfigFormProps | null;
  secretIsSet: boolean;
}

/**
 * An automation's delete confirmation.
 *
 * @since 1.0.0
 */
export interface KanbanAutomationDeletion {
  id: number;
  title: string;
  body: string;
  confirmLabel: string;
  token: string;
  /** DELETE `token`. */
  url: string;
}

/**
 * A board's page props.
 *
 * Without `kanbanBoard.update` the page is read-only and carries no write
 * URLs.
 *
 * @since 1.0.0
 */
export type KanbanBoardPageProps = AdminPageProps<{
  board: {
    id: number;
    name: string;
    key: string;
    /** "Edit :name". */
    title: string;
    active: boolean;
    default: boolean;
    hasRoutingRules: boolean;
  };
  readOnly: boolean;
  values: KanbanBoardForm;
  /** The routing rules; every rule must match. */
  ruleBuilder: RuleBuilderProps;
  /**
   * Routing rules with `any` / `not` nesting, as JSON: shown read-only and
   * kept on save unless `replace_complex_rules` is posted.
   */
  complexRules: string | null;
  /** The default board has rules, so it only takes matching orders. */
  fallbackNote: boolean;
  columns: KanbanColumnsProps;
  automations: KanbanAutomationsProps;
  urls: {
    index: string | null;
    /** The board in the installed kanban UI; null without one. */
    open: string | null;
    /** PUT {@link KanbanBoardForm} with `rules`. */
    update: string | null;
    /** POST `{ rules }` for a `RuleSummaryResponse`. */
    summary: string | null;
  };
}>;
