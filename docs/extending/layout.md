---
title: Layout
menu_order: 110
meta_description: Change which Vite entries the Inertia ecommerce admin's root view loads, or replace the root view itself.
---

# Layout

Every admin page renders into the root view, `ecommerce-admin-inertia::app` (the `inertia.root_view` config key). It loads the admin's Vite entry, `inertia.entry`, which boots Inertia with the admin's page resolver. Change which entries it loads with the `ap.ecommerceAdminInertia.layout.viteEntries` filter.

The sidebar, header and command palette are drawn by the React or Vue pages from the shared props, not by the root view, so you extend them through [Navigation](navigation.md) and [Command palette providers](command-palette.md).

## The filter

```php
applyFilters( 'ap.ecommerceAdminInertia.layout.viteEntries', array $entries ): array
```

| Default | Meaning |
| --- | --- |
| `[ config( 'artisanpack.ecommerce-admin-inertia.inertia.entry' ) ]` | Passed to `@vite()` in the root view's `<head>`. The entry defaults to `resources/js/ecommerce-admin.tsx` for React and `resources/js/ecommerce-admin.ts` for Vue (`ecommerce-admin-inertia:install` sets it). |

Values that aren't non-empty strings are dropped. Return an empty array to load nothing. With `inertia.stack` set to `react`, the root view also adds `@viteReactRefresh`.

Each entry must be in the `input` array of the `laravel()` plugin in your `vite.config.js`.

## Add your own stylesheet

Keep the admin's entry and add one of yours, for styles your panels and tabs need:

```php
addFilter( 'ap.ecommerceAdminInertia.layout.viteEntries', function ( array $entries ): array {
	$entries[] = 'resources/css/ecommerce-admin-extras.css';

	return $entries;
} );
```

## Use a different entry

Point the admin at a different entry, such as one that also imports your satellite's client registrations:

```php
addFilter( 'ap.ecommerceAdminInertia.layout.viteEntries', fn (): array => [ 'resources/js/admin.tsx' ] );
```

To change the entry for every request, set `inertia.entry` in `config/artisanpack/ecommerce-admin-inertia.php` instead. Whichever entry loads must import `@artisanpack-ui/ecommerce-admin-core/admin.css` and boot Inertia with `resolveEcommerceAdminPage()`. See [React](../installation/react.md) or [Vue](../installation/vue.md).

## Changing the root view itself

Publish the view and edit it:

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-views
```

The published copy at `resources/views/vendor/ecommerce-admin-inertia/app.blade.php` takes over. Or set `inertia.root_view` to a view of your own, for example to serve the admin from your app's Inertia entry. A root view must keep the translations element, `lang` and `dir` on `<html>`, and `@inertia`. See [Root view](../frontend/root-view.md) and [Your own Inertia entry](../installation/own-inertia-entry.md).
