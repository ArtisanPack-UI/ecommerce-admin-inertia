---
title: Navigation
menu_order: 10
meta_description: Add sections, entries and badges to the Inertia ecommerce admin navigation, and how they reach the sidebar and the cms-framework menu.
---

# Navigation

`ArtisanPackUI\EcommerceAdminInertia\Support\AdminNav` is the single source of the admin navigation. The React and Vue sidebars (through the `ecommerceAdmin.nav` shared prop), the `cms-framework` menu, the command palette's "Go to" actions and the admin access check all read it. Everything here is server side: the sidebar draws whatever the server sends, so you don't register anything on the client.

## Entries

An entry has the shape of the engine's `AdminMenuRegistry` entries:

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | Yes | Unique key. A later entry with the same key replaces an earlier one. |
| `label` | Yes | Visible label |
| `route` | Yes | Full route name. The entry is hidden while the route isn't registered, unless it has a `url`. |
| `url` | No | A URL to link to while `route` isn't registered. Ignored once the route exists. |
| `parameters` | No | Route parameters |
| `section` | No | Section key. Unknown sections fall back to the top section. |
| `position` | No | Order within the section (default `100`) |
| `icon` | No | An icon name (default `o-squares-2x2`); see [Icon names](#icon-names). |
| `permission` | No | `{resource}.{action}` ability (`ecommerce.` prefix allowed). Hidden without it. `null` shows it to anyone who can enter the admin, but never grants access on its own. |
| `badge` | No | Badge key; see [Badges](#badges) |

An entry is visible when the user holds its permission and its route exists (or it has a `url`). A user may enter the admin when they hold the permission of at least one entry, so adding an entry with a new permission also lets holders of that permission in. Route registration doesn't count for access.

The entries are built once per request and locale. If you register an entry mid-request, call `AdminNav::flush()` so the next read rebuilds them.

## Add an entry

Use the `ap.ecommerceAdminInertia.nav.items` filter. It receives the core entries plus any from the engine's `AdminMenuRegistry`, and returns the list:

```php
addFilter( 'ap.ecommerceAdminInertia.nav.items', function ( array $items ): array {
	$items[] = [
		'key'        => 'loyalty',
		'section'    => 'customers',
		'label'      => __( 'Loyalty points' ),
		'icon'       => 'gift',
		'route'      => 'loyalty.admin.index',
		'position'   => 20,
		'permission' => 'customer.viewAny',
		'badge'      => 'loyalty-pending',
	];

	return $items;
} );
```

The engine's `AdminMenuRegistry` entries are merged in before the filter runs, so a satellite can register its entry there instead. A registry entry whose `badge` is an integer is treated as an already-resolved count rather than a badge key.

The core entries name their routes through `AdminRoutes`, so they follow `admin.route_name_prefix`. Your entry's `route` is the full name of your own route.

## Icon names

The React and Vue sidebars draw icons from the design system's Lucide set by name. An `icon` renders when it is one of these:

- A design-system (Lucide) icon name, such as `gift`, `truck` or `refresh-cw`. Any lowercase name made of letters, digits and hyphens is sent as it is.
- A Heroicon outline name from the admin's icon map, `AdminSpotlight::HEROICON_ICONS` (`o-cube`, `o-truck`, `o-users`, …), which is swapped for its Lucide counterpart. The core entries use these.

> **Note:** A Heroicon name that isn't in the map (such as `o-gift`) is sent unchanged, and the sidebar has no icon by that name. Use the Lucide name instead.

## Add a section

Sections are keyed arrays of `label` and `position`. Add one with `ap.ecommerceAdminInertia.nav.sections`:

```php
addFilter( 'ap.ecommerceAdminInertia.nav.sections', function ( array $sections ): array {
	$sections['subscriptions'] = [ 'label' => __( 'Subscriptions' ), 'position' => 35 ];

	return $sections;
} );
```

Sections a satellite registers with the engine's `AdminMenuRegistry` are added before the filter runs, without replacing a core section of the same key.

| Core section | Position |
| --- | --- |
| `top` (no label; the Dashboard) | 0 |
| `orders` | 10 |
| `catalog` | 20 |
| `customers` | 30 |
| `marketing` | 40 |
| `reports` | 50 |
| `configuration` | 60 |

Empty sections aren't sent.

## Badges

A badge shows a count next to an entry. The core badge keys are the `NavBadges` constants `ORDERS_AWAITING_FULFILLMENT` (`orders-awaiting-fulfillment`), `PENDING_REVIEWS` (`pending-reviews`) and `LOW_STOCK` (`low-stock`). Each is one count query cached for `NavBadges::TTL` (60) seconds.

Answer your own badge key with `ap.ecommerceAdminInertia.nav.badge`. It receives `null` and the badge key, and returns a count. Zero or `null` hides the badge:

```php
addFilter( 'ap.ecommerceAdminInertia.nav.badge', function ( ?int $count, string $badge ): ?int {
	if ( 'loyalty-pending' !== $badge ) {
		return $count;
	}

	return cache()->remember( 'loyalty.pending-count', 60, fn (): int => LoyaltyClaim::query()->pending()->count() );
} );
```

Give screen-reader users a meaningful description with `ap.ecommerceAdminInertia.nav.badgeLabel`. It receives the default text (":count items"), the badge key and the count:

```php
addFilter( 'ap.ecommerceAdminInertia.nav.badgeLabel', function ( string $label, string $badge, int $count ): string {
	if ( 'loyalty-pending' !== $badge ) {
		return $label;
	}

	return trans_choice( ':count claim to review|:count claims to review', $count, [ 'count' => $count ] );
} );
```

Each sidebar entry the server sends (`AdminNavItem` in `-core`) carries the count as `badgeCount`, the description as `badgeLabel`, and an `accessibleName` that includes it ("Orders (12 orders awaiting fulfillment)").

Keep badge queries cheap and cached: they run on every admin page.

### Badge color

`NavBadges::tone( ?string $badge ): string` picks the badge's color, sent as `badgeTone`: `primary` for `orders-awaiting-fulfillment` (the one call to action), `warning` for `low-stock`, and `neutral` for everything else, your own badge keys included.

### Fresh counts

Counts are part of the shared props, so they refresh on every page visit. Between visits, the layout can fetch the sidebar again from the admin's `nav` JSON route (its URL is `ecommerceAdmin.nav.url`). It clears the cached core counts and answers `{ sections }`; pass `?url=` to mark the active entry for a given page.

## In the cms-framework menu

With `cms-framework` installed, the admin routes enabled and `admin.auto_register_cms_nav` on, `CmsMenu` adds every entry the signed-in user may see to the CMS menu through cms-framework's `ap.cmsFramework.admin.menu` filter:

- Each entry gets the slug `ecommerce-{key}`, and each section becomes a CMS section with the slug `ecommerce-{section}`.
- The Dashboard becomes a top-level "Store" item. The store sections follow it, starting at menu order 40.
- Badges carry their count and description.
- An item the host already has under the same slug wins.

See [Configuration](../reference/configuration.md) for `admin.auto_register_cms_nav`.
