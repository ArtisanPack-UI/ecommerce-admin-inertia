---
title: Troubleshooting
menu_order: 99
meta_description: Symptoms, causes and fixes for common problems with the Inertia ecommerce admin, from blank pages and 403s to translations and real-time updates.
---

# Troubleshooting

## "Unable to locate file in Vite manifest"

**Cause:** The root view loads `inertia.entry` (and anything added with `ap.ecommerceAdminInertia.layout.viteEntries`), but that entry isn't in your Vite build.

**Fix:** Add the entry to the `input` array of the `laravel()` plugin in `vite.config.js`, then run `npm run build`, or keep `npm run dev` running. In tests, call `$this->withoutVite()`.

## The admin page is blank

**Cause:** One of these:

- The entry doesn't boot Inertia with the admin's resolver, or isn't the file `inertia.entry` names.
- `inertia.stack` doesn't match the entry: with `react`, the root view adds `@viteReactRefresh`, which a Vue build can't serve.
- A root view of your own (`inertia.root_view`) is missing `@inertia` or `@inertiaHead`.

**Fix:** Run `php artisan ecommerce-admin-inertia:install --stack=react` (or `vue`) and compare your entry and config with what it prints. Check the browser console for the error. See [React](installation/react.md), [Vue](installation/vue.md) or [Your Own Inertia Entry](installation/own-inertia-entry.md).

## "No ecommerce admin page is registered as …"

**Cause:** The resolver has no page under that name, so it threw `EcommerceAdminPageNotFoundError`. Usually `-react` or `-vue` is on a different version from the Composer package, which renders a page the front end doesn't have yet. It also happens when a host resolver sends a non-admin name to `resolveEcommerceAdminPage()`.

**Fix:** Install the same version of all four packages. In a combined resolver, send only names for which `isEcommerceAdminPage()` is true to the admin's resolver. See [Pages](frontend/pages.md).

## The admin is unstyled

**Cause:** The admin's stylesheet or the design system's styles aren't loaded. The entry must import `@artisanpack-ui/ecommerce-admin-core/admin.css`, which uses the design system's `--apui-*` tokens.

**Fix:** Import the stylesheet at the top of the entry, make sure the design-system styles your stack's installation guide lists are loaded, and rebuild:

```ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
```

See [React](installation/react.md) or [Vue](installation/vue.md). To load a stylesheet of your own on every admin page, add it with `ap.ecommerceAdminInertia.layout.viteEntries`; see [Root View](frontend/root-view.md#adding-entries).

## Every screen returns 403

**Cause:** Nothing grants access yet. The engine denies every ability by default, and `EnsureAdminAccess` lets a user in only when at least one navigation entry is visible to them.

**Fix:** Define the umbrella gate in a service provider's `boot()`:

```php
// app/Providers/AppServiceProvider.php
use Illuminate\Support\Facades\Gate;

Gate::define( 'ecommerce.admin', fn ( $user ) => $user->is_admin );
```

With cms-framework, assign the `shop-manager` role or individual `ecommerce.*` permissions, and run `php artisan ecommerce:sync-permissions` if the permissions are missing. `php artisan ecommerce-admin-inertia:install` warns when the gate is missing. See [Authorization](authorization.md).

## One screen returns 403

**Cause:** The user can enter the admin but lacks that screen's ability.

**Fix:** Look up the screen's ability in [Authorization](authorization.md) or [Routes](reference/routes.md) and grant it. Inventory uses `inventory.*`, not `product.*`.

## Writes fail with 419

**Cause:** The CSRF token is missing or the session expired. A root view of your own may be missing the `csrf-token` meta tag.

**Fix:** Keep `<meta name="csrf-token" content="{{ csrf_token() }}">` in the root view, and reload the page after a long idle. Make sure `admin.middleware` includes `web`, which starts the session.

## The admin shows English strings in another locale

**Cause:** One of these:

- A root view of your own is missing the `ecommerce-admin-translations` script element, or `lang` on `<html>`.
- The entry doesn't call `loadTranslations()` before the first page renders.
- The locale changed during an Inertia visit. The catalog only arrives with a full page load.
- An override uses a key that isn't in the package's `lang/en.json`, so it never reaches the browser.

**Fix:** Add the element and `lang` (see [Root View](frontend/root-view.md#using-a-root-view-of-your-own)), call `loadTranslations()` in the entry, send the user on with a full page load after changing their language, and override only existing keys. See [Localization](localization.md).

## Translation overrides don't show up

**Cause:** The override is in the wrong folder or locale file, or a long-running worker still holds the old catalog.

**Fix:** Put overrides in `lang/vendor/ecommerce-admin/{locale}.json` (not `ecommerce-admin-inertia`), keyed by the exact English string. Under Octane or another long-running worker, call `Translations::flush()` or restart the workers.

## Arabic shows the plural form for one item

**Cause:** An override in `lang/vendor/ecommerce-admin/ar.json` gives a plural key only two segments. Arabic picks from six.

**Fix:** Give every plain `singular|plural` key six segments in Arabic: zero, one, two, 3–10, 11–99 and other. See [Plural forms](localization.md#plural-forms).

## A right-to-left locale doesn't mirror

**Cause:** A root view of your own doesn't set `dir` on `<html>`, or the locale's language isn't in `Translations::RTL_LANGUAGES`.

**Fix:** Set `dir="{{ Translations::direction() }}"` on `<html>`. See [Right-to-left languages](localization.md#right-to-left-languages).

## A toast never appears

**Cause:** One of these:

- The write answered JSON or a redirect to a non-admin page, so no admin page pulled the toast.
- The visit used `only` without `ecommerceAdmin`, so the redirect after the write didn't read the toasts and the flash expired.
- A `HOOKS.toast` filter returned `null` for it.

**Fix:** Redirect back to an admin page with `back( 303 )`, include `ecommerceAdmin` in a write's `only` list, and check your client filters. See [Toasts](frontend/toasts.md).

## "This action has expired" or "That action was already submitted"

**Cause:** A one-time action token was refused. Tokens expire 12 hours after the page rendered, and each is spent on first use, so a second submit of the same form (a double click, a replay, or a page left open after the action ran) changes nothing.

**Fix:** Reload the page to get a fresh token and try again. Nothing was changed by the refused submit. See [One-time actions](advanced.md#one-time-actions).

## "Too many changes in a short time"

**Cause:** The user hit the engine's `ecommerce.admin.mutate` limiter, 120 writes a minute per user by default. Page loads and searches aren't counted.

**Fix:** Wait for the time in the message. To change the limit, redefine that rate limiter in your application. See [Middleware](advanced.md#middleware).

## The dashboard sales widget or report charts are missing

**Cause:** The user doesn't hold `report.view`. The sales widgets and the reports are hidden without it.

**Fix:** Grant the user `report.view`. See [Authorization](authorization.md).

## The command palette is missing or empty

**Cause:** One of these:

- `spotlight.enabled` is `false`, so `ecommerceAdmin.spotlight` is `null`.
- The user has searched more than 120 times in the last minute.
- The user holds none of the result sources' abilities.
- A provider added with `ap.ecommerceAdminInertia.spotlight.providers` throws.

**Fix:** Set `spotlight.enabled` to `true`, wait for the minute to pass, grant the abilities, or fix the provider. See [Command Palette](usage/command-palette.md).

## Real-time updates never arrive

**Cause:** Part of the real-time setup is missing. When a server-side requirement fails, `ecommerceAdmin.realtime.enabled` is `false` and the screens skip subscribing. When Echo or the broadcaster is missing, `enabled` can be `true` but nothing arrives.

**Fix:** Check the requirements the `enabled` prop covers:

1. `realtime.enabled` is `true` in this package's config.
2. `artisanpack.ecommerce.graphql.subscriptions` is `true` in the engine's config.
3. `rebing/graphql-laravel` is installed.
4. The user holds `order.viewAny`, `product.viewAny` and `webhookSubscription.viewAny`.

Then check the browser side, which the prop can't see: Laravel Echo is set up and connects, a broadcaster is running (for example `php artisan reverb:start`), and a queue worker handles broadcast jobs.

See [Real-Time Updates](usage/real-time.md).

## A product is read-only

**Cause:** Its type comes from a satellite that is not installed. The form shows a warning banner.

**Fix:** Reinstall the satellite, or change the product's type.

## A product import stalls or runs twice

**Cause:** No queue worker is running on the import queue, or the queue connection's `retry_after` is shorter than the job, so the queue hands the job out again while it is still running.

**Fix:**

- Run a queue worker on `imports.queue` (or the default queue when it is `null`).
- The job can run for up to an hour. Set the queue connection's `retry_after` above 3600 seconds.
- Use **Resume** to continue a stopped import from the next row.

See [Product CSV Import and Export](usage/product-csv.md).

## The admin's links open the Livewire admin's screens

**Cause:** Both admins are installed and use the same route names, `artisanpack.ecommerce.admin.*`. Whichever registers last wins.

**Fix:** Give this admin its own `admin.route_name_prefix` and `admin.route_prefix`. See [Running Beside Livewire](installation/beside-livewire.md).

## The admin does not appear in the cms-framework menu

**Cause:** One of these:

- `admin.auto_register_cms_nav` is `false`, or `admin.routes_enabled` is `false`.
- The user can't open any admin screen.
- A CMS menu entry already uses the same slug (`ecommerce-…`). The CMS entry wins.

**Fix:** Turn both config keys on, grant the user at least one screen's ability, or rename the conflicting CMS entry.

## Nothing from the admin is registered

**Cause:** The satellite was uninstalled through the engine's `SatelliteRegistry`, so the service provider wires no routes, views, commands or hooks. Only the config, registries and translations are still registered.

**Fix:** Reinstall the satellite through the engine. See [ecommerce](https://docs.artisanpackui.dev/ecommerce/home).
