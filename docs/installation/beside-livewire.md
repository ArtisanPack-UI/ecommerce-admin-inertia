---
title: Beside the Livewire Admin
menu_order: 50
meta_description: Run the Inertia ecommerce admin next to ecommerce-admin-livewire in one app, and move from the Livewire admin to the Inertia one.
---

# Beside the Livewire Admin

The Inertia admin is a port of [ecommerce-admin-livewire](https://docs.artisanpackui.dev/ecommerce-admin-livewire/home) 2.0. Both admins work on the same engine data, check the same engine abilities and use the same translation strings, so you can run them side by side while you migrate, or to compare them.

## What the two admins share

| | Shared? | Notes |
| --- | --- | --- |
| Engine data, settings and notification templates | Yes | Neither admin has tables of its own |
| Abilities and the `shop-manager` role | Yes | Both check the engine's `ecommerce.{resource}.{action}` abilities and the `ecommerce.admin` gate |
| Rate limit | Yes | Writes from either admin count toward the engine's `ecommerce.admin.mutate` limiter for the same user |
| Translation overrides | Yes | Both read `lang/vendor/ecommerce-admin` |
| Config | No | `config/artisanpack/ecommerce-admin-livewire.php` and `config/artisanpack/ecommerce-admin-inertia.php` |
| URL path | Clashes by default | Both use `/ecommerce-admin` |
| Route names | Clash by default | Both use `artisanpack.ecommerce.admin.*` |
| cms-framework menu entries | Clash by default | Both add entries with `ecommerce-*` slugs |
| Server hooks | No | `ap.ecommerceAdminLivewire.*` and `ap.ecommerceAdminInertia.*` |
| Product imports | No | Each keeps its own imports and has its own prune command |

## Running both in one app

### 1. Give the Inertia admin its own path and route names

The Livewire admin has no setting for its route-name prefix, so change the Inertia admin's:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
	'route_prefix'          => 'ecommerce-admin-inertia',
	'route_name_prefix'     => 'artisanpack.ecommerce.admin-inertia.',
	'middleware'            => [ 'web', 'auth' ],
	'routes_enabled'        => true,
	'auto_register_cms_nav' => true,
],
```

The Inertia admin now answers at `/ecommerce-admin-inertia`, with route names such as `artisanpack.ecommerce.admin-inertia.orders.index`. Its navigation, links, JSON routes and the `ecommerceAdmin.routes` shared prop all follow the prefix, so nothing else needs changing. A missing trailing dot on `route_name_prefix` is added for you.

Keep the two `admin.middleware` lists the same, so both admins ask for the same 2FA and verification.

### 2. Keep only one admin in the cms-framework menu

With cms-framework installed, both admins add their navigation to the CMS admin menu under the same `ecommerce-*` slugs, and whichever adds an entry first keeps it. Turn the menu off for one of them:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
	// ...
	'auto_register_cms_nav' => false,
],
```

### 3. Schedule both prune commands

Each admin keeps its product imports in its own folder on its `imports.disk` (`ecommerce-admin/imports` and `ecommerce-admin-inertia/imports`), and each command prunes only its own. Schedule both while both are installed:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command( 'ecommerce-admin:prune-imports' )->daily();
Schedule::command( 'ecommerce-admin-inertia:prune-imports' )->daily();
```

See [Artisan Commands](../reference/commands.md).

### Middleware aliases

Both admins register the `ecommerce-admin.access` and `ecommerce-admin.throttle` middleware aliases, and the provider that boots last owns them. The admins' own routes name their middleware by class, so this only matters if you [register the routes yourself](../reference/configuration.md) with `admin.routes_enabled` off. Use the class names there: `ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess` and `ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations`.

## Moving from the Livewire admin

### Copy your configuration

The Inertia config has every key the Livewire config has, with the same meaning, plus `admin.route_name_prefix` and the `inertia` block. Copy your changed values across from `config/artisanpack/ecommerce-admin-livewire.php`. See [Configuration](../reference/configuration.md).

### Port your extensions

Engine-level extensions (abilities, settings, notification templates, product types, admin menu entries registered with the engine) need no changes. Admin-level extensions do:

| Livewire admin | Inertia admin |
| --- | --- |
| Filters named `ap.ecommerceAdminLivewire.*` | The same filter under `ap.ecommerceAdminInertia.*`, with the same arguments. See [Hooks](../reference/hooks.md) |
| Classes under `ArtisanPackUI\EcommerceAdminLivewire\` | The class of the same role under `ArtisanPackUI\EcommerceAdminInertia\`. See [PHP API](../reference/php-api.md) |
| A Livewire component registered as an order panel, customer tab, product-type panel or settings tab | A React or Vue component registered through the `HOOKS.register` client hook, plus an optional server props provider. See [Extending](../extending.md) |
| Published Blade views | The pages live in the React and Vue packages. Change them through the extension points instead |
| `ap.ecommerceAdminLivewire.layout.viteEntries` | `ap.ecommerceAdminInertia.layout.viteEntries`, which filters the entries the Inertia root view loads. See [Layout](../extending/layout.md) |

Translation overrides in `lang/vendor/ecommerce-admin` keep working unchanged.

### Switch over

1. Run both admins as above, and check each screen and extension in the Inertia admin.
2. Remove the Livewire admin: `composer remove artisanpack-ui/ecommerce-admin-livewire`, then delete its config, any views you published to `resources/views/vendor/ecommerce-admin`, its scheduled prune command, and the front-end lines its installer added that nothing else uses.
3. Put the Inertia admin's `admin.route_prefix` and `admin.route_name_prefix` back to their defaults (`ecommerce-admin` and `artisanpack.ecommerce.admin.`), or delete both keys. Bookmarks to `/ecommerce-admin` and code that links to `artisanpack.ecommerce.admin.*` route names then reach the Inertia admin.
4. Turn `admin.auto_register_cms_nav` back on if you turned it off.
5. Run `php artisan route:cache` again if you cache routes.

Leave `lang/vendor/ecommerce-admin` in place: the Inertia admin reads it.
