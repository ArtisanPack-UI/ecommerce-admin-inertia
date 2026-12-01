---
title: Configuration
menu_order: 10
meta_description: Every key in config/artisanpack/ecommerce-admin-inertia.php, with its default and what it controls.
---

# Configuration

`php artisan ecommerce-admin-inertia:install` publishes the config to `config/artisanpack/ecommerce-admin-inertia.php`. You can also publish it with `php artisan vendor:publish --tag=ecommerce-admin-inertia-config`. It loads under the runtime key `artisanpack.ecommerce-admin-inertia`:

```php
config( 'artisanpack.ecommerce-admin-inertia.tables.per_page' ); // 25
```

Every key has a default, so you only need the keys you change. The keys match ecommerce-admin-livewire's, plus `admin.route_name_prefix` and the `inertia` block.

## Admin routes

| Key | Default | What it controls |
| --- | --- | --- |
| `admin.route_prefix` | `'ecommerce-admin'` | URL prefix for every admin route. Leading and trailing slashes are trimmed. |
| `admin.route_name_prefix` | `'artisanpack.ecommerce.admin.'` | Prefix of every admin route name. A missing trailing dot is added, and an empty value falls back to the default. Keep the default unless the admin runs [beside the Livewire admin](../installation/beside-livewire.md), which registers the same names. |
| `admin.middleware` | `[ 'web', 'auth' ]` | Middleware on every admin route, including the JSON routes the screens call (picker searches, the command palette, the navigation, notes, timelines). Add your 2FA and `verified` middleware here. The package appends its access check, its rate limiter and its Inertia middleware after these. |
| `admin.routes_enabled` | `true` | Set to `false` to register the routes yourself. Route names must stay under `admin.route_name_prefix` for the navigation and links to find them. With routes disabled the admin isn't added to the `cms-framework` menu. |
| `admin.auto_register_cms_nav` | `true` | Add the admin's navigation to the `cms-framework` admin menu when that package is installed. Has no effect without it. |

Every request that changes data (any method but `GET`, `HEAD` and `OPTIONS`) counts one attempt toward the engine's `ecommerce.admin.mutate` rate limiter. Page loads and the JSON reads the screens make cost nothing, and neither do `POST` routes marked as reads with the `ecommerceAdminRead` default (see [Routes](routes.md#rate-limiting-and-the-ecommerceadminread-default)). When the engine's `ecommerce.admin.mutate` limiter isn't defined, nothing is throttled. Over the limit, an Inertia request goes back to the page it came from with an error toast, so the form keeps its input. Other requests get a 429 with a `Retry-After` header and a `{ message, retry_after }` JSON body.

Route names look like `artisanpack.ecommerce.admin.orders.index`. See [Routes](routes.md).

## Inertia

| Key | Default | What it controls |
| --- | --- | --- |
| `inertia.stack` | `'react'` | The front end the pages are written in: `react` (`@artisanpack-ui/ecommerce-admin-react`) or `vue` (`@artisanpack-ui/ecommerce-admin-vue`). The install command sets it. The admin's root view adds `@viteReactRefresh` when it is `react`. |
| `inertia.root_view` | `'ecommerce-admin-inertia::app'` | The Blade view every admin page renders into. An empty value falls back to the default. Point it at your own root view to [boot the admin from your own entry](../installation/own-inertia-entry.md). |
| `inertia.entry` | `'resources/js/ecommerce-admin.tsx'` | The Vite entry the admin's root view loads. The install command sets it to `resources/js/ecommerce-admin.tsx` for React and `resources/js/ecommerce-admin.ts` for Vue. It must match the path in the `input` of the `laravel()` plugin in `vite.config.js`. Filter the loaded entries with `ap.ecommerceAdminInertia.layout.viteEntries`. |

The install command only replaces the package defaults of `inertia.stack` and `inertia.entry`. If you changed them already, it leaves them alone and warns when `inertia.stack` names another stack. See [Root View](../frontend/root-view.md) and [Layout](../extending/layout.md).

## Tables

| Key | Default | What it controls |
| --- | --- | --- |
| `tables.per_page` | `25` | Rows per page when the URL doesn't say otherwise. A value missing from `tables.per_page_values` falls back to the first value there. |
| `tables.per_page_values` | `[ 10, 25, 50, 100 ]` | The page sizes users can choose. A requested page size outside this list falls back to `tables.per_page`. Values below 1 are ignored, and an empty list means `[ 25 ]`. |
| `tables.export_max_rows` | `10000` | The most rows a single CSV export writes, at least 1. The user is told when an export was cut short. Applies to table exports, the product catalog export and the tax-rate export. |
| `tables.max_selection` | `0` | The most rows a user can tick one by one. `0` means the largest page size times 50. Bigger sets use "select all matching". |

See [Resource Tables](../extending/resource-tables.md).

## Command palette

| Key | Default | What it controls |
| --- | --- | --- |
| `spotlight.enabled` | `true` | Turn the palette and its Search button on or off. When off, the `ecommerceAdmin.spotlight` shared prop is `null`. |
| `spotlight.shortcut` | `'meta.k'` | The keyboard shortcut, in Alpine key-modifier form (`meta.k`, `ctrl.k`, `ctrl.shift.p`, `ctrl.slash`). An invalid value falls back to `meta.k`. `meta` opens the palette with ⌘ on Apple platforms and Ctrl elsewhere. |
| `spotlight.limit` | `5` | Results per provider (orders, products, customers, …). Clamped to 1–20. |

The palette searches through the admin's own `spotlight` route, so its searches run `admin.middleware` too. See [Command Palette](../usage/command-palette.md).

## Real-time updates

| Key | Default | What it controls |
| --- | --- | --- |
| `realtime.enabled` | `false` | Subscribe the dashboard, the orders list and the order page to the `private-ecommerce.admin` channel with Laravel Echo. |

The screens subscribe only when this key is on, the engine's `artisanpack.ecommerce.graphql.subscriptions` flag is on, `rebing/graphql-laravel` is installed, and the user can view orders, products and webhook subscriptions (the channel's own check). Otherwise the `ecommerceAdmin.realtime` shared prop says `enabled: false` and the pages behave as they do without Echo. See [Real-Time Updates](../usage/real-time.md).

## Imports

| Key | Default | What it controls |
| --- | --- | --- |
| `imports.disk` | `'local'` | Filesystem disk the uploaded CSV is kept on while a product import runs, under `ecommerce-admin-inertia/imports`. Use a disk every queue worker can read. |
| `imports.max_rows` | `5000` | The most rows one file accepts, at least 1. Applies to product imports, tax-rate imports and bulk stock adjustments. |
| `imports.queue` | `null` | Queue the product import job runs on. `null` or an empty string uses the connection's default queue. |

The import job can run for up to an hour. Set the queue connection's `retry_after` above 3600 seconds. Schedule `ecommerce-admin-inertia:prune-imports` daily to delete old imports; see [Artisan Commands](commands.md). See [Product CSV Import and Export](../usage/product-csv.md).

## Settings that live elsewhere

Some behavior the admin shows is configured in the engine, not here:

| Engine key | Effect in the admin |
| --- | --- |
| `artisanpack.ecommerce.base_currency` | The currency for the dashboard, reports and money amounts without a currency of their own |
| `artisanpack.ecommerce.currency.enabled` | The store's enabled currencies. Each adds a price row to the product form |
| `artisanpack.ecommerce.graphql.subscriptions` | Required for [real-time updates](../usage/real-time.md) |
| `artisanpack.ecommerce.localization.tax_labels` | Per-locale tax label ("Sales Tax") used on orders |
| `artisanpack.ecommerce.digital.disk`, `digital.allowed_disks` | The disks the digital product panel offers for files |
| `artisanpack.ecommerce.digital.download_limit`, `digital.download_expiry_days` | The digital product panel's default download limit and expiry |
| `artisanpack.ecommerce.fulfillment.allow_unpaid_shipments` | Whether the fulfillment panel offers shipments for unpaid orders |
| `artisanpack.ecommerce.features.scout` | Whether the products list's search also asks Laravel Scout for matches |

The engine also defines the `ecommerce.admin.mutate` rate limiter (120 writes a minute per user by default). Store settings that admins edit on the Settings screen are stored by the engine's settings repository, not in config files. See the [ecommerce engine docs](https://docs.artisanpackui.dev/ecommerce/home).
