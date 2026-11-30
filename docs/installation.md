---
title: Installation
menu_order: 20
meta_description: Install the Inertia ecommerce admin for React or Vue, configure it, and run it beside the Livewire admin.
---

# Installation

## Requirements

- PHP 8.3+ with the `bcmath` and `intl` extensions
- Laravel 12 or 13
- `artisanpack-ui/ecommerce` 1.x, installed and migrated
- `inertiajs/inertia-laravel` 2.x or 3.x (installed with the package)
- Node 20+ and Vite

## Installing the package

```bash
composer require artisanpack-ui/ecommerce-admin-inertia
```

The service provider is discovered automatically and registers the admin with the engine's satellite registry.

## Running the install command

```bash
php artisan ecommerce-admin-inertia:install --stack=react
```

| Option | What it does |
|---|---|
| `--stack=react\|vue` | The front end the admin pages use. Asked for when omitted; `react` when not interactive. |
| `--force` | Overwrites a previously published config file and root view. |

The command:

1. Publishes the config to `config/artisanpack/ecommerce-admin-inertia.php` and sets `inertia.stack` and `inertia.entry` for the stack.
2. Publishes the root view to `resources/views/vendor/ecommerce-admin-inertia/app.blade.php`.
3. Prints the npm packages, the Vite entry file and the resolver lines.
4. Warns when nothing grants admin access.

## Setting up the front end

### React

```bash
npm install @artisanpack-ui/ecommerce-admin-react @artisanpack-ui/ecommerce-admin-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

```tsx
// resources/js/ecommerce-admin.tsx
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';
import { createRoot } from 'react-dom/client';

createInertiaApp({
    resolve: (name) => resolveEcommerceAdminPage(name),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
```

### Vue

```bash
npm install @artisanpack-ui/ecommerce-admin-vue @artisanpack-ui/ecommerce-admin-core @inertiajs/vue3 vue
npm install --save-dev @vitejs/plugin-vue
```

```ts
// resources/js/ecommerce-admin.ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-vue';
import { createApp, h } from 'vue';

createInertiaApp({
    resolve: (name) => resolveEcommerceAdminPage(name),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) }).use(plugin).mount(el);
    },
});
```

### Adding the entry to Vite

```js
// vite.config.js
laravel({
    input: [ 'resources/css/app.css', 'resources/js/app.js', 'resources/js/ecommerce-admin.tsx' ],
    refresh: true,
}),
```

### Booting the admin from your own Inertia entry

By default the admin renders into its own root view with its own entry, so your app's Inertia setup is untouched. To serve the admin from your app's entry instead, point `inertia.root_view` at your root view and resolve the admin pages there. Your root view then needs the translations element described in [Front End](frontend.md#the-root-view).

```ts
import { isEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-core';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';

createInertiaApp({
    resolve: (name) => isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name),
    // ...
});
```

## Configuration

Publish the config on its own with:

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-config
```

The keys match the Livewire admin's, plus the `inertia` block. Every key is listed in the [Reference](reference.md#configuration).

## Granting access

A user reaches the admin when they hold at least one engine ability that a navigation entry needs, or the `ecommerce.admin` gate. Define the gate in a service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define( 'ecommerce.admin', fn ( $user ) => $user->is_admin );
```

With cms-framework installed, the engine's abilities are RBAC permissions: assign the shop-manager role, or individual ecommerce permissions, to your staff.

## Running beside the Livewire admin

Both admins use the route names `artisanpack.ecommerce.admin.*` and the path `/ecommerce-admin`. To run them in one app (while migrating, or to compare them), give this one its own path and route-name prefix:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
    'route_prefix'      => 'ecommerce-admin-inertia',
    'route_name_prefix' => 'artisanpack.ecommerce.admin-inertia.',
    // ...
],
```

## Publishing the views and translations

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-views
php artisan vendor:publish --tag=ecommerce-admin-inertia-lang
```

Translations publish to `lang/vendor/ecommerce-admin`, the folder the Livewire admin uses, so one set of overrides serves both.
