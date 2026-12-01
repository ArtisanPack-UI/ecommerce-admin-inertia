---
title: Extending
menu_order: 50
meta_description: How satellites and host apps add navigation, widgets, panels, tabs, pickers, table columns and client components to the Inertia ecommerce admin.
---

# Extending

Other packages (satellites) and host applications extend the admin from PHP, through registries and filters, and from JavaScript, through client hooks and registries. Nothing here requires publishing views or forking the React or Vue pages.

## In this section

- [Navigation](extending/navigation.md): add sections, entries and badges to the admin navigation.
- [Dashboard widgets](extending/dashboard-widgets.md): add, replace or remove dashboard widgets.
- [Command palette providers](extending/command-palette.md): add result sources to the command palette.
- [Order panels](extending/order-panels.md): add a panel to the order detail page.
- [Product type panels](extending/product-type-panels.md): add the type tab for your own product type.
- [Customer tabs](extending/customer-tabs.md): add a tab to the customer detail page.
- [Settings tabs](extending/settings-tabs.md): add a settings group with its own screen.
- [Config forms](extending/config-forms.md): describe the settings form for a promotion rule, shipping method or kanban entry.
- [Pickers](extending/pickers.md): add a searchable picker for your own records, or reuse the core pickers.
- [Resource tables](extending/resource-tables.md): add columns, filters and bulk actions to index screens.
- [Layout](extending/layout.md): change which Vite entries the root view loads.
- [Client hooks](extending/client-hooks.md): register React or Vue components and filter page props and toasts from JavaScript.

Every server filter the admin applies is listed in the [hooks reference](reference/hooks.md). Every public PHP class and method is in the [PHP API reference](reference/php-api.md), and every `-core` export in the [TypeScript reference](reference/typescript.md).

## Three kinds of extension point

**Server registries** are singletons under `ArtisanPackUI\EcommerceAdminInertia\Registries\`. Resolve one from the container and register in your service provider's `boot()`. A registry entry names the key of the client component that draws it, and usually a props provider that builds that component's data on the server:

```php
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use Illuminate\Contracts\Auth\Authenticatable;

public function boot(): void
{
	app( OrderPanelRegistry::class )->register(
		'loyalty',
		'loyalty',
		'side',
		30,
		fn ( Order $order, ?Authenticatable $user ): ?array => [ 'points' => LoyaltyPoints::forOrder( $order ) ],
	);
}
```

| Registry | Adds |
| --- | --- |
| `OrderPanelRegistry` | Order detail panels |
| `ProductTypePanelRegistry` | Product form type tabs |
| `CustomerTabRegistry` | Customer detail tabs |
| `SettingsTabRegistry` | Settings tabs with their own component |
| `ConfigFormRegistry` | Field schemas for engine registry `config` blobs |
| `PickerSourceRegistry` | Picker search sources |

**Server filters** use `artisanpack-ui/hooks`. Register them with `addFilter()`, usually in `boot()`. They change what the server sends: navigation entries, dashboard widgets, command palette providers, table columns, filters and bulk actions, the shared props and the root view's Vite entries.

```php
addFilter( 'ap.ecommerceAdminInertia.dashboard.widgets', function ( array $widgets ): array {
	$widgets[] = [ /* … */ ];

	return $widgets;
} );
```

**Client hooks and registries** use `@artisanpack-ui/hooks-js`. The React and Vue admins fire the hooks named in `HOOKS` from `@artisanpack-ui/ecommerce-admin-core`. `HOOKS.register` hands you the client registries, where you register the React or Vue component for each key your server side names:

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-admin-core';
import LoyaltyPanel from './LoyaltyPanel';

addAction(HOOKS.register, (registries) => {
  registries.orderPanels.register('loyalty', LoyaltyPanel, { column: 'side', position: 30 });
});
```

Most extensions use both halves: the server decides whether a panel, tab, widget or cell applies and sends its props, and the client registry says which component draws it. See [Client hooks](extending/client-hooks.md).

## Where the shared UI comes from

The Livewire admin ships Blade components for satellites to reuse. The Inertia admin has no equivalent: its screens are built from the ArtisanPack UI design system's React and Vue components and `--apui-*` tokens, plus the few admin-only styles in `@artisanpack-ui/ecommerce-admin-core/admin.css`. Build your panels and tabs from the same design-system components ([React](https://docs.artisanpackui.dev/react/home), [Vue](https://docs.artisanpackui.dev/vue/home)) and they match the admin. `-core` also gives you the admin's translations (`__()`, `trans_choice()`), money helpers (`formatMoney()`, `toMinor()`, …) and prop types, so your components read and format data the way the core screens do.

## Rules every extension follows

- **Register your client component under the key the server names.** A server entry whose key has no client component draws nothing. Register in `HOOKS.register`, which fires once before the first admin page renders.
- **Authorize on the server.** The admin only guarantees the user can view the page's record. A props provider returns `null` to leave its panel out for a user, and every route your component calls must check its own abilities. Use `ArtisanPackUI\EcommerceAdminInertia\Support\Authorization::allows( $user, 'order.update', $order )` or the engine's policies. Hiding something on the client is never a check.
- **Abilities are `{resource}.{action}`.** An `ecommerce.` prefix is accepted where an entry declares a `permission`. A malformed permission drops the entry and logs a warning; it never breaks the admin.
- **Translate labels per request.** Registries that take a label accept a closure (`fn (): string => __( 'Points' )`) so it is translated in the request's locale. On the client, translate with `__()` from `-core`.
- **A later registration with the same key replaces an earlier one,** on the server and in the client registries. Use that to replace a built-in panel, tab, widget or cell. `unregister()` (or `forget()` for product types) removes one.
- **Write back with a redirect.** A panel or tab that changes data should end its write with a redirect back (or reload the page's props), so the page sends fresh props to every component. Queue a toast with `Support\Toasts` to tell the user what happened.
