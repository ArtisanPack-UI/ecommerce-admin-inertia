---
title: Client Hooks
menu_order: 120
meta_description: The Inertia ecommerce admin's JavaScript hooks, the client registries handed to HOOKS.register, and the pageProps and toast filters, with React and Vue examples.
---

# Client Hooks

The React and Vue admins fire hooks with `@artisanpack-ui/hooks-js`, so satellites and hosts extend them from JavaScript the way the `ap.ecommerceAdminInertia.*` filters extend the server. Use them to register the components that draw your panels, tabs, widgets and table cells, and to adjust page props and toasts before they show.

## Hook names

The names are in `HOOKS`, exported by `@artisanpack-ui/ecommerce-admin-core`. Every client hook starts with `CLIENT_HOOK_PREFIX`, `ap.ecommerceAdmin.`. The server's hooks start with `ap.ecommerceAdminInertia.` instead, so the two never collide.

| Constant | Hook | Kind | Arguments | Returns |
| --- | --- | --- | --- | --- |
| `HOOKS.register` | `ap.ecommerceAdmin.register` | Action | `registries: EcommerceAdminRegistries<TComponent>` | Nothing |
| `HOOKS.pageProps` | `ap.ecommerceAdmin.pageProps` | Filter | `props`, `pageName: string` | The props |
| `HOOKS.toast` | `ap.ecommerceAdmin.toast` | Filter | `toast: AdminToast` | The toast, or `null` to drop it |

`EcommerceAdminHookName` is the type of any value in `HOOKS`.

**Since:** 1.0.0

### `HOOKS.register`

Fired once, before the first admin page renders, with the client registries. Register every component here.

### `HOOKS.pageProps`

Applied to every admin page's props before the page renders, with the page name (`EcommerceAdmin/Orders/Show`). Return the props, changed or not. Return a new object rather than changing the one you're given.

### `HOOKS.toast`

Applied to each toast (`AdminToast`: `title`, `description`, `color`) before it's shown. Return the toast, a changed copy, or `null` to drop it.

## Where to register

`@artisanpack-ui/hooks-js` keeps one set of hooks per page, shared by every copy of the package, so a callback you add from any module reaches the admin. It only has to be added before the admin fires the hook. Put your callbacks in a module and import it at the top of the admin's Vite entry, before `createInertiaApp()` runs:

```ts
// resources/js/ecommerce-admin.tsx
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import './ecommerce-admin-extensions';
import { createInertiaApp } from '@inertiajs/react';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';
import { createRoot } from 'react-dom/client';

createInertiaApp({
  resolve: (name) => resolveEcommerceAdminPage(name),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />);
  },
});
```

A satellite ships its registration module and tells the host to import it the same way. If the host boots the admin from its own entry, import it there. Install `@artisanpack-ui/hooks-js` if your package doesn't have it yet:

```bash
npm install @artisanpack-ui/hooks-js
```

## The client registries

`HOOKS.register` hands you an `EcommerceAdminRegistries<TComponent>`, where `TComponent` is your stack's component type. Each registry maps the key the server names to the component that draws it:

| Registry | Draws | The server names the key in |
| --- | --- | --- |
| `orderPanels` | Order detail panels, in the `main` or `side` column | `OrderPanelRegistry` (see [Order panels](order-panels.md)) |
| `customerTabs` | Customer detail tabs | `CustomerTabRegistry` (see [Customer tabs](customer-tabs.md)) |
| `productTypePanels` | Product form panels: the product type, or a shared key such as `children` | `ProductTypePanelRegistry` (see [Product type panels](product-type-panels.md)) |
| `settingsTabs` | Settings tabs | `SettingsTabRegistry` (see [Settings tabs](settings-tabs.md)) |
| `dashboardWidgets` | Dashboard widgets, by their `component` | The `dashboard.widgets` filter (see [Dashboard widgets](dashboard-widgets.md)) |
| `tableCells` | Resource table cells, by a column's `component` | The `table.{screen}.columns` filters (see [Resource tables](resource-tables.md)) |

The server decides whether an entry applies to the page, for the current user, and sends its props. The client registry only says which component draws a key. A key the server sends with no registered component draws nothing, and a component registered for a key the server never sends never shows.

### Registry methods

Every registry is a `ClientRegistry<TComponent>`:

| Method | Returns | What it does |
| --- | --- | --- |
| `register( key, component, options? )` | `void` | Adds an entry, or replaces the one with the same key. `options.position` sets the sort order (default 100; built-in entries use 10, 20, 30, …). |
| `unregister( key )` | `void` | Removes an entry |
| `has( key )` | `boolean` | Whether an entry is registered |
| `get( key )` | `RegistryEntry \| undefined` | One entry: `{ key, component, position }` |
| `all()` | `RegistryEntry[]` | Every entry, by position then key, as the PHP registries sort |

`orderPanels` is an `OrderPanelRegistry<TComponent>`. Its `register()` also takes `options.column`, `main` (default) or `side` (`OrderPanelOptions`), its entries carry their `column` (`OrderPanelEntry`), and it adds:

| Method | Returns | What it does |
| --- | --- | --- |
| `forColumn( column )` | `OrderPanelEntry[]` | The panels in one column, by position then key |

`register()` throws a `RegistryError` for an empty key, a missing component, or an order panel column other than `main` or `side`.

To replace a built-in panel, tab, widget or cell drawing, register your component under its key. To remove one from the page, remove it on the server, so its props aren't built at all.

### Creating registries

`createRegistries()` returns a fresh, empty `EcommerceAdminRegistries`, built from `createClientRegistry()` and `createOrderPanelRegistry()`. The React and Vue admins use them to build the set they hand to `HOOKS.register`. You only need them in tests of your registration module.

## React example

```tsx
// resources/js/ecommerce-admin-extensions.tsx
import type { ComponentType } from 'react';
import { addAction, addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS, __ } from '@artisanpack-ui/ecommerce-admin-core';
import type { AdminToast, EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import LoyaltyPanel from './loyalty/LoyaltyPanel';
import LoyaltyTab from './loyalty/LoyaltyTab';
import LoyaltyTierCell from './loyalty/LoyaltyTierCell';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.orderPanels.register('loyalty', LoyaltyPanel, { column: 'side', position: 30 });
  registries.customerTabs.register('loyalty', LoyaltyTab, { position: 40 });
  registries.tableCells.register('loyalty-tier', LoyaltyTierCell);
});

addFilter(HOOKS.toast, (toast: AdminToast): AdminToast | null => {
  if ('success' !== toast.color || null !== toast.description) {
    return toast;
  }

  return { ...toast, description: __('Your loyalty balances update within a minute.') };
});
```

## Vue example

```ts
// resources/js/ecommerce-admin-extensions.ts
import type { Component } from 'vue';
import { addAction, addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-admin-core';
import type { DashboardProps, EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import LoyaltyPanel from './loyalty/LoyaltyPanel.vue';
import LoyaltyTab from './loyalty/LoyaltyTab.vue';
import RenewingWidget from './subscriptions/RenewingWidget.vue';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<Component>) => {
  registries.orderPanels.register('loyalty', LoyaltyPanel, { column: 'side', position: 30 });
  registries.customerTabs.register('loyalty', LoyaltyTab, { position: 40 });
  registries.dashboardWidgets.register('subscriptions-renewing', RenewingWidget);
});

addFilter(HOOKS.pageProps, (props: Record<string, unknown>, pageName: string) => {
  if ('EcommerceAdmin/Dashboard' !== pageName) {
    return props;
  }

  const { widgets } = props as unknown as DashboardProps;

  return {
    ...props,
    widgets: [
      ...widgets.filter((widget) => 'subscriptions-renewing' === widget.key),
      ...widgets.filter((widget) => 'subscriptions-renewing' !== widget.key),
    ],
  };
});
```

## Rules for client hooks

- **Never authorize on the client.** A filter can hide something, but the browser already has whatever the server sent. Decide on the server what each user may see.
- **Keep filters fast and pure.** `HOOKS.pageProps` runs for every page, and both filters run before something renders.
- **Translate with `-core`.** Use `__()` and `trans_choice()` from `@artisanpack-ui/ecommerce-admin-core`, so your strings follow the admin's locale.
- **Pass a priority when order matters.** `addAction()` and `addFilter()` take a priority as their third argument; lower runs first, and the default is 10. See the [hooks-js docs](https://docs.artisanpackui.dev/hooks-js/home).
