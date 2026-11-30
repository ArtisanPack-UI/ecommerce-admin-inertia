/**
 * `__()` and `trans_choice()` for the admin's React and Vue pages.
 *
 * The strings are the admin's English keys, as in ecommerce-admin-livewire.
 * The Composer package's root view embeds the current locale's translations
 * in `<script type="application/json" id="ecommerce-admin-translations">`;
 * {@link loadTranslations} reads them, and a key with no translation falls
 * back to itself. Replacements and pluralization follow Laravel's rules.
 *
 * @since 1.0.0
 */

import { PLURAL_RULES } from './plural-rules';

/**
 * The id of the element holding the embedded translations.
 *
 * @since 1.0.0
 */
export const TRANSLATIONS_ELEMENT_ID = 'ecommerce-admin-translations';

/**
 * Values for `:placeholder` replacements.
 *
 * @since 1.0.0
 */
export type Replacements = Record<string, string | number>;

let catalogue: Record<string, string> = {};
let currentLocale = 'en';

/**
 * Sets the translations and locale (tests, stories, server rendering).
 *
 * @since 1.0.0
 *
 * @param translations - Key to translated string.
 * @param locale - The locale, used for plural rules.
 */
export function setTranslations(translations: Record<string, string>, locale?: string): void {
  catalogue = { ...translations };

  if (undefined !== locale) {
    currentLocale = locale;
  }
}

/**
 * The locale plural rules follow.
 *
 * @since 1.0.0
 *
 * @returns The locale.
 */
export function getLocale(): string {
  return currentLocale;
}

/**
 * Reads the translations the root view embedded.
 *
 * Does nothing outside a browser, or when the element is missing or holds
 * invalid JSON. The locale comes from the `lang` attribute of `<html>`
 * unless given.
 *
 * @since 1.0.0
 *
 * @param root - The document to read from.
 * @param locale - The locale; the document's `lang` when omitted.
 * @returns True when translations were found.
 */
export function loadTranslations(root?: Document, locale?: string): boolean {
  const doc = root ?? ('undefined' !== typeof document ? document : undefined);

  if (undefined === doc) {
    return false;
  }

  const element = doc.getElementById(TRANSLATIONS_ELEMENT_ID);
  const lang =
    locale ?? (doc.documentElement.getAttribute('lang') || currentLocale).replace('-', '_');

  if (null === element) {
    return false;
  }

  try {
    const parsed: unknown = JSON.parse(element.textContent ?? '{}');

    if (null === parsed || 'object' !== typeof parsed || Array.isArray(parsed)) {
      return false;
    }

    const strings: Record<string, string> = {};

    for (const [key, value] of Object.entries(parsed as Record<string, unknown>)) {
      if ('string' === typeof value) {
        strings[key] = value;
      }
    }

    setTranslations(strings, lang);

    return true;
  } catch {
    return false;
  }
}

/**
 * Replaces `:name`, `:Name` and `:NAME` placeholders, as Laravel does.
 *
 * Longer names are replaced first, so `:count` never eats `:counter`.
 *
 * @since 1.0.0
 *
 * @param line - The string.
 * @param replace - The replacements.
 * @returns The string with its placeholders replaced.
 */
export function makeReplacements(line: string, replace: Replacements = {}): string {
  const keys = Object.keys(replace).sort((a, b) => b.length - a.length);
  let result = line;

  for (const key of keys) {
    const value = String(replace[key]);
    const capitalized = key.charAt(0).toUpperCase() + key.slice(1);

    result = result
      .split(':' + key.toUpperCase())
      .join(value.toUpperCase())
      .split(':' + capitalized)
      .join(value.charAt(0).toUpperCase() + value.slice(1))
      .split(':' + key)
      .join(value);
  }

  return result;
}

/**
 * Translates a string.
 *
 * @since 1.0.0
 *
 * @param key - The English string.
 * @param replace - `:placeholder` replacements.
 * @returns The translated string, or the key when it has no translation.
 */
export function __(key: string, replace: Replacements = {}): string {
  return makeReplacements(catalogue[key] ?? key, replace);
}

/**
 * Translates a string with plural forms (`one|many`, `{0} none|[1,*] some`).
 *
 * `:count` is replaced with the number unless given.
 *
 * @since 1.0.0
 *
 * @param key - The English string with its plural forms.
 * @param count - The number the form is chosen for.
 * @param replace - `:placeholder` replacements.
 * @returns The chosen form, translated, with its placeholders replaced.
 */
export function trans_choice(key: string, count: number, replace: Replacements = {}): string {
  const line = choose(catalogue[key] ?? key, count, currentLocale);

  return makeReplacements(line, { count, ...replace });
}

/**
 * Picks the plural form of a line for a number (Laravel's `MessageSelector::choose()`).
 *
 * A segment with a condition (`{0}`, `{1,3}`, `[2,*]`, `[*,5]`) wins when the
 * number meets it; otherwise the locale's plural rule picks a segment.
 *
 * @since 1.0.0
 *
 * @param line - Forms separated by `|`.
 * @param count - The number.
 * @param locale - The locale whose plural rule applies.
 * @returns The chosen form.
 */
export function choose(line: string, count: number, locale: string): string {
  const segments = line.split('|');

  for (const segment of segments) {
    const value = extractFromSegment(segment, count);

    if (null !== value) {
      return value.trim();
    }
  }

  const forms = segments.map((segment) => segment.replace(CONDITION, ''));
  const index = pluralIndex(locale, count);

  return forms[index] ?? forms[0] ?? '';
}

const CONDITION = /^\s*[{[]\s*[-?\d|*,.]*\s*[}\]]/;

/**
 * The segment's text when the number meets its condition.
 *
 * @param segment - One `|`-separated segment.
 * @param count - The number.
 * @returns The text after the condition, or null.
 */
function extractFromSegment(segment: string, count: number): string | null {
  const match = segment.match(/^\s*[{[]\s*([-?\d|*,.]*)\s*[}\]]([\s\S]*)$/);

  if (null === match) {
    return null;
  }

  const condition = match[1] ?? '';
  const value = match[2] ?? '';

  if (condition.includes(',')) {
    const [from = '', to = ''] = condition.split(',', 2);

    if ('*' === to && count >= Number(from)) {
      return value;
    }

    if ('*' === from && count <= Number(to)) {
      return value;
    }

    if (count >= Number(from) && count <= Number(to)) {
      return value;
    }
  }

  return Number(condition) === count && '' !== condition ? value : null;
}

/**
 * The plural form index for a locale (Laravel's `MessageSelector::getPluralIndex()`).
 *
 * @since 1.0.0
 *
 * @param locale - The locale, such as `pt_BR`.
 * @param count - The number.
 * @returns The index of the form to use.
 */
export function pluralIndex(locale: string, count: number): number {
  const n = Math.abs(count);
  const rule = PLURAL_RULES.find(([locales]) => locales.includes(locale));

  return undefined === rule ? 0 : rule[1](n);
}
