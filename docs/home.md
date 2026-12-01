---
title: Overview
menu_order: 0
meta_description: The ArtisanPack UI ecommerce admin for Inertia apps, with React and Vue front ends.
---

# Overview

The ecommerce admin for Laravel apps that use Inertia. It is the Inertia port of [ecommerce-admin-livewire](https://docs.artisanpackui.dev/ecommerce-admin-livewire/home): the same screens and designs, routes, configuration keys and permissions, with pages written in React or Vue.

Matches `ecommerce-admin-livewire` 2.0.0 design.

## Features

- Admin routes, controllers and props for every screen, rendered as stack-neutral Inertia pages
- React pages in `@artisanpack-ui/ecommerce-admin-react` and Vue pages in `@artisanpack-ui/ecommerce-admin-vue`, built on the ArtisanPack UI design system
- Shared prop types, translations, money helpers, client hooks and registries in `@artisanpack-ui/ecommerce-admin-core`
- Every Livewire admin screen: dashboard, orders, products and catalog, customers, promotions, shipping and tax, notifications, webhooks, kanban boards, reports and settings
- The command palette, product CSV import and export, and optional real-time updates
- The same extension points as the Livewire admin: navigation, dashboard widgets, palette providers, order panels, customer tabs, product-type panels, settings tabs, config forms, pickers and resource tables, plus client hooks for the React and Vue pages
- The engine's permissions, rate limits and satellite registration, as in the Livewire admin
- Translations in nine languages, with right-to-left layouts

## The four packages

| Package | Install with | Holds |
|---|---|---|
| `artisanpack-ui/ecommerce-admin-inertia` | Composer | Routes, controllers, props, the install command and the root view |
| `@artisanpack-ui/ecommerce-admin-core` | npm | Prop types, the stylesheet, translations, money helpers, hook names and registry contracts |
| `@artisanpack-ui/ecommerce-admin-react` | npm | The React pages |
| `@artisanpack-ui/ecommerce-admin-vue` | npm | The Vue pages |

All four share one version number. Install the Composer package, `-core` and the pages for your stack.

## Requirements

- PHP 8.3+ and Laravel 12 or 13
- `artisanpack-ui/ecommerce` 1.x
- `inertiajs/inertia-laravel` 2.x or 3.x
- Node 20+ and Vite

The full list is in [Requirements](installation/requirements.md).

## Quick install

```bash
composer require artisanpack-ui/ecommerce-admin-inertia
php artisan ecommerce-admin-inertia:install --stack=react
```

## Next steps

- [Getting started](getting-started.md): the admin running in a few minutes.
- [Installation](installation.md): the full setup for [React](installation/react.md) or [Vue](installation/vue.md).
- [Usage](usage.md): the screens, the dashboard, the command palette and product imports.
- [Extending](extending.md): add panels, tabs, widgets, columns and more from your app or package.
- [Reference](reference.md): configuration, hooks, routes, commands, the PHP API and the TypeScript exports.
