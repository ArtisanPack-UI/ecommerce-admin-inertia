---
title: Installation
menu_order: 20
meta_description: Install the Inertia ecommerce admin, publish its config and root view, set up React or Vue, and grant your staff access.
---

# Installation

Everything you need to install the Inertia ecommerce admin and wire it into your application.

- [Requirements](installation/requirements.md): PHP, Laravel, Inertia, Node, and the optional packages the admin uses
- [React](installation/react.md): the npm packages, Vite plugin and entry file for the React pages
- [Vue](installation/vue.md): the npm packages, Vite plugin and entry file for the Vue pages
- [Your Own Inertia Entry](installation/own-inertia-entry.md): serve the admin from your app's root view and Vite entry
- [Beside the Livewire Admin](installation/beside-livewire.md): run both admins in one app, and move from the Livewire admin

## Install via Composer

```bash
composer require artisanpack-ui/ecommerce-admin-inertia
```

The service provider is discovered automatically and registers the admin with the engine's satellite registry. The package has no migrations: it reads and writes the engine's tables through the engine's services. The engine must be installed and migrated first.

## Run the install command

```bash
php artisan ecommerce-admin-inertia:install --stack=react
```

Use `--stack=vue` for the Vue pages. Without `--stack`, the command asks which stack you want, or picks `react` when it can't ask. It:

1. publishes `config/artisanpack/ecommerce-admin-inertia.php`, with `inertia.stack` and `inertia.entry` set for the stack;
2. publishes the root view to `resources/views/vendor/ecommerce-admin-inertia/app.blade.php`;
3. prints the npm packages, the Vite entry file, the `vite.config.js` line, and the resolver lines for booting from your own entry;
4. checks that something grants access to the admin;
5. creates the default notification templates.

Pass `--force` to overwrite a config and root view you published before. It is safe to run again. See [Artisan Commands](reference/commands.md).

Then follow [React](installation/react.md) or [Vue](installation/vue.md) to install the npm packages and add the Vite entry.

## Publishing

| Tag | Publishes to | Use it to |
| --- | --- | --- |
| `ecommerce-admin-inertia-config` | `config/artisanpack/ecommerce-admin-inertia.php` | Change defaults (the install command does this) |
| `ecommerce-admin-inertia-views` | `resources/views/vendor/ecommerce-admin-inertia` | Change the root view (the install command does this) |
| `ecommerce-admin-inertia-lang` | `lang/vendor/ecommerce-admin` | Override translations |

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-lang
```

The config loads under `artisanpack.ecommerce-admin-inertia`:

```php
config( 'artisanpack.ecommerce-admin-inertia.admin.route_prefix' ); // 'ecommerce-admin'
```

Every key is in [Configuration](reference/configuration.md).

The root view loads under the `ecommerce-admin-inertia::` namespace as `ecommerce-admin-inertia::app`. The pages themselves live in the React and Vue packages, so there are no page views to publish. Prefer the [extension points](extending.md) to changing the published root view, which won't pick up fixes in later releases. See [Root View](frontend/root-view.md).

Translations publish to `lang/vendor/ecommerce-admin`, the folder ecommerce-admin-livewire uses, so one set of overrides serves both admins. See [Localization](localization.md).

## Granting access

The engine denies every ability by default, so a fresh install answers 403 on every screen. A user reaches the admin when they hold at least one engine ability a navigation entry needs, or the umbrella `ecommerce.admin` gate. Define the gate in a service provider:

```php
use Illuminate\Support\Facades\Gate;

Gate::define( 'ecommerce.admin', fn ( $user ) => $user->is_admin );
```

Or grant individual `ecommerce.{resource}.{action}` abilities. With `cms-framework` installed, the engine registers its abilities as RBAC permissions, along with a `shop-manager` role that holds all of them, after every `php artisan migrate`: assign the role, or individual permissions, to your staff. See [Authorization](authorization.md).

## Two-factor authentication

Admin routes run the middleware in `admin.middleware` (`web` and `auth` by default), the JSON routes the screens call included. Neither this package nor the engine applies 2FA. Add your own middleware there:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
	'middleware' => [ 'web', 'auth', 'verified', 'two-factor' ],
],
```

## Uninstalling

The admin registers itself with the engine's `SatelliteRegistry`. It owns no tables, columns, migrations or product types, so it ships no uninstaller. When the engine marks the satellite uninstalled, the provider wires nothing: no publish tags, views, commands, routes or hooks.

## Next steps

- [React](installation/react.md) or [Vue](installation/vue.md): required before the admin renders
- [Configuration](reference/configuration.md): every key you can tune
- [Getting Started](getting-started.md): the shortest path to a working admin
