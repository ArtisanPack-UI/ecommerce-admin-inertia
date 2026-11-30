/**
 * The settings screen's props (`EcommerceAdmin/Settings/Show`).
 *
 * @since 1.0.0
 */

import type { AdminPageProps } from './shared';
import type { ControlOption } from './table';

/**
 * What a settings tab shows: a form built from an engine settings group, a
 * custom tab's component (from the `settingsTabs` client registry), or the
 * read-only satellites list.
 *
 * @since 1.0.0
 */
export type SettingsTabKind = 'form' | 'component' | 'satellites';

/**
 * A link in the settings section nav.
 *
 * @since 1.0.0
 */
export interface SettingsNavTab {
  /** The tab key; also the URL segment. */
  key: string;
  label: string;
  kind: SettingsTabKind;
  url: string;
  /** Whether this is the open tab (`aria-current="page"`). */
  current: boolean;
}

/**
 * The open tab.
 *
 * @since 1.0.0
 */
export interface SettingsOpenTab {
  key: string;
  label: string;
  /** The group's description, or the satellites tab's text, which names `php artisan ecommerce:satellite:uninstall`. */
  description: string | null;
  kind: SettingsTabKind;
}

/**
 * A setting's control type, from its engine definition (`string` draws as
 * a text input).
 *
 * @since 1.0.0
 */
export type SettingType =
  | 'string'
  | 'text'
  | 'integer'
  | 'boolean'
  | 'email'
  | 'select'
  | 'multiselect'
  | 'list'
  | 'map'
  | 'currency'
  | 'timezone';

/**
 * One row of a `map` (key/value) setting. `_uid` keys the row in the list,
 * so removing one keeps the others in place; make new ones with
 * `newSettingMapRow()`.
 *
 * @since 1.0.0
 */
export interface SettingMapRow {
  _uid: string;
  key: string;
  value: string;
}

/**
 * A form value: a bool for `boolean`, a list of option values for
 * `multiselect`, rows for `map`, and a string for every other type (`list`
 * holds one entry per line).
 *
 * @since 1.0.0
 */
export type SettingFormValue = string | boolean | string[] | SettingMapRow[];

/**
 * The reset button and confirmation of a setting changed from its configured
 * default. The reset saves at once, so ask first with an alert dialog.
 *
 * @since 1.0.0
 */
export interface SettingReset {
  /** The button's accessible name ("Reset to default: Store name"). */
  label: string;
  /** The confirmation's title. */
  title: string;
  /** The confirmation's text, naming the configured default. */
  description: string;
}

/**
 * One setting row.
 *
 * @since 1.0.0
 */
export interface SettingField {
  /** The setting key, posted to `urls.reset` as `key`. */
  key: string;
  /** Its key in `form` and in validation errors (`form.{field}`). */
  field: string;
  type: SettingType;
  label: string;
  /** The help line, or null. `list` hints end with "One per line." */
  hint: string | null;
  /** True for controls made of several inputs (`multiselect`, `map`): label the group, not one input. */
  group: boolean;
  /** For `select` and `multiselect`. */
  options: ControlOption[];
  /** Whether the value is changed from the configured default (show the "Changed from the configured default." badge). */
  stored: boolean;
  /** Set when the user may reset the value; null otherwise (and always for the base currency). */
  reset: SettingReset | null;
}

/**
 * A gateway credential's status. Its value is never sent.
 *
 * @since 1.0.0
 */
export interface SettingSecretStatus {
  configKey: string;
  label: string;
  /** The env variable to set, shown in mono; null when there is none. */
  envName: string | null;
  configured: boolean;
}

/**
 * The payments tab's registered gateways.
 *
 * @since 1.0.0
 */
export interface SettingsGateways {
  registered: Array<{ key: string; label: string }>;
  /** The line to show under the form. */
  message: string;
}

/**
 * A row of the satellites tab.
 *
 * @since 1.0.0
 */
export interface SatelliteRow {
  /** The Composer package name. */
  package: string;
  label: string;
  version: string;
  /** Active, or uninstalled. */
  active: boolean;
  /** Whether its contract was verified. */
  verified: boolean;
}

/**
 * A custom tab with its props: draw `component` from the `settingsTabs`
 * client registry. `props` is null when the tab's provider sent nothing (or
 * failed); show the tab empty. Without a provider it is `{ tab }`.
 *
 * @since 1.0.0
 */
export interface SettingsTabContent<TProps = Record<string, unknown>> {
  key: string;
  component: string;
  props: TProps | null;
}

/**
 * A base-currency change waiting to be confirmed.
 *
 * @since 1.0.0
 */
export interface BaseCurrencyChange {
  from: string;
  to: string;
}

/**
 * The settings page's props.
 *
 * Switch tabs by visiting each tab's `url`. Save a form tab with `PUT
 * urls.update` and `{ form, confirm_base_currency? }`; the engine's rules
 * validate it and refusals come back as `form.{field}` errors. Changing the
 * base currency must be confirmed first: compare `form.base_currency` with
 * `baseCurrency` before saving and ask, or, when a save comes back with
 * `baseCurrencyChange` set, ask then; on confirm, save again with
 * `confirm_base_currency: true`. Reset a changed setting with `POST
 * urls.reset` and `{ key }`. Both writes redirect back with a toast.
 *
 * @since 1.0.0
 */
export type SettingsShowPageProps = AdminPageProps<{
  tabs: SettingsNavTab[];
  tab: SettingsOpenTab;
  /** Whether the user may save; without it the controls are disabled and Save is hidden. */
  canUpdate: boolean;
  /** A form tab's settings, in order; empty for other tabs. */
  fields: SettingField[];
  /** A form tab's values keyed by `SettingField.field`; null for other tabs. */
  form: Record<string, SettingFormValue> | null;
  /** The `timezone` control's options; empty when the tab has none. */
  timezones: ControlOption[];
  /** A form tab's credentials. */
  secrets: SettingSecretStatus[];
  /** The payments tab's gateways; null on other tabs. */
  gateways: SettingsGateways | null;
  /** The satellites tab's rows; null on other tabs. */
  satellites: SatelliteRow[] | null;
  /** A custom tab's content; null on other tabs. */
  tabContent: SettingsTabContent | null;
  /** The current base currency. */
  baseCurrency: string;
  /** Set right after a save that changed the base currency without confirming. */
  baseCurrencyChange: BaseCurrencyChange | null;
  urls: {
    /** `PUT` `{ form, confirm_base_currency? }`; null when the user may not save or the tab isn't a form. */
    update: string | null;
    /** `POST` `{ key }`; null when the user may not save or the tab isn't a form. */
    reset: string | null;
  };
}>;
