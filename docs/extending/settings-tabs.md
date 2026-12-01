---
title: Settings Tabs
menu_order: 70
meta_description: Add settings to the Settings screen through the engine's settings registry, or a tab of your own with a React or Vue component.
---

# Settings Tabs

The Settings screen has one tab per group, at `/settings/{key}`. There are two ways to add one.

## Fields only: use the engine's settings registry

Every group in the engine's `SettingsRegistry` gets a tab with a form built from its definitions: the definition's type picks the input, its rules validate it, and the engine's `SettingsRepository` stores it. If your satellite only needs fields, add a group and definitions to the engine registry and you're done. No admin code, server or client, is needed.

The form posts each setting under its key with `__` in place of dots (`checkout.reservation_ttl_minutes` posts as `checkout__reservation_ttl_minutes`), so keys don't nest. `settingFieldName()` in `-core` and `SettingsForm::field()` on the server do the conversion. Two keys in one group that map to the same field name are both left off the form, and a warning is logged.

## Your own screen: SettingsTabRegistry

When a group needs its own screen (a connect button, a test call, a custom layout), register it with `ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry`. A tab has two halves that share one key:

- **The server half** is an entry in `SettingsTabRegistry`: the key, the label, the client component key, the position, a props provider and an optional ability.
- **The client half** is a React or Vue component, registered under the same component key in the `settingsTabs` client registry from `@artisanpack-ui/ecommerce-admin-core`, through the `HOOKS.register` action.

### Server registry

```php
public function register(
	string $key,
	string|Closure $label,
	string $component,
	int $position = 100,
	?callable $props = null,
	?string $ability = null,
): void

public function unregister( string $key ): void
public function has( string $key ): bool
public function get( string $key ): ?array
public function all(): array
public function visible( ?Authenticatable $user ): array
public function present( string $key, ?Authenticatable $user ): ?array
```

| Argument | Meaning |
| --- | --- |
| `$key` | Lower-case letters and digits, with `-` or `_` between words. It's also the URL segment: the tab is at `/settings/{key}`. |
| `$label` | The label, or a closure returning it so it's translated per request. |
| `$component` | The client component key, usually the same as `$key`. |
| `$position` | Lower positions come first; ties sort by key. The engine's groups sit at 10 to 100, and the Satellites tab at 1000. |
| `$props` | A callable `( ?Authenticatable $user ): ?array` that returns the tab's props. |
| `$ability` | An optional `{resource}.{action}` ability the tab needs besides `settings.view`. Users without it don't see the tab, and its URL answers 404. |

A malformed key or a blank component throws `InvalidArgumentException`.

`get()` and `all()` return tabs with their labels resolved, `visible()` the tabs a user may see, and `present()` one tab's `{ key, component, props }`, or `null` for an unknown or hidden tab.

### Replacing a group or the Satellites tab

- A key that matches an engine group replaces that group's generated form. When the tab has an `$ability` the user lacks, the group's tab disappears for that user rather than falling back to the generated form.
- The key `satellites` replaces the built-in Satellites tab, which lists the installed satellites.

### Props providers

- **Without a provider** the tab gets `{ tab }`, its key.
- **Returning `null`** sends the tab with `props: null`. The client shows it empty.
- **A provider that throws** is reported with `report()` and also leaves `props` null.

The page arrives in the `tabContent` prop as `SettingsTabContent`, `{ key, component, props }`, and the open tab's `kind` is `component`. The Settings screen has already checked `settings.view`. Authorize anything else the tab shows in the provider.

### Example

Register the server half in your service provider's `boot()`:

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;

public function boot(): void
{
	app( SettingsTabRegistry::class )->register(
		'paypal',
		fn (): string => __( 'PayPal' ),
		'paypal',
		55,
		static fn ( ?Authenticatable $user ): array => [
			'sandbox'   => (bool) app( PayPalSettings::class )->sandbox(),
			'updateUrl' => Authorization::allows( $user, 'settings.update' ) ? route( 'paypal.settings.update' ) : null,
		],
	);
}
```

Its writes go to your own route behind the admin's middleware. Authorize what it saves and end with a redirect back:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PayPalSettingsController
{
	public function update( Request $request ): RedirectResponse
	{
		abort_unless( Authorization::allows( $request->user(), 'settings.update' ), 403 );

		$validated = $request->validate( [ 'sandbox' => [ 'required', 'boolean' ] ] );

		app( PayPalSettings::class )->setSandbox( (bool) $validated['sandbox'] );

		Toasts::success( __( 'PayPal settings saved.' ) );

		return back( 303 );
	}
}
```

See [Order panels](order-panels.md#handle-the-panels-writes) for registering a route behind the admin middleware.

Then register the client component under the same key:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import { PayPalSettings } from './PayPalSettings';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.settingsTabs.register('paypal', PayPalSettings, { position: 55 });
});
```

Never show or store gateway credentials in a settings tab. Read them from the environment, as the core Payments tab does.

## Related

- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Authorization](../authorization.md): `settings.view` and `settings.update`.
