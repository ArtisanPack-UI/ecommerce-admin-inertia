---
title: Pages
menu_order: 10
meta_description: Every Inertia page name the admin renders, the route and controller behind it, and the resolver convention for React and Vue.
---

# Pages

Every admin screen is a controller action that renders one Inertia page by name. The names are stack-neutral: they carry no file extension and no framework, so the same controller serves the React and the Vue admin.

## Naming

Every page name is `EcommerceAdmin/` followed by the screen's path. The path mirrors the ecommerce-admin-livewire component the screen ports, so `Livewire\Orders\Index` becomes `EcommerceAdmin/Orders/Index`.

In PHP the names are constants on `ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages`, and `Pages::isAdminPage()` tells them apart from your own pages. In TypeScript, `ECOMMERCE_ADMIN_PAGE_PREFIX` and `isEcommerceAdminPage()` from `@artisanpack-ui/ecommerce-admin-core` do the same:

```ts
import { isEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-core';

isEcommerceAdminPage('EcommerceAdmin/Orders/Index'); // true
isEcommerceAdminPage('EcommerceAdmin/'); // false: the prefix alone is not a page
isEcommerceAdminPage('Dashboard'); // false
```

## Every page

Route names are shown without the `admin.route_name_prefix` (`artisanpack.ecommerce.admin.` by default). Every route and its ability are listed in [Routes](../reference/routes.md), and what each screen does in [Screens](../usage/screens.md).

| Page name | `Pages` constant | Controller action | Route name | Livewire component |
|---|---|---|---|---|
| `EcommerceAdmin/Dashboard` | `DASHBOARD` | `DashboardController@show` | `dashboard` | `Dashboard` |
| `EcommerceAdmin/Orders/Index` | `ORDERS_INDEX` | `OrdersController@index` | `orders.index` | `Orders\Index` |
| `EcommerceAdmin/Orders/Show` | `ORDERS_SHOW` | `OrdersController@show` | `orders.show` | `Orders\Show` |
| `EcommerceAdmin/OrderStatuses/Index` | `ORDER_STATUSES_INDEX` | `OrderStatusesController@index` | `order-statuses.index` | `OrderStatuses\Index` |
| `EcommerceAdmin/Products/Index` | `PRODUCTS_INDEX` | `ProductsController@index` | `products.index` | `Products\Index` |
| `EcommerceAdmin/Products/Form` | `PRODUCTS_FORM` | `ProductsController@create`, `ProductsController@edit` | `products.create`, `products.edit` | `Products\Form` |
| `EcommerceAdmin/Products/Import` | `PRODUCTS_IMPORT` | `ProductImportsController@show` | `products.import` | `Products\Import` |
| `EcommerceAdmin/Categories/Index` | `CATEGORIES_INDEX` | `CategoriesController@index` | `categories.index` | `Categories\Index` |
| `EcommerceAdmin/Tags/Index` | `TAGS_INDEX` | `TagsController@index` | `tags.index` | `Tags\Index` |
| `EcommerceAdmin/Inventory/Index` | `INVENTORY_INDEX` | `InventoryController@index` | `inventory.index` | `Inventory\Index` |
| `EcommerceAdmin/DigitalFiles/Index` | `DIGITAL_FILES_INDEX` | `DigitalFilesController@index` | `digital-files.index` | `DigitalFiles\Index` |
| `EcommerceAdmin/LicenseKeys/Index` | `LICENSE_KEYS_INDEX` | `LicenseKeysController@index` | `license-keys.index` | `LicenseKeys\Index` |
| `EcommerceAdmin/Reviews/Index` | `REVIEWS_INDEX` | `ReviewsController@index` | `reviews.index` | `Reviews\Index` |
| `EcommerceAdmin/Customers/Index` | `CUSTOMERS_INDEX` | `CustomersController@index` | `customers.index` | `Customers\Index` |
| `EcommerceAdmin/Customers/Show` | `CUSTOMERS_SHOW` | `CustomersController@show` | `customers.show` | `Customers\Show` |
| `EcommerceAdmin/Promotions/Index` | `PROMOTIONS_INDEX` | `PromotionsController@index` | `promotions.index` | `Promotions\Index` |
| `EcommerceAdmin/Promotions/Form` | `PROMOTIONS_FORM` | `PromotionsController@create`, `PromotionsController@edit` | `promotions.create`, `promotions.edit` | `Promotions\Form` |
| `EcommerceAdmin/Shipping/Index` | `SHIPPING_INDEX` | `ShippingController@index` | `shipping.index` | `Shipping\Index` |
| `EcommerceAdmin/Tax/Index` | `TAX_INDEX` | `TaxController@index` | `tax.index` | `Tax\Index` |
| `EcommerceAdmin/Settings/Show` | `SETTINGS_SHOW` | `SettingsController@show` | `settings.show` | `Settings\Show` |
| `EcommerceAdmin/Reports/Show` | `REPORTS_SHOW` | `ReportsController@show` | `reports.show` | `Reports\Show` |
| `EcommerceAdmin/KanbanBoards/Index` | `KANBAN_BOARDS_INDEX` | `KanbanBoardsController@index` | `kanban-boards.index` | `KanbanBoards\Index` |
| `EcommerceAdmin/KanbanBoards/Edit` | `KANBAN_BOARDS_EDIT` | `KanbanBoardsController@edit` | `kanban-boards.edit` | `KanbanBoards\Edit` |
| `EcommerceAdmin/Notifications/Index` | `NOTIFICATIONS_INDEX` | `NotificationsController@index` | `notifications.index` | `Notifications\Index` |
| `EcommerceAdmin/Notifications/Edit` | `NOTIFICATIONS_EDIT` | `NotificationsController@edit` | `notifications.edit` | `Notifications\Edit` |
| `EcommerceAdmin/Webhooks/Index` | `WEBHOOKS_INDEX` | `WebhooksController@index` | `webhooks.index` | `Webhooks\Index` |
| `EcommerceAdmin/Webhooks/Show` | `WEBHOOKS_SHOW` | `WebhooksController@show` | `webhooks.show` | `Webhooks\Show` |

The Livewire admin's sub-components (order panels, customer tabs, the promotion coupons and usage panels, kanban columns and automations, notes, the timeline) are not pages here. They are parts of the page above them: their data arrives in that page's props, or from a JSON route the page calls, and their components are registered on the client. See [Order Panels](../extending/order-panels.md) and [Customer Tabs](../extending/customer-tabs.md).

The other `GET` routes (deletion confirmations, pickers, the command palette search, navigation counts, import progress, exports) answer JSON or a download, not a page.

## The resolver convention

`@artisanpack-ui/ecommerce-admin-react` and `@artisanpack-ui/ecommerce-admin-vue` each export `resolveEcommerceAdminPage(name)`, built with `createPageResolver()` from `-core`:

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-admin-core';

export const resolveEcommerceAdminPage = createPageResolver(import.meta.glob('./pages/**/*.tsx'), {
  base: './pages/',
});
```

The rules every front-end package follows:

- **A page file sits at its name's path.** `EcommerceAdmin/Orders/Index` is `pages/Orders/Index.tsx` (React) or `pages/Orders/Index.vue` (Vue). The resolver strips the `base` folder and the file extension (`.js`, `.jsx`, `.ts`, `.tsx`, their `.c`/`.m` forms, or `.vue`) from each key. Keys may include or leave out the `EcommerceAdmin/` prefix.
- **Each page module default-exports its component.** The resolver unwraps `default`. A module with no default export is returned as it is.
- **An unknown name rejects with `EcommerceAdminPageNotFoundError`**, whose `pageName` property holds the name and whose message is `No ecommerce admin page is registered as "…".`, instead of rendering nothing.
- **Pages set their own layout**, so a host's resolver needs no admin-specific layout code.

## Combining it with your own pages

When the admin boots from the entry the install command prints, `resolveEcommerceAdminPage` is the whole resolver. When it boots from your app's own Inertia entry, send admin names to it and everything else to your resolver:

```ts
import { isEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-core';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';

createInertiaApp({
  resolve: (name) => (isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : resolveAppPage(name)),
  // ...
});
```

Import from `@artisanpack-ui/ecommerce-admin-vue` instead for Vue. The full setup, including the root view, is in [Your Own Inertia Entry](../installation/own-inertia-entry.md).
