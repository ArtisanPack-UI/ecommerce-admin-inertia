---
title: Getting Started
menu_order: 10
---

# Getting Started

This gets the admin running in a Laravel app that already has the ecommerce engine installed and migrated.

## Install the packages

```bash
composer require artisanpack-ui/ecommerce-admin-inertia
php artisan ecommerce-admin-inertia:install --stack=react
```

The install command publishes `config/artisanpack/ecommerce-admin-inertia.php` and the root view, then prints the npm packages, the Vite entry and the lines to add. For React:

```bash
npm install @artisanpack-ui/ecommerce-admin-react @artisanpack-ui/ecommerce-admin-core @inertiajs/react react react-dom
npm install --save-dev @vitejs/plugin-react
```

## Add the Vite entry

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

Add it to the `input` array of the `laravel()` plugin in `vite.config.js`, with `@vitejs/plugin-react` in `plugins`.

## Let your staff in

Define the `ecommerce.admin` gate, or grant engine abilities, in a service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define( 'ecommerce.admin', fn ( $user ) => $user->is_admin );
```

## Open the admin

Run `npm run dev` and visit `/ecommerce-admin`.

## Next steps

- [Installation](installation.md) covers [Vue](installation/vue.md), [your own Inertia entry](installation/own-inertia-entry.md) and running [beside the Livewire admin](installation/beside-livewire.md).
- [Authorization](authorization.md) lists the ability behind each screen.
- [Front end](frontend.md) explains the page names, the resolver and the props every page receives.
