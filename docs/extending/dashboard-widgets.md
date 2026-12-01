---
title: Dashboard Widgets
menu_order: 20
meta_description: Add, replace or remove widgets on the Inertia ecommerce admin dashboard, with server-built props and a React or Vue component.
---

# Dashboard Widgets

The dashboard renders a list of widgets from `ArtisanPackUI\EcommerceAdminInertia\Support\DashboardWidgets`. A widget has two halves: a server entry, added with the `ap.ecommerceAdminInertia.dashboard.widgets` filter, that says where it goes, who sees it and what data it gets; and a React or Vue component, registered in the `dashboardWidgets` client registry, that draws it.

## The filter

```php
applyFilters( 'ap.ecommerceAdminInertia.dashboard.widgets', array $widgets, ?Authenticatable $user ): array
```

It receives the core widgets and the current user, and returns the list. The constant `DashboardWidgets::FILTER` holds the name.

## Widget shape

| Key | Required | Meaning |
| --- | --- | --- |
| `key` | Yes | Unique key. A later widget with the same key replaces an earlier one. |
| `component` | Yes | The key of the client component that draws the widget, in the `dashboardWidgets` registry |
| `label` | No | Heading (defaults to the key) |
| `props` | No | The widget's data: an array, or a closure that receives the user and returns one. A closure only runs for widgets the user may see. |
| `permission` | No | `{resource}.{action}` ability (`ecommerce.` prefix allowed). Hidden without it. `null` shows it to everyone who can open the admin. A malformed value skips the widget and logs a warning. |
| `position` | No | Lower renders first (default `100`) |
| `width` | No | `full` (default) or `half`. Half-width widgets sit side by side on large screens. |

A widget without a `key` or a `component` is dropped.

The dashboard sends each visible widget as `{ key, label, component, width, props }` (`DashboardWidget` in `-core`). Widget data is a lazy prop, so a real-time reload can ask for `widgets` alone.

## Core widgets

| Key (constant) | Position | Width | Permission |
| --- | --- | --- | --- |
| `kpis` (`DashboardWidgets::KPIS`) | 10 | Full | None (each figure has its own) |
| `sales` (`DashboardWidgets::SALES`) | 20 | Half | `report.view` |
| `low-stock` (`DashboardWidgets::LOW_STOCK`) | 30 | Half | `inventory.viewAny` |
| `recent-orders` (`DashboardWidgets::RECENT_ORDERS`) | 40 | Full | `order.viewAny` |

The core widgets use their key as `component`, and the dashboard builds their props itself. The key figures widget is left out for a user who may see none of its figures.

## Add a widget

On the server, add the entry and build its props:

```php
use Illuminate\Contracts\Auth\Authenticatable;

addFilter( 'ap.ecommerceAdminInertia.dashboard.widgets', function ( array $widgets ): array {
	$widgets[] = [
		'key'        => 'subscriptions-renewing',
		'label'      => __( 'Renewing this week' ),
		'component'  => 'subscriptions-renewing',
		'permission' => 'order.viewAny',
		'position'   => 35,
		'width'      => 'half',
		'props'      => fn ( ?Authenticatable $user ): array => [
			'count' => Subscription::query()->renewingWithin( 7 )->count(),
		],
	];

	return $widgets;
} );
```

On the client, register the component under the same `component` key:

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-admin-core';
import RenewingWidget from './RenewingWidget';

addAction(HOOKS.register, (registries) => {
  registries.dashboardWidgets.register('subscriptions-renewing', RenewingWidget);
});
```

The admin draws the widget with the component registered under its `component` key, and the widget's `props` are the data you built on the server. See [Client hooks](client-hooks.md) for where to put the registration.

Build only what the user may see in `props`. The `permission` hides the widget; it doesn't filter the data you return, and anything in `props` reaches the browser.

## Remove or replace a widget

```php
addFilter( 'ap.ecommerceAdminInertia.dashboard.widgets', function ( array $widgets ): array {
	return array_values( array_filter( $widgets, fn ( array $widget ): bool => 'recent-orders' !== $widget['key'] ) );
} );
```

To replace one, add a widget with the same `key`. A replacement whose `component` differs from the core key gets your `props`, not the core data. To keep the core data but draw it differently, register your component under the core key (`sales`, for example) in the `dashboardWidgets` client registry instead.

## When the dashboard shows something else

- **First run.** On a store with no products and no orders, the core widgets are replaced by the welcome card (`firstRun` in the page props). Widgets you add still render. If your widget only makes sense with store data, check for it yourself.
- **No widgets.** A user who may see no widget gets links to the screens they can open (`sections`) instead.
