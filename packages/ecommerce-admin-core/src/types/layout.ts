/**
 * The admin layout's shared props: store, navigation, command palette and
 * real-time settings.
 *
 * @since 1.0.0
 */

/**
 * The badge tone of a navigation entry.
 *
 * @since 1.0.0
 */
export type AdminNavBadgeTone = 'primary' | 'warning' | 'neutral';

/**
 * One sidebar entry.
 *
 * @since 1.0.0
 */
export interface AdminNavItem {
  key: string;
  label: string;
  /** A design-system (Lucide) icon name. */
  icon: string;
  url: string;
  /** Whether it is the current page; at most one entry is. */
  active: boolean;
  /** The badge count, or null for no badge. */
  badgeCount: number | null;
  /** What the count means, such as "12 orders awaiting fulfillment". */
  badgeLabel: string | null;
  /** The badge tone, or null when there is no badge. */
  badgeTone: AdminNavBadgeTone | null;
  /** The entry's accessible name and rail tooltip: "Orders (12 orders awaiting fulfillment)". */
  accessibleName: string;
}

/**
 * One sidebar section; the top section has no label.
 *
 * @since 1.0.0
 */
export interface AdminNavSection {
  key: string;
  label: string | null;
  items: AdminNavItem[];
}

/**
 * The sidebar navigation.
 *
 * @since 1.0.0
 */
export interface AdminNavProps {
  /** The JSON route that answers `{ sections }` with fresh counts (`?url=` marks the active page). */
  url: string | null;
  sections: AdminNavSection[];
}

/**
 * The store shown in the sidebar.
 *
 * @since 1.0.0
 */
export interface AdminStoreProps {
  name: string;
  /** The dashboard URL. */
  url: string | null;
}

/**
 * A command palette result.
 *
 * @since 1.0.0
 */
export interface SpotlightItem {
  name: string;
  description: string | null;
  link: string;
  /** A design-system (Lucide) icon name. */
  icon: string | null;
  /** Extra words the palette matches the item by (actions group only). */
  keywords?: string[];
}

/**
 * A group of command palette results.
 *
 * @since 1.0.0
 */
export interface SpotlightGroup {
  id: string;
  label: string;
  items: SpotlightItem[];
}

/**
 * The command palette, or null when it is off.
 *
 * @since 1.0.0
 */
export interface SpotlightProps {
  /** The search route; GET `?search=` answers `SpotlightGroup[]`. */
  url: string;
  /** The configured shortcut, such as `meta.k`. */
  shortcut: string;
  /** The shortcut for the palette's key handler, such as `mod+k`. */
  paletteShortcut: string;
  /** The shortcut for `aria-keyshortcuts`, such as `Meta+K`. */
  ariaShortcut: string;
  /** The always-on actions group, filtered in the browser; the search route leaves it out. */
  actions: SpotlightGroup | null;
}

/**
 * The real-time settings: subscribe with Laravel Echo when enabled.
 *
 * @since 1.0.0
 */
export interface RealtimeProps {
  enabled: boolean;
  /** The private channel, without the `private-` prefix. */
  channel: string;
  /** Broadcast names mapped to their Echo event names (with the leading dot). */
  events: Record<string, string>;
  /** The header a broadcast reload names its broadcast in. */
  header: string;
}
