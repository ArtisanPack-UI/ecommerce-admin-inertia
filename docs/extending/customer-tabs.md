---
title: Customer Tabs
menu_order: 60
meta_description: Add, replace or remove tabs on the customer detail page, with a server props provider and a React or Vue component.
---

# Customer Tabs

The customer detail page shows its sections as tabs. A tab has two halves that share one key:

- **The server half** is an entry in `ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry`: the key, the label, the client component key, the position, a props provider and an optional ability.
- **The client half** is a React or Vue component, registered under the same component key in the `customerTabs` client registry from `@artisanpack-ui/ecommerce-admin-core`, through the `HOOKS.register` action.

## Server registry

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
public function all(): array
public function visible( Customer $customer, ?Authenticatable $user ): array
public function present( string $key, Customer $customer, ?Authenticatable $user ): ?array
```

| Argument | Meaning |
| --- | --- |
| `$key` | Unique kebab-case key. It's also the page's `tab` query value (`?tab=points`). Registering the same key replaces the tab. |
| `$label` | The label, or a closure returning it so it's translated per request. |
| `$component` | The client component key, usually the same as `$key`. |
| `$position` | Lower positions come first; ties sort by key. The built-in tabs use 10 to 50. |
| `$props` | A callable `( Customer $customer, ?Authenticatable $user ): ?array` that returns the tab's props. |
| `$ability` | An optional `{resource}.{action}` ability. Users without it don't see the tab, and its props are never built for them. |

A key that isn't kebab-case, or a blank component, throws `InvalidArgumentException`.

`all()` returns every tab in display order with its label resolved. `visible()` returns the tabs a user may see as `{ key, label, component }`, and `present()` builds one tab's `{ key, component, props }`, or `null` for an unknown or hidden tab. The customer page calls both.

### Props providers

As in the Livewire admin, only the open tab is built. The page lists every tab the user may see in its `tabs` prop and sends the open tab's props alone, in `tabContent`.

- **Without a provider** the tab gets `{ customerId }`.
- **Returning `null`** sends the tab with `props: null`. The client shows it empty.
- **A provider that throws** is reported with `report()` and also leaves `props` null, so a broken satellite can't take the page down.

The customer page has already checked `customer.view`. Authorize anything else the tab shows in the provider, and authorize every write in your own route.

## Built-in tabs

| Key | Label | Position | Props provider | Ability |
| --- | --- | --- | --- | --- |
| `orders` | Orders | 10 | `OrdersTabPresenter::present` | `order.viewAny` |
| `addresses` | Addresses | 20 | `AddressesTabPresenter::present` | None |
| `notifications` | Notification preferences | 30 | `PreferencesTabPresenter::present` | None |
| `notes` | Notes | 40 | `NotesPresenter::present` | None |
| `activity` | Activity | 50 | `CustomerPresenter::timeline` | None |

Each tab's component key is its tab key. The list is also `EcommerceAdminInertiaServiceProvider::CUSTOMER_TABS`, and the props are typed in `-core` by `CustomerTabPropsMap`. Positions leave room before, between and after the built-in tabs.

## Adding a tab

Register the server half in your service provider's `boot()`:

```php
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;
use Illuminate\Contracts\Auth\Authenticatable;

public function boot(): void
{
	app( CustomerTabRegistry::class )->register(
		'points',
		fn (): string => __( 'Points' ),
		'points',
		60,
		static fn ( Customer $customer, ?Authenticatable $user ): array => [
			'customerId' => (int) $customer->getKey(),
			'balance'    => app( PointsLedger::class )->balanceFor( $customer ),
		],
	);
}
```

Then register the client component under the same key:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import { PointsTab } from './PointsTab';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.customerTabs.register('points', PointsTab, { position: 60 });
});
```

The component draws the props your provider returned. The page draws the tabs in the order the server sends them.

## Switching tabs

Each tab is a visit to the customer page with `tab` set, keeping state and reloading only `tab` and `tabContent`. An unknown or hidden `tab` value opens the first tab the user may see.

## Refreshing the page header

Livewire tabs dispatched `ecommerce-admin-customer-updated` to refresh the header. On Inertia, end your tab's write with a redirect back (`back( 303 )`): the page reloads its `reload` props (`customer`, `stats`, `can`, `deletion`, `tabs`, `tab`, `tabContent` and the shared `ecommerceAdmin` prop), so the header's lifetime stats and details update. For a JSON write, reload those props yourself. See [Order panels](order-panels.md#handle-the-panels-writes) for a write route behind the admin middleware.

## Removing or replacing a built-in tab

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;

app( CustomerTabRegistry::class )->unregister( 'notifications' );
```

To change only the drawing, keep the server entry and register your own component under the built-in key in the `customerTabs` client registry.

## Related

- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Authorization](../authorization.md): the abilities to check.
