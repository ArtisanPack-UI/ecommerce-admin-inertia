---
title: Your Own Inertia Entry
menu_order: 40
meta_description: Serve the Inertia ecommerce admin from your app's own root view and Vite entry instead of the admin's separate ones.
---

# Your Own Inertia Entry

By default the admin renders into its own root view (`ecommerce-admin-inertia::app`) and boots from its own Vite entry, so your app's Inertia setup is untouched. If your app already runs Inertia on the same stack, you can serve the admin from your app's root view and entry instead: one bundle, and Inertia visits between your pages and the admin without a full page load.

## How the two setups differ

| | Separate entry (default) | Your own entry |
| --- | --- | --- |
| Root view | `ecommerce-admin-inertia::app` | Your root view, such as `app` |
| Vite entry | `inertia.entry`, loaded by the admin's root view | Your app's entry |
| Resolver | `resolveEcommerceAdminPage()` alone | Your resolver, handing admin pages to `resolveEcommerceAdminPage()` |
| `ap.ecommerceAdminInertia.layout.viteEntries` | Applies | Not used: your root view decides what it loads |
| Links from your Inertia pages to the admin | Plain links (a full page load) | Inertia links work |

## 1. Install the pages package

Install the npm packages for your stack as in [React](react.md) or [Vue](vue.md), but skip the separate entry file and its `vite.config.js` input.

## 2. Point the admin at your root view

```php
// config/artisanpack/ecommerce-admin-inertia.php
'inertia' => [
	'stack'     => 'react',
	'root_view' => 'app',
	'entry'     => 'resources/js/app.tsx',
],
```

`root_view` is any Blade view name. The admin's routes run their own Inertia middleware after your `web` group, so admin pages render into this view and your app's shared props are kept alongside the admin's `ecommerceAdmin` prop. With your own root view, `entry` is only read if your view reads it.

## 3. Add the admin's pieces to your root view

Your root view needs four things the admin's own root view provides:

- **The translations element.** The admin reads its strings from it. It's sent with the first full page load only, and Inertia visits don't resend it, so include it on every page, not only admin ones. Otherwise a user who lands on one of your pages and then follows an Inertia link into the admin sees English strings. The element holds the locale your page rendered in: the admin's middleware sets the user's locale on admin requests only, so if your pages pick a different locale (for example `config( 'app.locale' )` instead of the user's), the admin keeps that catalog and `lang` after an Inertia link from one of your pages. Select the locale the same way on your pages, or link into the admin with a plain `<a href>` so it loads in full.
- **`lang` and `dir` on `<html>`** from the app locale. The admin's plural rules follow `lang`, and right-to-left locales need `dir="rtl"`.
- **`class="ecommerce-admin"` on `<body>`** for admin pages. The admin stylesheet gives the page its background, color and font through that class.
- **`@viteReactRefresh`** before `@vite`, for React. It's what lets React Refresh work with the dev server.

```blade
{{-- resources/views/app.blade.php --}}
@php
	use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
	use ArtisanPackUI\EcommerceAdminInertia\Support\Translations;
@endphp
<!DOCTYPE html>
<html lang="{{ Translations::htmlLang() }}" dir="{{ Translations::direction() }}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<script type="application/json" id="ecommerce-admin-translations">{!! Translations::json() !!}</script>
	@viteReactRefresh
	@vite( [ 'resources/js/app.tsx' ] )
	@inertiaHead
</head>
<body @class( [ 'ecommerce-admin' => Pages::isAdminPage( $page['component'] ) ] )>
	@inertia
</body>
</html>
```

`Translations::json()` escapes its output for a `<script>` element, so `{!! !!}` is safe here. The element has `type="application/json"`, so it never runs and needs no CSP nonce.

> **Note:** The `ecommerce-admin` body class only changes when the browser loads a page in full. After an Inertia visit from one of your pages into the admin, the body keeps the class it had. The same goes the other way: after an Inertia visit from the admin to one of your pages, the body keeps `ecommerce-admin`. If your own pages and the admin need different page backgrounds, link between them with a plain `<a href>` in both directions.

## 4. Resolve the admin pages in your entry

Hand names that start with `EcommerceAdmin/` to the admin's resolver, and everything else to yours. Import the admin stylesheet once, and call `loadTranslations()` before the first page renders so the admin reads its strings.

### React

```tsx
// resources/js/app.tsx
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { isEcommerceAdminPage, loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

loadTranslations();

const resolveAppPage = (name: string) =>
  resolvePageComponent(`./Pages/${name}.tsx`, import.meta.glob('./Pages/**/*.tsx'));

createInertiaApp({
  resolve: (name) => (isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name)),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

### Vue

```ts
// resources/js/app.ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { isEcommerceAdminPage, loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createApp, h, type DefineComponent } from 'vue';

loadTranslations();

const resolveAppPage = (name: string) =>
  resolvePageComponent(`./Pages/${name}.vue`, import.meta.glob<DefineComponent>('./Pages/**/*.vue'));

createInertiaApp({
  resolve: (name) => (isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name)),
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
});
```

`resolveAppPage` stands for whatever your app resolves pages with today. Admin pages set their own layout, so your resolver shouldn't wrap them in your app's layout.

The admin's page names, and the resolver convention behind `resolveEcommerceAdminPage()`, are in [Pages](../frontend/pages.md). The root view's contract is in [Root View](../frontend/root-view.md).

## 5. Build

```bash
npm run build
```

Your entry already sits in the `input` of the `laravel()` plugin, so `vite.config.js` needs only the React or Vue plugin.
