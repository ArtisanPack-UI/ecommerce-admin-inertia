---
title: Troubleshooting
menu_order: 99
---

# Troubleshooting

## Every admin page returns 403

Nothing grants the user access. Define the `ecommerce.admin` gate or grant engine abilities, then sign in again. `php artisan ecommerce-admin-inertia:install` warns when the gate is missing.

## "Unable to locate file in Vite manifest"

The root view loads `inertia.entry`, which isn't built. Add the entry to the `input` array of the `laravel()` plugin in `vite.config.js` and run `npm run build` (or `npm run dev`).

## "No ecommerce admin page is registered as …"

The page package doesn't have that page, usually because `-react` or `-vue` is on a different version from the Composer package. Install the same version of all four packages.

## The admin shows English strings in another locale

The root view embeds the translations. A custom root view (`inertia.root_view`) needs the `ecommerce-admin-translations` element; see [Front End](frontend.md#the-root-view). Also check that the entry calls `loadTranslations()`, or uses the React or Vue package's app setup, which does.

## "Too many changes in a short time"

The user hit the engine's `ecommerce.admin.mutate` limiter (120 writes a minute by default). Raise `artisanpack.ecommerce.rate_limits.admin.mutate.per_user` in the engine's config if your staff legitimately need more.

## The admin links point to the Livewire admin's screens

Both admins use the same route names. Give this one its own `admin.route_name_prefix` and `admin.route_prefix`; see [Running beside the Livewire admin](installation.md#running-beside-the-livewire-admin).
