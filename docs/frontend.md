---
title: Front End
menu_order: 40
meta_description: Stack-neutral page names, the page-resolver convention, the root view and the shared props of the Inertia ecommerce admin.
---

# Front End

The Composer package renders Inertia pages by name, and the React and Vue packages draw them. This page describes the contract between them: what a page is called, how a front end finds it, and what every page receives.

## Page names

Every admin page name is `EcommerceAdmin/` followed by the screen's path. The path mirrors the ecommerce-admin-livewire component the screen ports:

| Livewire component | Inertia page |
|---|---|
| `Livewire\Dashboard` | `EcommerceAdmin/Dashboard` |
| `Livewire\Orders\Index` | `EcommerceAdmin/Orders/Index` |
| `Livewire\Orders\Show` | `EcommerceAdmin/Orders/Show` |
| `Livewire\Products\Form` | `EcommerceAdmin/Products/Form` |

The names carry no stack and no file extension, so one controller serves both front ends. In PHP they are constants on `ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages`; in TypeScript, `isEcommerceAdminPage()` tells them apart from the host's pages.

## The resolver convention

`@artisanpack-ui/ecommerce-admin-react` and `@artisanpack-ui/ecommerce-admin-vue` each export `resolveEcommerceAdminPage(name)`, built with `createPageResolver()` from `-core`:

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-admin-core';

export const resolveEcommerceAdminPage = createPageResolver(
    import.meta.glob('./pages/**/*.tsx'),
    { base: './pages/' },
);
```

The rules every front-end package follows:

- **A page file sits at its name's path.** `EcommerceAdmin/Orders/Index` is `pages/Orders/Index.tsx` (React) or `pages/Orders/Index.vue` (Vue). The resolver strips the `base` folder and the file extension from each key; keys may include or leave out the `EcommerceAdmin/` prefix.
- **Each page module default-exports its component.** The resolver unwraps `default`.
- **An unknown name rejects with `EcommerceAdminPageNotFoundError`**, which carries the name, instead of rendering nothing.
- **Pages set their own layout**, so a host's resolver needs no admin-specific layout code.

A host that serves the admin from its own entry combines the two resolvers:

```ts
resolve: (name) => isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name),
```

## The root view

Admin pages render into `ecommerce-admin-inertia::app` (the `inertia.root_view` config key). It:

- sets `lang` and `dir` on `<html>` from the app locale, so right-to-left languages mirror;
- loads the Vite entry in `inertia.entry`, with React Refresh when `inertia.stack` is `react`;
- embeds the locale's translations as JSON in `<script type="application/json" id="ecommerce-admin-translations">`.

The translations are sent once, with the first page. Inertia visits between admin pages don't resend them. A root view of your own needs the same element:

```blade
<script type="application/json" id="ecommerce-admin-translations">{!! \ArtisanPackUI\EcommerceAdminInertia\Support\Translations::json() !!}</script>
```

The admin's routes run their own Inertia middleware after your `web` group, so the admin's root view wins and your app's shared props are kept.

## Translations

The admin's strings are English keys, shared with the Livewire admin. Call `loadTranslations()` once in the entry (the React and Vue packages do it for you), then use `__()` and `trans_choice()` from `-core`:

```ts
import { __, trans_choice } from '@artisanpack-ui/ecommerce-admin-core';

__('Orders');
__('Order #:number', { number: 1001 });
trans_choice(':count order|:count orders', count);
```

Replacements and plural rules follow Laravel's, so a string reads the same in PHP and JavaScript.

## Shared props

Every admin page receives `ecommerceAdmin` (typed as `EcommerceAdminSharedProps`) besides its own props:

| Prop | Type | What it is |
|---|---|---|
| `locale` | `string` | The app locale, such as `pt_BR` |
| `direction` | `'ltr' \| 'rtl'` | The locale's text direction |
| `routes.namePrefix` | `string` | The route-name prefix, such as `artisanpack.ecommerce.admin.` |
| `routes.base` | `string` | The dashboard URL |
| `toasts` | `AdminToast[]` | Toasts queued by the previous request, shown once |

Feature areas add their own keys as they are ported; the `ap.ecommerceAdminInertia.sharedProps` filter adds more. Type a page's props with `AdminPageProps<TProps>`.

## Extending the admin from JavaScript

The React and Vue admins fire hooks with `@artisanpack-ui/hooks-js`. The names are in `HOOKS`:

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-admin-core';

addAction(HOOKS.register, (registries) => {
    registries.orderPanels.register('paypal', PayPalPanel, { column: 'side', position: 40 });
});
```

`HOOKS.register` hands over the client registries: `orderPanels`, `customerTabs`, `productTypePanels` and `settingsTabs`. Register a component under the same key your package uses on the server; the server's props say which keys apply to the page. The full list is in the [Reference](reference.md#client-hooks).
