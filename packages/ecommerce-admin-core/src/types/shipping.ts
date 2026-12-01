/**
 * The shipping screen's props (`EcommerceAdmin/Shipping/Index`).
 *
 * @since 1.0.0
 */

import type { ConfigFormProps } from './forms';
import type { AdminPageProps } from './shared';
import type { ControlOption } from './table';

/**
 * The values a zone's drawer posts (and starts from when editing).
 *
 * @since 1.0.0
 */
export interface ShippingZoneForm {
  name: string;
  /** ISO 3166-1 alpha-2 codes. */
  country_codes: string[];
  /** State or province codes, comma- or line-separated. */
  region_codes: string;
  /** Postal patterns, comma- or line-separated (`*` wildcard, `10001...10099` range). */
  postal_patterns: string;
  priority: number;
  is_active: boolean;
}

/**
 * The values a method's drawer posts, besides `config` (the settings, from
 * the type's {@link ConfigFormProps}: an object, or JSON text in `json` mode).
 *
 * @since 1.0.0
 */
export interface ShippingMethodForm {
  /** A method type key, or `provider:{key}` for live rates. */
  key: string;
  label: string;
  tax_class_key: string | null;
  is_active: boolean;
}

/**
 * A shipping method in its zone.
 *
 * @since 1.0.0
 */
export interface ShippingMethodRow {
  id: number;
  label: string;
  key: string;
  /** The type's name, such as "Flat rate" or "Live rates: UPS". */
  typeLabel: string;
  /**
   * False when the type is no longer registered; saving then needs a
   * registered type.
   */
  knownType: boolean;
  /**
   * The edit drawer's type choices when the type is no longer registered:
   * the page's `typeOptions` plus this method's own type, so the select
   * still shows it. Null when the type is registered (use the page's).
   */
  typeOptions: ControlOption[] | null;
  /** "Tax class: …" or "Tax class: shipping default". */
  taxClassLabel: string;
  active: boolean;
  form: ShippingMethodForm;
  labels: { up: string; down: string; edit: string; delete: string };
  urls: {
    /** PUT the method form with `config`. */
    update: string | null;
    /** POST `direction` (-1 or 1). */
    move: string | null;
    /** GET the delete confirmation ({@link ShippingDeletion}). */
    delete: string | null;
  };
}

/**
 * A shipping zone row.
 *
 * @since 1.0.0
 */
export interface ShippingZoneRow {
  id: number;
  name: string;
  countryCodes: string[];
  /** Every country name, comma-separated (for a title and screen readers). */
  countries: string;
  /** Three names and "+N more" for longer lists. */
  countriesShort: string;
  regions: string[];
  postalPatterns: string[];
  priority: number;
  priorityLabel: string;
  active: boolean;
  methodCount: number;
  methodCountLabel: string;
  form: ShippingZoneForm;
  labels: {
    show: string;
    hide: string;
    edit: string;
    delete: string;
    /** The methods list's accessible name. */
    methods: string;
    addMethod: string;
  };
  methods: ShippingMethodRow[];
  urls: {
    /** PUT the zone form. */
    update: string | null;
    /** GET the delete confirmation ({@link ShippingDeletion}). */
    delete: string | null;
    /** POST a method form with `config`. */
    storeMethod: string | null;
  };
}

/**
 * A country in the coverage warning.
 *
 * @since 1.0.0
 */
export interface ShippingCoverageCountry {
  code: string;
  name: string;
}

/**
 * Which countries no active zone covers.
 *
 * Countries are checked when they appear in an inactive zone, an active tax
 * rate or a customer address. Show the error alert when `noActiveZones`,
 * else the warning when either list has countries.
 *
 * @since 1.0.0
 */
export interface ShippingCoverage {
  /** How many zones are active. */
  active: number;
  noActiveZones: boolean;
  uncovered: ShippingCoverageCountry[];
  /** Covered only by zones limited to regions or postal codes. */
  partial: ShippingCoverageCountry[];
  uncoveredMessage: string | null;
  partialMessage: string | null;
}

/**
 * The shipping page's props.
 *
 * @since 1.0.0
 */
export type ShippingPageProps = AdminPageProps<{
  /** In match order (priority, then id). */
  zones: ShippingZoneRow[];
  coverage: ShippingCoverage;
  canCreate: boolean;
  canUpdate: boolean;
  canDelete: boolean;
  countryOptions: ControlOption[];
  /** Registered method types, then live-rate providers. */
  typeOptions: ControlOption[];
  /** Tax classes; none means the shipping default. */
  taxClassOptions: ControlOption[];
  /** The priority a new zone starts with. */
  nextPriority: number;
  urls: {
    /** POST the zone form. */
    storeZone: string;
    /** GET `key` (and `method` when editing) for {@link ShippingMethodConfig}. */
    methodConfig: string;
  };
}>;

/**
 * A method type's settings form, loaded when the drawer opens or the type
 * changes.
 *
 * @since 1.0.0
 */
export interface ShippingMethodConfig {
  /** Null when no type is chosen. */
  configForm: ConfigFormProps | null;
}

/**
 * The delete confirmation of a zone (with its methods) or a method.
 *
 * @since 1.0.0
 */
export interface ShippingDeletion {
  type: 'zone' | 'method';
  id: number;
  title: string;
  /** What goes with a zone; null for a method. */
  body: string | null;
  /** Who loses shipping. */
  impact: string;
  confirmLabel: string;
  token: string;
  /** DELETE `token`. */
  url: string;
}
