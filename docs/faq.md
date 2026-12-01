---
title: FAQ
menu_order: 95
meta_description: "Short answers about the Inertia ecommerce admin: stacks, versions, access, cms-framework, translations, exports and running beside the Livewire admin."
---

# FAQ

## Do I need the Livewire admin too?

No. This package is the admin for Inertia apps, with the same screens, routes, config keys and permissions as ecommerce-admin-livewire. You can run both while you migrate; see [Running Beside Livewire](installation/beside-livewire.md).

## Can I use React and Vue at the same time?

No. `inertia.stack` picks one, and you install that stack's page package: `@artisanpack-ui/ecommerce-admin-react` or `@artisanpack-ui/ecommerce-admin-vue`. See [React](installation/react.md) or [Vue](installation/vue.md).

## Do the four packages need the same version?

Yes. The Composer package, `-core`, `-react` and `-vue` release together and share one version number. Keep them on the same version; a mismatch usually shows up as `EcommerceAdminPageNotFoundError` or props a page doesn't expect.

## Why are the page names not file paths?

So one controller serves both front ends. Each front-end package maps the names to its own files. See [Pages](frontend/pages.md).

## Can I boot the admin from my app's own Inertia entry?

Yes. Point `inertia.root_view` at your root view, resolve admin pages with `isEcommerceAdminPage()` and `resolveEcommerceAdminPage()`, and keep the translations element. See [Your Own Inertia Entry](installation/own-inertia-entry.md).

## Which versions are supported?

PHP 8.3+, Laravel 12 or 13, and Inertia 2 or 3 (`inertiajs/inertia-laravel` `^2.0|^3.0`). CI runs every combination. See [Requirements](installation/requirements.md).

## Why does every screen return 403?

The engine denies every ability by default. Define the `ecommerce.admin` gate, individual `ecommerce.{resource}.{action}` abilities, or (with cms-framework) assign the `shop-manager` role. See [Authorization](authorization.md).

## Can I give staff access to only some screens?

Yes. Grant the abilities for those screens and actions only. Screens a user can't open are left out of the navigation and the command palette. Inventory has its own abilities, so warehouse staff can adjust stock without editing products. See [Authorization](authorization.md).

## Do I need cms-framework?

No. The admin always renders in its own root view with its own sidebar. With cms-framework installed, the admin's navigation also joins the CMS admin menu (turn that off with `admin.auto_register_cms_nav`), and the engine's abilities are registered as RBAC permissions with a `shop-manager` role.

## Can I change the URL?

Set `admin.route_prefix`. Route names stay under `admin.route_name_prefix` (`artisanpack.ecommerce.admin.`). See [Configuration](reference/configuration.md).

## How do I add two-factor authentication?

Add your 2FA middleware to `admin.middleware`. Neither the engine nor the admin applies it.

## Can my package add a screen, panel or tab?

Yes. Add navigation entries with a filter, and panels and tabs through the server registries plus a client component registered with `HOOKS.register`. See [Extending](extending.md).

## Does the admin have its own database tables?

No. It reads and writes the engine's tables through the engine's services and ships no migrations.

## Can I export to Excel or PDF?

No. Table exports are CSV, capped at `tables.export_max_rows` rows.

## How do I try it with data?

Run `php artisan ecommerce:seed-demo` against an empty development database. See [The demo store](advanced.md#the-demo-store).

## Which languages does it ship?

English, Spanish, French, German, Brazilian Portuguese, Japanese, Simplified Chinese, Italian and Arabic. The last five are machine-translated and waiting for review. Right-to-left languages get a right-to-left layout. See [Localization](localization.md).

## Where do I change a translation?

Publish the catalogs with `php artisan vendor:publish --tag=ecommerce-admin-inertia-lang` and edit `lang/vendor/ecommerce-admin/{locale}.json`. The Livewire admin reads the same folder. See [Localization](localization.md#overriding-strings).

## Is it accessible?

It targets WCAG 2.2 AA, with the same design and behavior as the Livewire admin. See [Accessibility](accessibility.md).

## Does it work without real-time updates?

Yes. Real-time updates are off by default (`realtime.enabled`). Screens show current data on each visit either way. See [Real-Time Updates](usage/real-time.md).
