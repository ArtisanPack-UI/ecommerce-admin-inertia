/**
 * Money and minor-unit helpers, ported from ecommerce-admin-livewire's
 * `Support\MinorUnits` and `Money` component.
 *
 * Amounts travel as integers in the currency's minor unit (cents for USD,
 * yen for JPY), as the engine stores them. Prices shown in tables and
 * details come formatted from the server; these helpers serve the inputs
 * (money, percent and scaled-integer fields) and live previews.
 *
 * @since 1.0.0
 */

/**
 * The scale percentages are stored at: 7 decimal places, so `8.25%` is `82500000`.
 *
 * @since 1.0.0
 */
export const PERCENT_SCALE = 7;

/**
 * The minus sign negative amounts are shown with (U+2212), as the Livewire admin does.
 *
 * @since 1.0.0
 */
export const MINUS = '\u2212';

/**
 * Thrown when text cannot be read as a number at the requested scale.
 *
 * @since 1.0.0
 */
export class InvalidAmountError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'InvalidAmountError';
  }
}

/**
 * The number of minor-unit digits of an ISO 4217 currency (2 when unknown).
 *
 * @since 1.0.0
 *
 * @param currency - The currency code, such as `USD` or `JPY`.
 * @returns The subunit digits.
 */
export function subunit(currency: string): number {
  try {
    const digits = new Intl.NumberFormat('en', {
      style: 'currency',
      currency: currency.toUpperCase(),
    }).resolvedOptions().maximumFractionDigits;

    return digits ?? 2;
  } catch {
    return 2;
  }
}

/**
 * Writes an integer at a scale as a decimal string (`1050`, 2 → `10.50`).
 *
 * @since 1.0.0
 *
 * @param value - The scaled integer.
 * @param scale - The number of decimal places it holds.
 * @param trimZeros - Drop trailing zeros from the fraction.
 * @returns The decimal string, with `.` as the separator.
 */
export function toDecimal(value: number, scale: number, trimZeros = false): string {
  const negative = value < 0;
  let digits = String(Math.abs(Math.trunc(value)));

  if (0 === scale) {
    return (negative ? '-' : '') + digits;
  }

  digits = digits.padStart(scale + 1, '0');
  let fraction = digits.slice(-scale);

  if (trimZeros) {
    fraction = fraction.replace(/0+$/, '');
  }

  return (negative ? '-' : '') + digits.slice(0, -scale) + ('' === fraction ? '' : '.' + fraction);
}

/**
 * Reads typed text as an integer at a scale (`10.50`, 2 → `1050`).
 *
 * Accepts `.` or `,` as the decimal separator and the other one, spaces or
 * apostrophes as grouping, the way people type amounts in any locale.
 *
 * @since 1.0.0
 *
 * @param input - The typed text.
 * @param scale - The number of decimal places to store.
 * @returns The scaled integer, or null for empty text.
 * @throws {@link InvalidAmountError} When the text is not a number, has too many decimals, or is too large.
 */
export function fromDecimal(input: string, scale: number): number | null {
  let text = input.replace(/[\s\u00A0\u202F']/gu, '');

  if ('' === text) {
    return null;
  }

  const negative = text.startsWith('-');
  text = negative ? text.slice(1) : text;

  if (!/^[0-9.,]+$/.test(text) || !/[0-9]/.test(text)) {
    throw new InvalidAmountError(`"${input}" is not a number.`);
  }

  const separator = decimalSeparator(text, scale);
  let whole: string;
  let fraction: string;

  if (null === separator) {
    whole = text;
    fraction = '';
  } else {
    const position = text.lastIndexOf(separator);
    whole = text.slice(0, position);
    fraction = text.slice(position + 1);
  }

  whole = whole.replace(/[.,]/g, '');
  fraction = /^0+$/.test(fraction) ? '' : fraction;

  if (/[.,]/.test(fraction) || fraction.length > scale) {
    throw new InvalidAmountError(`"${input}" has more than ${scale} decimal places.`);
  }

  let digits = (('' === whole ? '0' : whole) + fraction.padEnd(scale, '0')).replace(/^0+/, '');
  digits = '' === digits ? '0' : digits;

  if (digits.length > 15) {
    throw new InvalidAmountError(`"${input}" is too large.`);
  }

  const value = Number(digits);

  return negative && 0 !== value ? -value : value;
}

/**
 * Writes an amount in minor units as a major-unit decimal string.
 *
 * @since 1.0.0
 *
 * @param minor - The amount in minor units.
 * @param currency - The currency code.
 * @returns The decimal string, such as `10.50`.
 */
export function toMajor(minor: number, currency: string): string {
  return toDecimal(minor, subunit(currency));
}

/**
 * Reads a typed major-unit amount as minor units.
 *
 * @since 1.0.0
 *
 * @param major - The typed amount.
 * @param currency - The currency code.
 * @returns The amount in minor units, or null for empty text.
 * @throws {@link InvalidAmountError} When the text is not a valid amount.
 */
export function toMinor(major: string, currency: string): number | null {
  return fromDecimal(major, subunit(currency));
}

/**
 * Formats an amount in minor units for display, with U+2212 for negatives.
 *
 * @since 1.0.0
 *
 * @param minor - The amount in minor units.
 * @param currency - The currency code.
 * @param locale - The locale, such as `pt-BR` or `pt_BR`.
 * @returns The formatted amount.
 */
export function formatMoney(minor: number, currency: string, locale = 'en'): string {
  const code = currency.toUpperCase();
  const digits = subunit(code);
  const formatted = new Intl.NumberFormat(locale.replace('_', '-'), {
    style: 'currency',
    currency: code,
    minimumFractionDigits: digits,
    maximumFractionDigits: digits,
  }).format(minor / 10 ** digits);

  return minor < 0 ? formatted.replace('-', MINUS) : formatted;
}

/**
 * Which separator in the text is the decimal one, or null for none.
 *
 * @param text - Digits with `.` and `,` only.
 * @param scale - The scale being read.
 * @returns `.`, `,` or null.
 */
function decimalSeparator(text: string, scale: number): '.' | ',' | null {
  const lastDot = text.lastIndexOf('.');
  const lastComma = text.lastIndexOf(',');

  if (-1 !== lastDot && -1 !== lastComma) {
    const decimal = lastDot > lastComma ? '.' : ',';
    const grouping = '.' === decimal ? ',' : '.';
    const whole = text.slice(0, text.lastIndexOf(decimal));
    const pattern = new RegExp('^\\d{1,3}(' + ('.' === grouping ? '\\.' : ',') + '\\d{3})*$');

    if (!pattern.test(whole)) {
      throw new InvalidAmountError(`"${text}" is not a number.`);
    }

    return decimal;
  }

  const separator = -1 !== lastDot ? '.' : -1 !== lastComma ? ',' : null;

  if (null === separator) {
    return null;
  }

  const groups = text.split(separator);
  const occurrences = groups.length - 1;
  const first = groups[0] ?? '';
  let isGrouping = first.length >= 1 && first.length <= 3 && !first.startsWith('0');

  for (const group of groups.slice(1)) {
    isGrouping = isGrouping && 3 === group.length;
  }

  if (isGrouping && (occurrences > 1 || scale < 3)) {
    return null;
  }

  if (1 === occurrences) {
    return separator;
  }

  throw new InvalidAmountError(`"${text}" is not a number.`);
}
