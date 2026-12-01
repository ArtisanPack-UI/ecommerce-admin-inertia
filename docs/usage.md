---
title: Usage
menu_order: 30
meta_description: How the admin's screens work for staff, and the behavior every screen shares.
---

# Usage

How the admin's screens work for the staff who use them, and the shared behavior every screen follows. The screens are the same as ecommerce-admin-livewire's; here each one is a controller action that renders an Inertia page, which the React or Vue package draws.

## In this section

- [Screens](usage/screens.md): every screen, its path, route name, and Inertia page.
- [Dashboard](usage/dashboard.md): key figures, widgets, and the first-run state.
- [Command palette](usage/command-palette.md): Cmd+K search and actions.
- [Product CSV import and export](usage/product-csv.md): the catalog CSV format and the import flow.
- [Real-time updates](usage/real-time.md): live order, stock, and review updates over Laravel Echo.

## Opening the admin

The admin lives at `/ecommerce-admin` (the `admin.route_prefix` config key). Link to it by route name:

```php
route( 'artisanpack.ecommerce.admin.dashboard' );
```

If you changed `admin.route_name_prefix`, build the name with `AdminRoutes` so the link follows it:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;

$url = AdminRoutes::url( 'dashboard' );
```

## Who can use it

A user gets in when they hold at least one ability a navigation entry needs (`order.viewAny`, `product.viewAny`, …), for example through the `ecommerce.admin` gate or a cms-framework role. Anyone else gets a `403`, and guests are sent to log in by the `auth` middleware in `admin.middleware`. Inside the admin, each screen and each action checks its own ability, so staff see only what they may use. See [Authorization](authorization.md).

Add your own checks, such as two-factor authentication or `verified`, to `admin.middleware`. It wraps every admin route, including the JSON routes the pages call:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
	'middleware' => [ 'web', 'auth', 'verified', 'two-factor' ],
],
```

## Behavior every screen shares

- **List screens** have search, filters, sortable columns, pagination, row selection, bulk actions, and CSV export of the selection or of every matching row. The search, filters, sort, page size, and page live in the URL (`q`, `filters[…]`, `sort`, `dir`, `per_page`, `page`), so a filtered list can be bookmarked or shared. Exports stop at `tables.export_max_rows` rows; a cut-short export says so in its `X-Ecommerce-Admin-Export-Limit` response header.
- **Bulk actions** are offered only to users who hold their ability. Destructive ones ask for confirmation first. Each selected record is checked on its own; records the user may not change are skipped, and the toast says how many.
- **Forms** are validated on the server when they're saved. Errors come back as Inertia form errors, one per field.
- **Destructive and money-moving actions** (refunds, cancellations, shipments, labels, order edits, confirmed bulk actions, deletes) carry a one-time token, so a double click or a replayed request runs once. See [One-time action tokens](authorization.md#one-time-action-tokens).
- **Toasts.** The result of every action comes back as a toast on the next page, in the shared `ecommerceAdmin.toasts` prop. See [Toasts](frontend/toasts.md).
- **Read-only views.** A user who can view a record but not update it gets the form read-only. A product whose type comes from a satellite that isn't installed is always read-only, with a warning.
- **Money** is formatted with the engine's `MoneyFormatter`, entered in major units (12.50), and stored as integer minor units, with no float arithmetic. Dates use the engine's `LocalizedDate`.
- **Activity and notes.** Orders, products, customers, and promotions have an activity timeline. Orders and customers have internal notes, which users who can update the record can add and delete. An order note can be marked visible to the customer (off by default).

## Rate limits

Every admin request that changes data (anything but GET, HEAD, and OPTIONS) counts toward the engine's `ecommerce.admin.mutate` limiter, 120 a minute per user by default. Page loads, the screens' searches, and the four preview routes are not counted. When the engine's `ecommerce.admin.mutate` limiter isn't defined, writes aren't throttled at all. Over the limit, the user is sent back to the page with an error toast that says when to try again, so the form keeps its input. Requests that aren't Inertia visits get a `429` JSON response with `Retry-After`. See [Rate limiting](reference/routes.md#rate-limiting-and-the-ecommerceadminread-default).

The command palette has its own limit of 120 searches a minute per user. See [Command palette](usage/command-palette.md#limits).
