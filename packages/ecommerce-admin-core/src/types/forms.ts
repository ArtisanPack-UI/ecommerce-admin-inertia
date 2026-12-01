/**
 * Props of the shared form pieces: pickers, addresses, config forms and the
 * product-type warning.
 *
 * @since 1.0.0
 */

import type { ControlOption } from './table';

/**
 * An entity picker (`Support\Pickers::field()`).
 *
 * @since 1.0.0
 */
export interface PickerFieldProps {
  /** The source: `product`, `variant`, `customer`, `category`, `tag` or a satellite's. */
  type: string;
  /** Whether a source serves the type; without one, show the unavailable notice. */
  available: boolean;
  /** `GET` here with `search`, `selected[]` and `exclude[]`; answers `{ options }`. */
  searchUrl: string | null;
  /** The first options: the selected records, then the first matches. */
  options: ControlOption[];
}

/**
 * The picker search response.
 *
 * @since 1.0.0
 */
export interface PickerSearchResponse {
  options: ControlOption[];
}

/**
 * An address for display (`AddressPresenter::present()`).
 *
 * @since 1.0.0
 */
export interface AddressProps {
  name: string | null;
  lines: string[];
  phone: string | null;
  empty: boolean;
}

/**
 * A field of an address form.
 *
 * @since 1.0.0
 */
export interface AddressFormField {
  name:
    | 'first_name'
    | 'last_name'
    | 'company'
    | 'address1'
    | 'address2'
    | 'city'
    | 'region'
    | 'postal_code'
    | 'phone';
  label: string;
  autocomplete: string;
  required: boolean;
  wide: boolean;
}

/**
 * An address form (`AddressPresenter::form()`).
 *
 * @since 1.0.0
 */
export interface AddressFormProps {
  fields: AddressFormField[];
  countryLabel: string;
  /** Every ISO 3166-1 country, localized: `{ id, name }`. */
  countries: Array<{ id: string; name: string }>;
  /** Region and postal-code labels by country code, `*` for the rest. */
  localityLabels: Record<string, { region: string; postal_code: string }>;
}

/**
 * A config form field type.
 *
 * @since 1.0.0
 */
export type ConfigFieldType =
  | 'text'
  | 'textarea'
  | 'number'
  | 'money'
  | 'percent'
  | 'boolean'
  | 'select'
  | 'multiselect'
  | 'product'
  | 'category'
  | 'tag'
  | 'product-tag'
  | 'date'
  | 'daterange'
  | 'weekday'
  | 'template'
  | 'json'
  | 'repeater';

/**
 * A config form field.
 *
 * @since 1.0.0
 */
export interface ConfigFormField {
  name: string;
  type: ConfigFieldType;
  label: string;
  hint: string | null;
  id: string;
  /** The input path, such as `config.tiers.*.amount`. */
  path: string;
  required: boolean;
  options: ControlOption[];
  multiple: boolean;
  source: 'product' | 'variant';
  /** Render as a password input (also set for a text field named `secret`). */
  sensitive: boolean;
  /** Spans both columns of the field grid. */
  wide: boolean;
  picker: PickerFieldProps | null;
  /** A repeater's columns. */
  fields: ConfigFormField[];
  /** A new repeater row. */
  emptyRow: Record<string, unknown> | null;
}

/**
 * A weekday chip.
 *
 * @since 1.0.0
 */
export interface Weekday {
  id: number;
  name: string;
  short: string;
}

/**
 * A config form (`Support\ConfigForms::present()`).
 *
 * @since 1.0.0
 */
export interface ConfigFormProps {
  registry: string;
  entry: string;
  /** The key the settings post under. */
  model: string;
  /** `form` from a schema, `empty` when there is nothing to set, `json` without a schema. */
  mode: 'form' | 'empty' | 'json';
  fields: ConfigFormField[];
  /** The values (an object), or the JSON text in `json` mode. */
  values: Record<string, unknown> | string;
  weekdays?: Weekday[];
  maxRows?: number;
}

/**
 * The read-only warning for a product whose type is not installed.
 *
 * @since 1.0.0
 */
export interface ProductTypeWarningProps {
  type: string;
  title: string;
  description: string;
}
