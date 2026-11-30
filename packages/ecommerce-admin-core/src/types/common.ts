/**
 * Prop shapes many admin pages share.
 *
 * @since 1.0.0
 */

/**
 * An amount, as `Inertia\Presenters\MoneyPresenter` sends it.
 *
 * @since 1.0.0
 */
export interface MoneyProps {
  /** The amount in minor units. */
  amount: number;
  /** The ISO 4217 currency code. */
  currency: string;
  /** The amount as the Livewire admin shows it, with U+2212 for negatives. */
  formatted: string;
  /** `negative` for a negative amount the screen should tone, else null. */
  tone: 'negative' | null;
}

/**
 * A status badge, as `Inertia\Presenters\StatusBadgePresenter` sends it.
 *
 * @since 1.0.0
 */
export interface StatusBadgeProps {
  /** `system`, `payment`, `fulfillment`, `review`, `shipment` or `substatus`. */
  type: string;
  /** The raw status value. */
  value: string;
  /** The translated label. */
  label: string;
  /** The badge color. */
  color: 'primary' | 'secondary' | 'accent' | 'neutral' | 'success' | 'warning' | 'error' | 'info';
  /** A `#rrggbb` dot color, drawn instead of the badge color's dot. */
  hex: string | null;
  /** The visually hidden prefix, such as "Order status:". */
  typeLabel: string;
}

/**
 * A screen's reload for one admin broadcast.
 *
 * On the broadcast, reload the `only` props with `router.reload()`, sending
 * the event in the `realtime.header` header, then announce `announcement`
 * politely.
 *
 * @since 1.0.0
 */
export interface BroadcastReload {
  /** The broadcast name, such as `orderStatusChanged`. */
  event: string;
  /** The page props to reload. */
  only: string[];
  /** What to announce once the reload lands. */
  announcement: string;
}
