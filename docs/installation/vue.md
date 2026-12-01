---
title: Vue
menu_order: 30
meta_description: Install the Vue pages for the Inertia ecommerce admin, add the Vite plugin and entry, and build.
---

# Vue

These steps set the admin up with `@artisanpack-ui/ecommerce-admin-vue`. `php artisan ecommerce-admin-inertia:install --stack=vue` prints the same packages and lines.

## 1. Run the install command

```bash
php artisan ecommerce-admin-inertia:install --stack=vue
```

It publishes the config with `inertia.stack` set to `vue` and `inertia.entry` set to `resources/js/ecommerce-admin.ts`, and publishes the root view.

> **Note:** When the config is already published, the command only rewrites the default `'stack'` and `'entry'` lines. If you've customized the file and it still names React, the command leaves it alone and prints a warning, and the root view keeps loading the React entry. Set `inertia.stack` to `vue` and `inertia.entry` to `resources/js/ecommerce-admin.ts` yourself, or run the command again with `--force`, which replaces the config file. See [Artisan Commands](../reference/commands.md).

## 2. Install the npm packages

```bash
npm install @artisanpack-ui/ecommerce-admin-vue @artisanpack-ui/ecommerce-admin-core @inertiajs/vue3 vue
npm install --save-dev @vitejs/plugin-vue
```

| Package | Used for |
| --- | --- |
| `@artisanpack-ui/ecommerce-admin-vue` | The admin pages and `resolveEcommerceAdminPage()` |
| `@artisanpack-ui/ecommerce-admin-core` | The admin stylesheet, translations, money helpers, hook names and prop types |
| `@inertiajs/vue3` | The Inertia client |
| `vue` | Vue 3 |
| `@vitejs/plugin-vue` | Compiles single-file components |

Skip any you already have. Keep `@inertiajs/vue3` on the same major version as `inertiajs/inertia-laravel`.

## 3. Create the entry file

Create `resources/js/ecommerce-admin.ts`:

```ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-vue';
import { createApp, h } from 'vue';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceAdminPage(name),
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el);
  },
});
```

The entry imports the admin stylesheet once, and hands every page name to the admin's resolver. The pages set their own layout and read their translations from the root view, so the entry needs nothing else. See [Pages](../frontend/pages.md) for how the resolver finds a page.

Vite compiles `.ts` without a TypeScript setup of your own. If you'd rather use `.js`, name the file `resources/js/ecommerce-admin.js` and set `inertia.entry` to match.

## 4. Add the plugin and the entry to Vite

In `vite.config.js`, add the Vue plugin and list the entry in the `input` of the `laravel()` plugin:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-admin.ts'],
      refresh: true,
    }),
    vue(),
  ],
});
```

Keep your app's own entries in `input`. The path you add must match `inertia.entry`, because the root view loads that entry with `@vite`.

## 5. Build

```bash
npm run build
```

Or run `npm run dev` while you work.

Then [grant access](../installation.md#granting-access) and open `/ecommerce-admin`.

## Loading your own stylesheet too

The root view loads only `inertia.entry`. To add another entry, such as your app's stylesheet, use the `ap.ecommerceAdminInertia.layout.viteEntries` filter. See [Layout](../extending/layout.md).

## Booting from your own entry

To serve the admin from your app's existing Inertia entry and root view instead of a separate one, see [Your Own Inertia Entry](own-inertia-entry.md).
