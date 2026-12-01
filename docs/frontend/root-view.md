---
title: Root View
menu_order: 20
meta_description: The Blade view every admin page renders into, how to publish or replace it, and what a root view of your own must keep.
---

# Root View

Every admin page renders into one Blade view, `ecommerce-admin-inertia::app`. It is the admin's whole HTML shell: the React or Vue page draws everything inside `<body>`, including the sidebar and top bar.

## What it does

The view at `resources/views/app.blade.php`:

- sets `<html lang>` from the app locale (`pt_BR` becomes `pt-BR`) and `<html dir>` to `rtl` for right-to-left languages, so the layout mirrors;
- adds the `csrf-token` meta tag;
- sets a default `<title inertia>` of "Store admin · {app name}", which a page's `<Head>` replaces;
- embeds the locale's translations as JSON in `<script type="application/json" id="ecommerce-admin-translations">`;
- adds `@viteReactRefresh` when `inertia.stack` is `react`;
- loads the Vite entries: `inertia.entry`, passed through the `ap.ecommerceAdminInertia.layout.viteEntries` filter;
- renders `@inertiaHead` and, in a `<body class="ecommerce-admin">`, `@inertia`.

The translations and the entries load once, with the first page. Inertia visits between admin pages reuse them.

## Which view is used

`HandleAdminInertiaRequests` picks the root view from the `inertia.root_view` config key and falls back to `ecommerce-admin-inertia::app` when the key is empty:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'inertia' => [
	'stack'     => 'react',
	'root_view' => 'ecommerce-admin-inertia::app',
	'entry'     => 'resources/js/ecommerce-admin.tsx',
],
```

The middleware is added last to the admin's route group, after `admin.middleware`. It runs after any Inertia middleware your app has in its `web` group, so on admin routes the admin's root view wins, while your app's own shared props are kept beside `ecommerceAdmin`.

## Adding entries

To load another stylesheet or script on every admin page (your brand's fonts, an analytics snippet), add it with the filter rather than editing the view. Return an array of Vite entry paths; empty and non-string values are dropped, and an empty array loads no entries at all:

```php
// app/Providers/AppServiceProvider.php
public function boot(): void
{
	addFilter( 'ap.ecommerceAdminInertia.layout.viteEntries', function ( array $entries ): array {
		$entries[] = 'resources/css/admin-brand.css';

		return $entries;
	} );
}
```

Every entry must also be in the `input` array of the `laravel()` plugin in `vite.config.js`. The filter is listed in [Hooks](../reference/hooks.md), and the layout's other extension points in [Layout](../extending/layout.md).

## Publishing the view

Publish it to change the markup:

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-views
```

It is copied to `resources/views/vendor/ecommerce-admin-inertia/app.blade.php`, which Laravel then uses in place of the package's copy. `php artisan ecommerce-admin-inertia:install` publishes it too; pass `--force` to overwrite an earlier copy.

> **Note:** A published copy doesn't change when you upgrade. Compare it with the package's view after each upgrade.

## Using a root view of your own

Point `inertia.root_view` at your app's root view to boot the admin from your own Inertia entry. [Your Own Inertia Entry](../installation/own-inertia-entry.md) walks through the setup. Whatever view you use, keep these parts, or the admin breaks in the way listed:

| Keep | Without it |
|---|---|
| `lang` and `dir` on `<html>` from `Translations::htmlLang()` and `Translations::direction()` | Plural rules fall back to English and right-to-left locales don't mirror. |
| The `ecommerce-admin-translations` script element | Every string shows in English. |
| The `csrf-token` meta tag, or your own CSRF setup | Writes fail with 419. |
| `@viteReactRefresh` (React only) and an entry that resolves the admin pages | Nothing renders, or `EcommerceAdminPageNotFoundError` is thrown. |
| `@inertiaHead` and `@inertia` | Nothing renders. |

The translations element, written out:

```blade
@php
	use ArtisanPackUI\EcommerceAdminInertia\Support\Translations;
@endphp
<html lang="{{ Translations::htmlLang() }}" dir="{{ Translations::direction() }}">
<head>
	<script type="application/json" id="ecommerce-admin-translations">{!! Translations::json() !!}</script>
</head>
```

`Translations::json()` encodes `<`, `>`, `&`, `'` and `"`, so a translation can't close the script element. Output it unescaped (`{!! !!}`), as shown. The `Translations` class is described in [Localization](../localization.md) and in the [PHP API](../reference/php-api.md).
