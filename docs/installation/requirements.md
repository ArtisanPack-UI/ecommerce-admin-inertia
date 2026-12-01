---
title: Requirements
menu_order: 10
meta_description: The PHP, Laravel, Inertia, Node and npm packages the Inertia ecommerce admin needs, and the optional packages it uses when present.
---

# Requirements

## Server requirements

- **PHP 8.3+** with the `bcmath` and `intl` extensions
- **Laravel 12 or 13**
- **`artisanpack-ui/ecommerce` 1.x**, installed and migrated

Composer installs these with the package:

| Package | Version | Why |
| --- | --- | --- |
| `artisanpack-ui/ecommerce` | `^1.0` | The engine: models, services, policies, reports, settings |
| `inertiajs/inertia-laravel` | `^2.0` or `^3.0` | Renders the admin pages |
| `artisanpack-ui/core` | `^1.0` | Shared helpers |
| `artisanpack-ui/hooks` | `^1.2` | The server filters used to [extend the admin](../extending.md) |
| `artisanpack-ui/security` | `^1.0.3` or `^2.0` | Output escaping and sanitization |

Your app doesn't need an Inertia setup of its own. The admin's routes run their own Inertia middleware and render into the admin's own root view, so an app with no other Inertia pages works too.

The package has no migrations. It reads and writes the engine's tables through the engine's services.

## Front-end requirements

The admin pages are drawn by one of two npm packages. Pick the one that matches your app:

| Stack | Pages package | Built on |
| --- | --- | --- |
| React | `@artisanpack-ui/ecommerce-admin-react` | `@artisanpack-ui/react` |
| Vue | `@artisanpack-ui/ecommerce-admin-vue` | `@artisanpack-ui/vue` |

Both need:

- **Node 20+**
- **Vite** with `laravel-vite-plugin`, plus `@vitejs/plugin-react` or `@vitejs/plugin-vue`
- **`@artisanpack-ui/ecommerce-admin-core`**, which holds the admin stylesheet, translations, money helpers, hook names and prop types
- **The Inertia client for your stack** (`@inertiajs/react` or `@inertiajs/vue3`), on the same major version as `inertiajs/inertia-laravel`
- **`react` and `react-dom`**, or **`vue`**

The Composer package and the three npm packages share one version number. Keep them on the same version.

The admin's own styles come from `@artisanpack-ui/ecommerce-admin-core/admin.css`, which uses the design system's `--apui-*` tokens and no Tailwind or daisyUI.

See [React](react.md) or [Vue](vue.md) for the install steps.

## Optional packages

The admin detects these at runtime and uses them when present:

| Package | What it adds |
| --- | --- |
| `artisanpack-ui/cms-framework` | The admin joins the CMS admin menu, and the engine registers its abilities as RBAC permissions with a `shop-manager` role |
| `artisanpack-ui/media-library` | Product, variant and category images are picked in the media library's modal. Without it, image fields take a URL |
| `artisanpack-ui/icons` | Icon pickers on the order sub-status screen. Without it, the icon is a plain text field |
| `artisanpack-ui/accessibility` | Contrast warnings on order sub-status and kanban column colors |
| `artisanpack-ui/ecommerce-kanban-inertia` or `artisanpack-ui/ecommerce-kanban-livewire` | "Open board" links from order detail and the kanban board settings |
| `rebing/graphql-laravel` | [Real-time updates](../usage/real-time.md). The engine registers the `ecommerce.admin` broadcast channel only when it is installed |

Table exports are CSV and need no extra package.

## Real-time updates

Live updates are off by default. Turning them on needs `rebing/graphql-laravel`, Laravel Echo on the page, a broadcaster such as Reverb, the engine's `artisanpack.ecommerce.graphql.subscriptions` flag and the admin's `realtime.enabled` key. See [Real-Time Updates](../usage/real-time.md).
