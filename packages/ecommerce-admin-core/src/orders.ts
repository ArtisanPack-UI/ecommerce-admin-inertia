/**
 * Client logic for the order screens.
 *
 * @since 1.0.0
 */

import type { OrderRefundItem } from './types/orders';
import type { ControlOption } from './types/table';

/**
 * The amount to pre-fill for refunding units of an item, as Livewire's
 * refunds panel does: the item's total shared out per unit, capped at what is
 * left to refund on it.
 *
 * @since 1.0.0
 *
 * @param item - The item, from the refunds panel's `items`.
 * @param quantity - The units being refunded.
 * @returns The amount in minor units.
 */
export function refundLineAmount(
  item: Pick<OrderRefundItem, 'quantity' | 'totalAmount' | 'remainingAmount'>,
  quantity: number,
): number {
  if (item.quantity < 1 || !Number.isFinite(quantity)) {
    return 0;
  }

  const units = Math.max(0, Math.min(Math.trunc(quantity), item.quantity));

  return Math.min(
    Math.trunc((item.totalAmount * units) / item.quantity),
    Math.max(0, item.remainingAmount),
  );
}

/**
 * The sub-statuses the "Change sub-status" bulk action can offer for a
 * selection: those of the one status every selected order shares, or none
 * when the orders' statuses differ.
 *
 * @since 1.0.0
 *
 * @param statuses - The selected orders' statuses (or `matchingStatuses` for "all matching").
 * @param options - `bulkSubstatus.options`.
 * @returns The options, empty when no sub-status fits every order.
 */
export function bulkSubstatusOptions(
  statuses: readonly string[],
  options: Record<string, ControlOption[]>,
): ControlOption[] {
  const unique = [...new Set(statuses)];

  if (1 !== unique.length) {
    return [];
  }

  return options[unique[0] as string] ?? [];
}

/**
 * The surface a status color is too faint on, as the order statuses page's
 * contrast warning (ecommerce-admin-livewire's `ColorContrast::warning()`).
 *
 * A sub-status color draws a dot and an icon, so it needs WCAG's 3:1
 * non-text contrast against both the light and dark page surfaces.
 *
 * @since 1.0.0
 *
 * @param hex - The color, `#rrggbb`.
 * @returns `{ surface, ratio }` (ratio to two decimals), or null when it passes or isn't a hex color.
 */
export function colorContrastWarning(
  hex: string,
): { surface: 'light' | 'dark'; ratio: string } | null {
  if (!/^#[0-9a-fA-F]{6}$/.test(hex)) {
    return null;
  }

  const light = contrastRatio(hex, LIGHT_SURFACE);
  const dark = contrastRatio(hex, DARK_SURFACE);

  if (light < NON_TEXT_MIN_RATIO) {
    return { surface: 'light', ratio: light.toFixed(2) };
  }

  if (dark < NON_TEXT_MIN_RATIO) {
    return { surface: 'dark', ratio: dark.toFixed(2) };
  }

  return null;
}

const NON_TEXT_MIN_RATIO = 3;
const LIGHT_SURFACE = '#FAFCFE';
const DARK_SURFACE = '#191D22';

/**
 * The WCAG contrast ratio of two `#rrggbb` colors.
 *
 * @since 1.0.0
 *
 * @param first - One color.
 * @param second - The other color.
 * @returns The ratio, from 1 to 21.
 */
export function contrastRatio(first: string, second: string): number {
  const a = luminance(first);
  const b = luminance(second);

  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
}

/**
 * A color's relative luminance.
 *
 * @param hex - `#rrggbb`.
 * @returns The luminance, from 0 to 1.
 */
function luminance(hex: string): number {
  const value = hex.replace('#', '');
  const channels = [0, 2, 4].map((offset) => {
    const channel = parseInt(value.slice(offset, offset + 2), 16) / 255;

    return channel <= 0.03928 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });

  return 0.2126 * (channels[0] ?? 0) + 0.7152 * (channels[1] ?? 0) + 0.0722 * (channels[2] ?? 0);
}
