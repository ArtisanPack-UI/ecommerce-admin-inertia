/**
 * Client logic for the settings screen: field names, new key/value rows,
 * and the base-currency check before a save.
 *
 * @since 1.0.0
 */

import type { SettingMapRow } from './types/settings';

let rowCount = 0;

/**
 * A setting's key in the page's `form` and in validation errors: the
 * setting key with `__` for dots, so the key doesn't nest.
 *
 * @since 1.0.0
 *
 * @param key - The setting key, such as `checkout.reservation_ttl_minutes`.
 * @returns The field name, such as `checkout__reservation_ttl_minutes`.
 */
export function settingFieldName(key: string): string {
  return key.split('.').join('__');
}

/**
 * An empty row for a `map` setting, with a fresh `_uid`.
 *
 * @since 1.0.0
 *
 * @returns The row.
 */
export function newSettingMapRow(): SettingMapRow {
  rowCount += 1;

  return { _uid: `n${Date.now().toString(36)}${rowCount.toString(36)}`, key: '', value: '' };
}

/**
 * The new base currency a save would set, when it differs from the current
 * one, so the page asks before saving; null otherwise.
 *
 * @since 1.0.0
 *
 * @param form - The page's `form`.
 * @param baseCurrency - The page's `baseCurrency`.
 * @returns The upper-cased new code, or null.
 */
export function pendingBaseCurrency(
  form: Record<string, unknown> | null,
  baseCurrency: string,
): string | null {
  const value = form?.[settingFieldName('base_currency')];

  if ('string' !== typeof value) {
    return null;
  }

  const code = value.trim().toUpperCase();

  return code === baseCurrency.toUpperCase() ? null : code;
}
