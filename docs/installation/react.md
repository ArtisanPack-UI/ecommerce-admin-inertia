---
title: React
menu_order: 20
meta_description: Install the React pages for the Inertia ecommerce admin, add the Vite plugin and entry, and build.
---

# React

These steps set the admin up with `@artisanpack-ui/ecommerce-admin-react`. `php artisan ecommerce-admin-inertia:install --stack=react` prints the same packages and lines.

## 1. Run the install command

```bash
php artisan ecommerce-admin-inertia:install --stack=react
```

It publishes the config with `inertia.stack` set to `react` and `inertia.entry` set to `resources/js/ecommerce-admin.tsx`, and publishes the root view. See [Artisan Commands](../reference/commands.md).

## 2. Install the npm packages

```bash
npm install @artisanpack-ui/ecommerce-admin-react @artisanpack-ui/ecommerce-admin-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

| Package | Used for |
| --- | --- |
| `@artisanpack-ui/ecommerce-admin-react` | The admin pages and `resolveEcommerceAdminPage()` |
| `@artisanpack-ui/ecommerce-admin-core` | The admin stylesheet, translations, money helpers, hook names and prop types |
| `@inertiajs/react` | The Inertia client |
| `react`, `react-dom` | React |
| `@vitejs/plugin-react` | Compiles JSX and enables React Refresh in development |

Skip any you already have. Keep `@inertiajs/react` on the same major version as `inertiajs/inertia-laravel`.

## 3. Create the entry file

Create `resources/js/ecommerce-admin.tsx`:

```tsx
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';
import { createRoot } from 'react-dom/client';

loadTranslations();

createInertiaApp({
  resolve: (name) => resolveEcommerceAdminPage(name),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

The entry imports the admin stylesheet once, and hands every page name to the admin's resolver. The pages set their own layout and read their translations from the root view, so the entry needs nothing else. See [Pages](../frontend/pages.md) for how the resolver finds a page.

Vite compiles `.tsx` without a TypeScript setup of your own. If you'd rather use `.jsx`, name the file `resources/js/ecommerce-admin.jsx` and set `inertia.entry` to match.

## 4. Add the plugin and the entry to Vite

In `vite.config.js`, add the React plugin and list the entry in the `input` of the `laravel()` plugin:

```js
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
  plugins: [
    laravel({
      input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-admin.tsx'],
      refresh: true,
    }),
    react(),
  ],
});
```

Keep your app's own entries in `input`. The path you add must match `inertia.entry`, because the root view loads that entry with `@vite`.

## 5. Build

```bash
npm run build
```

Or run `npm run dev` while you work. The root view adds `@viteReactRefresh` when `inertia.stack` is `react`, so React Refresh works with the dev server.

Then [grant access](../installation.md#granting-access) and open `/ecommerce-admin`.

## Loading your own stylesheet too

The root view loads only `inertia.entry`. To add another entry, such as your app's stylesheet, use the `ap.ecommerceAdminInertia.layout.viteEntries` filter. See [Layout](../extending/layout.md).

## Booting from your own entry

To serve the admin from your app's existing Inertia entry and root view instead of a separate one, see [Your Own Inertia Entry](own-inertia-entry.md).
