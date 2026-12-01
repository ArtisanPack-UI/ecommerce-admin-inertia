---
title: Artisan Commands
menu_order: 30
meta_description: The Artisan commands the Inertia ecommerce admin ships, their options and output, its publish tags, and the engine commands it relies on.
---

# Artisan Commands

## `ecommerce-admin-inertia:install`

```bash
php artisan ecommerce-admin-inertia:install [--stack=react|vue] [--force]
```

Sets the admin up in a host application for a React or Vue front end.

| Option | What it does |
| --- | --- |
| `--stack=` | The front end the admin pages use: `react` or `vue` (case doesn't matter). When it's missing, the command asks, defaulting to `react`, or uses `react` when it can't ask (`--no-interaction`). Any other value prints "Choose a stack: react or vue." and the command fails. |
| `--force` | Overwrite a config file and root view you published before. |

It:

1. publishes `config/artisanpack/ecommerce-admin-inertia.php` (tag `ecommerce-admin-inertia-config`), then sets `inertia.stack` and `inertia.entry` for the stack. It only replaces the package defaults, so a config you already changed is left alone. If that config names another stack, it warns you to set `inertia.stack` yourself or run again with `--force`;
2. publishes the root view to `resources/views/vendor/ecommerce-admin-inertia/app.blade.php` (tag `ecommerce-admin-inertia-views`);
3. prints the front-end steps for the stack:
   - the `npm install` line for the packages and the `npm install --save-dev` line for the Vite plugin;
   - the entry file to create, with its contents;
   - the line to add to the `input` array of the `laravel()` plugin in `vite.config.js`;
   - the resolver lines for [booting the admin from your own Inertia entry](../installation/own-inertia-entry.md) instead;
   - a link to the installation docs;
4. checks that something grants access:
   - with `cms-framework`, reminds you to assign the `shop-manager` role or individual ecommerce permissions;
   - reports when the `ecommerce.admin` gate is defined;
   - otherwise warns that every admin screen will return 403 and prints an example gate;
5. creates the notification templates the engine's catalog registers. If that fails, usually because the engine tables aren't migrated yet, it reports the exception, warns, and carries on: the notifications screen creates the templates when it first opens.

It is safe to run again.

The packages, entry and plugin it prints for each stack:

| Stack | npm packages | Vite plugin | Entry |
| --- | --- | --- | --- |
| `react` | `@artisanpack-ui/ecommerce-admin-react`, `@artisanpack-ui/ecommerce-admin-core`, `@inertiajs/react`, `react`, `react-dom` | `@vitejs/plugin-react` | `resources/js/ecommerce-admin.tsx` |
| `vue` | `@artisanpack-ui/ecommerce-admin-vue`, `@artisanpack-ui/ecommerce-admin-core`, `@inertiajs/vue3`, `vue` | `@vitejs/plugin-vue` | `resources/js/ecommerce-admin.ts` |

The entry files are the ones in [React](../installation/react.md) and [Vue](../installation/vue.md). The command doesn't run npm or write any front-end file itself.

Unlike the Livewire admin's install command, it doesn't run `ecommerce:sync-permissions`: the engine syncs its permissions into `cms-framework` after every `php artisan migrate`.

## `ecommerce-admin-inertia:prune-imports`

```bash
php artisan ecommerce-admin-inertia:prune-imports
```

Deletes product imports, with their uploaded files, that were last touched more than seven days ago: completed, failed, and abandoned ones (left at the column-matching or check step, or still marked queued or running after their worker died). A running import saves its state every few seconds, so one in progress is never deleted. It prints how many it deleted, such as "Deleted 3 old imports."

The package doesn't schedule it. Schedule it daily:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command( 'ecommerce-admin-inertia:prune-imports' )->daily();
```

It looks only in `ecommerce-admin-inertia/imports` on the `imports.disk` disk. See [Product CSV Import and Export](../usage/product-csv.md).

## Publish tags

| Tag | Publishes | To |
| --- | --- | --- |
| `ecommerce-admin-inertia-config` | The config file | `config/artisanpack/ecommerce-admin-inertia.php` |
| `ecommerce-admin-inertia-views` | The root view | `resources/views/vendor/ecommerce-admin-inertia` |
| `ecommerce-admin-inertia-lang` | The translation catalogues | `lang/vendor/ecommerce-admin` |

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-config
```

## Engine commands the admin relies on

These belong to `artisanpack-ui/ecommerce`. See the [ecommerce engine docs](https://docs.artisanpackui.dev/ecommerce/home) for their options.

| Command | Use |
| --- | --- |
| `php artisan ecommerce:sync-permissions` | Register the ecommerce abilities as `cms-framework` permissions, and the `shop-manager` role. The engine runs it after every `php artisan migrate`; run it by hand if that sync failed. See [Authorization](../authorization.md). |
| `php artisan ecommerce:seed-demo` | Seed a demo store to explore the admin. See [Getting Started](../getting-started.md). |
| `vendor/bin/testbench ecommerce:lint:translations --no-engine --path=src --path=resources --lang=lang` | Check this package's translations, as its CI does. See [Localization](../localization.md). |
