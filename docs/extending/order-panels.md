---
title: Order Panels
menu_order: 40
meta_description: Add, replace or remove panels on the order detail page, with a server props provider and a React or Vue component.
---

# Order Panels

The order detail page has two columns of panels, `main` and `side`. A panel has two halves that share one key:

- **The server half** is an entry in `ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry`: the key, the client component key, the column, the position and a props provider.
- **The client half** is a React or Vue component, registered under the same component key in the `orderPanels` client registry from `@artisanpack-ui/ecommerce-admin-core`, through the `HOOKS.register` action.

The order page sends each column's panels as `{ key, component, props }` in its `panels` prop, sorted by position and then key. The React or Vue admin draws each one with the component registered under `component`.

## Server registry

```php
public function register( string $key, string $component, string $column = 'main', int $position = 100, ?callable $props = null ): void
public function unregister( string $key ): void
public function has( string $key ): bool
public function all(): array
public function forColumn( string $column ): array
public function present( string $column, Order $order, ?Authenticatable $user ): array
```

| Argument | Meaning |
| --- | --- |
| `$key` | Unique key on the page. Registering the same key replaces the panel. |
| `$component` | The client component key, usually the same as `$key`. |
| `$column` | `main` or `side` (`OrderPanelRegistry::COLUMNS`). Anything else throws `InvalidArgumentException`. |
| `$position` | Lower renders first; ties sort by key. The built-in panels use 10, 20 and 30. |
| `$props` | A callable `( Order $order, ?Authenticatable $user ): ?array` that returns the panel's props. |

An empty key or component also throws `InvalidArgumentException`.

`present()` is what the order page calls for each column. You rarely need it yourself.

### Props providers

- **Without a provider** the panel gets `{ orderId }`.
- **Returning `null`** leaves the panel out for that order or user. Use it to hide a panel from users who may not see it, or on orders it doesn't apply to.
- **A provider that throws** is reported with `report()` and its panel is left out, so a broken satellite can't take the order page down.

The order page only checks that the user may view the order (`order.view`). Authorize anything else the panel shows in the provider, and authorize every write in your own route.

## Built-in panels

| Key | Component | Column | Position | Props provider |
| --- | --- | --- | --- | --- |
| `fulfillment` | `fulfillment` | `main` | 10 | `FulfillmentPanelPresenter::present` |
| `refunds` | `refunds` | `main` | 20 | `RefundsPanelPresenter::present` |
| `edits` | `edits` | `main` | 30 | `EditPanelPresenter::present` |

The presenters live in `ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\Orders`. The list is also `EcommerceAdminInertiaServiceProvider::ORDER_PANELS`.

Items, totals, status, customer, addresses, payment, boards, notes and the timeline are part of the page, not registered panels.

## Adding a panel

### Register the server half

Register the panel in your service provider's `boot()`:

```php
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;

public function boot(): void
{
	app( OrderPanelRegistry::class )->register(
		'loyalty',
		'loyalty',
		'side',
		30,
		static function ( Order $order, ?Authenticatable $user ): ?array {
			if ( null === $order->customer_id ) {
				return null;
			}

			return [
				'orderId'  => (int) $order->getKey(),
				'points'   => app( PointsLedger::class )->forOrder( $order ),
				'awardUrl' => Authorization::allows( $user, 'order.update', $order )
					? route( 'loyalty.orders.award', [ 'order' => $order->getKey() ] )
					: null,
			];
		},
	);
}
```

### Handle the panel's writes

A panel's writes go to your own routes. Put them behind the admin's middleware, `EnsureAdminAccess` and `ThrottleAdminMutations`, so they get the same authentication, access check and write rate limit as the admin's own routes, and authorize each one:

```php
// routes/loyalty-admin.php
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use Illuminate\Support\Facades\Route;

Route::middleware( [
	...(array) config( 'artisanpack.ecommerce-admin-inertia.admin.middleware', [ 'web', 'auth' ] ),
	EnsureAdminAccess::class,
	ThrottleAdminMutations::class,
] )
	->prefix( AdminRoutes::pathPrefix() )
	->post( 'orders/{order}/loyalty', [ LoyaltyPanelController::class, 'award' ] )
	->whereNumber( 'order' )
	->name( 'loyalty.orders.award' );
```

```php
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LoyaltyPanelController
{
	public function award( Request $request, Order $order ): RedirectResponse
	{
		abort_unless( Authorization::allows( $request->user(), 'order.update', $order ), 403 );

		app( PointsService::class )->awardFor( $order, $request->user()?->getAuthIdentifier() );

		Toasts::success( __( 'Points awarded.' ) );

		return back( 303 );
	}
}
```

### Register the client half

Register the component before the admin boots, in the entry that starts your Inertia app or in a module it imports first. `HOOKS.register` fires once, before the first admin page renders:

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import { LoyaltyPanel } from './LoyaltyPanel';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.orderPanels.register('loyalty', LoyaltyPanel, { column: 'side', position: 30 });
});
```

The component draws the props your provider returned. Pass the same column and position as on the server so the two registries agree; the page draws the panels in the order the server sends them. The `orderPanels` registry's `register()` throws `RegistryError` for an empty key, a missing component or an unknown column.

## Keeping the page in step

Livewire panels told each other about changes with a browser event. Inertia pages reload props instead:

- **End a write with a redirect back** (`back( 303 )`). Inertia reloads the page's props, so every panel, the totals and the timeline show the new state.
- **For a JSON write**, reload the props named in the page's `reload` prop afterwards (`order`, `version`, `boards`, `statusPanel`, `panels`, `notes`, `timeline` and the shared `ecommerceAdmin` prop, which carries your toast).

Queue a toast with `Toasts::success()`, `Toasts::warning()` or `Toasts::error()` before redirecting. See [Toasts](../frontend/toasts.md).

## Replacing or removing a built-in panel

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;

app( OrderPanelRegistry::class )->unregister( 'edits' );

app( OrderPanelRegistry::class )->register( 'refunds', 'my-refunds', 'main', 20, MyRefundsPresenter::present( ... ) );
```

To replace only the drawing, keep the server entry and register your own component under the built-in key (`refunds`) in the `orderPanels` client registry. The built-in panels' props are typed in `-core` as `OrderFulfillmentPanelProps`, `OrderRefundsPanelProps` and `OrderEditPanelProps`.

A replacement takes on the built-in panel's job, including its authorization and idempotency. The built-in refund, shipment and edit writes carry one-time action tokens in their props, so a double submit runs once.

## Related

- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Authorization](../authorization.md): the abilities to check.
- [Hooks reference](../reference/hooks.md)
