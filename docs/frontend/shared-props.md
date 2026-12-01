---
title: Shared Props
menu_order: 30
meta_description: Every key of the ecommerceAdmin prop shared with each admin page, its type, where it comes from, and how to add your own keys.
---

# Shared Props

Every admin page receives one shared prop, `ecommerceAdmin`, beside its own props and Inertia's `errors`. It carries what the layout draws on every screen: the locale, the route naming, queued toasts, the store name, the sidebar, the command palette and the real-time settings.

`HandleAdminInertiaRequests` shares it, and `ArtisanPackUI\EcommerceAdminInertia\Support\SharedProps::resolve()` builds it. In TypeScript it is `EcommerceAdminSharedProps` from `@artisanpack-ui/ecommerce-admin-core`.

## Typing a page's props

`AdminPageProps<TProps>` adds `ecommerceAdmin` and `errors` to a page's own props:

```ts
import type { AdminPageProps } from '@artisanpack-ui/ecommerce-admin-core';

type Props = AdminPageProps<{ totals: { orders: number } }>;

function storeName(props: Props): string {
  return props.ecommerceAdmin.store.name;
}
```

## The keys

| Key | Type | What it is |
|---|---|---|
| `locale` | `string` | The app locale, such as `pt_BR`. |
| `direction` | `'ltr' \| 'rtl'` | The locale's text direction (see [Localization](../localization.md#right-to-left-languages)). |
| `routes.namePrefix` | `string` | The route-name prefix (`admin.route_name_prefix`), always ending in a dot, such as `artisanpack.ecommerce.admin.`. |
| `routes.base` | `string` | The dashboard's absolute URL, or the admin's path prefix as a URL when the dashboard route isn't registered. |
| `toasts` | `AdminToast[]` | Toasts queued by the previous request, each shown once. See [Toasts](toasts.md). |
| `store` | `AdminStoreProps` | The store shown in the sidebar. |
| `nav` | `AdminNavProps` | The sidebar navigation. |
| `spotlight` | `SpotlightProps \| null` | The command palette, or `null` when it is off. |
| `realtime` | `RealtimeProps` | The real-time settings. |

Any key the `ap.ecommerceAdminInertia.sharedProps` filter adds is typed as `unknown`.

### `toasts`

Each `AdminToast` has a `title` (`string`), a `description` (`string | null`) and a `color` (`'success' | 'warning' | 'error' | 'info'`). Reading the prop removes the toasts from the session, so a toast appears on exactly one page.

### `store`

| Key | Type | What it is |
|---|---|---|
| `name` | `string` | The `app.name` config value. |
| `url` | `string \| null` | The dashboard's absolute URL, or `null` when the dashboard route isn't registered. |

### `nav`

| Key | Type | What it is |
|---|---|---|
| `url` | `string \| null` | The relative URL of the `nav` JSON route, which answers `{ sections }` with fresh counts. Pass `?url=` to mark the active page. `null` when the route isn't registered. |
| `sections` | `AdminNavSection[]` | The sections that hold at least one entry the user can see. |

Each `AdminNavSection` has a `key`, a `label` (`string`, or `null` for the top section) and its `items`. Each `AdminNavItem` has:

| Key | Type | What it is |
|---|---|---|
| `key` | `string` | The entry's key, such as `orders`. |
| `label` | `string` | The translated label. |
| `icon` | `string` | A design-system (Lucide) icon name. Heroicon names from older registrations are mapped to their Lucide counterpart. |
| `url` | `string` | Where the entry links. |
| `active` | `boolean` | Whether it is the current page. At most one entry is. |
| `badgeCount` | `number \| null` | The badge count, or `null` for no badge (a count of zero shows none). |
| `badgeLabel` | `string \| null` | What the count means, such as "12 orders awaiting fulfillment". |
| `badgeTone` | `'primary' \| 'warning' \| 'neutral' \| null` | The badge tone, or `null` when there is no badge. |
| `accessibleName` | `string` | The link's accessible name and rail tooltip, such as "Orders (12 orders awaiting fulfillment)". |

Entries the user can't open are left out. Core badge counts are cached for 60 seconds. Adding sections, entries and badges is covered in [Navigation](../extending/navigation.md).

### `spotlight`

`null` when `spotlight.enabled` is `false`, when there is no signed-in user, when the user can't open the admin, or when the `spotlight` route isn't registered. Otherwise:

| Key | Type | What it is |
|---|---|---|
| `url` | `string` | The relative URL of the search route. `GET ?search=` answers `SpotlightGroup[]`. |
| `shortcut` | `string` | The configured shortcut (`spotlight.shortcut`), such as `meta.k`. An invalid value falls back to `meta.k`. |
| `paletteShortcut` | `string` | The shortcut for the palette's key handler, such as `mod+k`. `meta` becomes `mod`, so it opens with ⌘ on Apple platforms and Ctrl elsewhere. |
| `ariaShortcut` | `string` | The shortcut for `aria-keyshortcuts`, such as `Meta+K`. |
| `actions` | `SpotlightGroup \| null` | The always-on actions group, filtered in the browser. The search route leaves it out. `null` when the user has no actions. |

Each `SpotlightGroup` has an `id`, a `label` and `items`. Each `SpotlightItem` has a `name`, a `description` (`string | null`), a `link`, an `icon` (a Lucide name or `null`) and, in the actions group, `keywords` (`string[]`). See [Command Palette](../usage/command-palette.md) and [Extending the Command Palette](../extending/command-palette.md).

### `realtime`

| Key | Type | What it is |
|---|---|---|
| `enabled` | `boolean` | Whether the screens should subscribe. |
| `channel` | `string` | The private channel without the `private-` prefix: `ecommerce.admin`. |
| `events` | `Record<string, string>` | Broadcast names mapped to their Echo event names: `orderStatusChanged`, `paymentSucceeded`, `stockChanged` and `reviewSubmitted`, each to the same name with a leading dot. |
| `header` | `string` | The header a broadcast reload names its broadcast in: `X-Ecommerce-Admin-Broadcast`. |

`enabled` is `true` only when the user is signed in, `realtime.enabled` is `true`, the engine's `artisanpack.ecommerce.graphql.subscriptions` is `true`, `rebing/graphql-laravel` is installed, and the user holds `order.viewAny`, `product.viewAny` and `webhookSubscription.viewAny`. See [Real-Time Updates](../usage/real-time.md).

## When it is built

The prop is shared as a closure, so it is built only when Inertia includes it in a response: on every full page load and every ordinary visit, but not on a partial reload whose `only` list leaves it out. Because building it pulls the queued toasts, a partial reload that skips `ecommerceAdmin` also leaves the toasts in the session until the flash expires. See [Toasts](toasts.md#partial-reloads).

## Adding your own keys

Add keys on the server with the `ap.ecommerceAdminInertia.sharedProps` filter. It receives the props and the request, and must return the props:

```php
// app/Providers/AppServiceProvider.php
use Illuminate\Http\Request;

public function boot(): void
{
	addFilter( 'ap.ecommerceAdminInertia.sharedProps', function ( array $props, Request $request ): array {
		$props['support'] = [
			'email' => config( 'mail.from.address' ),
			'label' => __( 'Contact support' ),
		];

		return $props;
	} );
}
```

The filter runs on every admin response that includes `ecommerceAdmin`, so keep it cheap: cache anything that queries. Use a key of your own, prefixed with your package's name if you ship a satellite. Changing or removing the built-in keys breaks the layout.

Read the key on the client with a narrowing check, since it is typed as `unknown`:

```ts
import type { EcommerceAdminSharedProps } from '@artisanpack-ui/ecommerce-admin-core';

interface SupportProps {
  email: string;
  label: string;
}

function supportProps(shared: EcommerceAdminSharedProps): SupportProps | null {
  const support = shared.support;

  return null !== support && 'object' === typeof support ? (support as SupportProps) : null;
}
```

To change a page's props in the browser instead (every page, not only the shared prop), use the `HOOKS.pageProps` filter. See [Client Hooks](../extending/client-hooks.md). Your app's own Inertia shared props are kept on admin pages, beside `ecommerceAdmin`.
