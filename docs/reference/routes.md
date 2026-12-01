---
title: Routes
menu_order: 40
meta_description: Every admin route, with its method, path, name, controller action, response, ability, and the middleware every route runs.
---

# Routes

Every admin route is a controller action registered from `routes/admin.php`, so the routes work with `php artisan route:cache`. This page lists all of them.

## Conventions

- **Paths** are relative to `admin.route_prefix` (`/ecommerce-admin` by default).
- **Names** are relative to `admin.route_name_prefix` (`artisanpack.ecommerce.admin.` by default, the same names ecommerce-admin-livewire uses), so `orders.show` is `artisanpack.ecommerce.admin.orders.show`. Build them with `AdminRoutes::name()` or `AdminRoutes::url()` so a changed prefix is respected.
- **Pages** are Inertia page names relative to `EcommerceAdmin/`, so `Orders/Index` is `EcommerceAdmin/Orders/Index`. See [Pages](../frontend/pages.md).
- **Back** means a `303` redirect to the previous page, usually with a toast. Validation errors come back as Inertia form errors.
- **JSON** routes answer a plain JSON body that a page fetches itself.
- **Abilities** are engine abilities (`{resource}.{action}`, checked as `ecommerce.{resource}.{action}`). "`update` on the order" means the engine policy's `update` check on that record, which goes through the same ability with the record as its subject. See [Authorization](../authorization.md).
- **Parameters** in braces are numeric ids unless stated otherwise. `{import}` is a UUID. `{group}` and `{report}` match `[a-z0-9_-]+`, and `{type}` matches `[A-Za-z0-9_-]+`.

A record id that doesn't exist answers `404` to users who may list that kind of record, and `403` to everyone else, so ids can't be probed.

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;

$url = AdminRoutes::url( 'orders.show', [ 'order' => $order->id ] );
```

## Middleware

Every route runs this stack, in order:

| Middleware | Alias | What it does |
| --- | --- | --- |
| `admin.middleware` | | The host's middleware. Defaults to `[ 'web', 'auth' ]`. Add your 2FA and `verified` middleware here. |
| `EnsureAdminAccess` | `ecommerce-admin.access` | Answers `403` unless the user holds the permission of at least one navigation entry (`AdminNav::canAccess()`), whether or not its route is registered. |
| `ThrottleAdminMutations` | `ecommerce-admin.throttle` | Counts writes against the engine's `ecommerce.admin.mutate` limiter. |
| `HandleAdminInertiaRequests` | `ecommerce-admin.inertia` | Renders pages into the admin's root view and shares the `ecommerceAdmin` props. It runs last, after any Inertia middleware in your `web` group, so the admin's root view wins and your own shared props are kept. |

The route file adds the three package middleware by class name. The aliases are registered too, for routes you register yourself with `admin.routes_enabled` set to `false`. ecommerce-admin-livewire registers the same aliases, so an app with both admins should refer to these by class.

Each controller action then authorizes its own ability, as listed below.

### Rate limiting and the `ecommerceAdminRead` default

`ThrottleAdminMutations` counts one attempt for every request whose method isn't GET, HEAD or OPTIONS. Page loads and the JSON reads are free. A write-method route can opt out by setting the `ecommerceAdminRead` route default (the `ThrottleAdminMutations::READ_DEFAULT` constant) to `true`. Four routes do, because they only compute a preview:

- `orders.edits.preview`
- `promotions.rules.summary`
- `kanban-boards.rules.summary`
- `notifications.preview`

```php
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;

Route::post( 'reports/preview', [ PreviewController::class, 'store' ] )
	->defaults( ThrottleAdminMutations::READ_DEFAULT, true );
```

Over the limit, an Inertia request is redirected back (`303`, with `Retry-After`) and gets an error toast, so the form keeps its input. Any other request gets `429` with `Retry-After` and a JSON body, `{ "message": "…", "retry_after": 12 }`. When the engine hasn't defined the limiter, nothing is counted.

## Table routes

Every list screen with a table registers two more routes beside its index route, through `ResourceTableRoutes::register()`:

| Method | Path | Name | Response | Ability |
| --- | --- | --- | --- | --- |
| POST | `{base}/bulk` | `{base}.bulk` | Back with a toast, or a CSV download for export actions | The table's ability, plus the bulk action's own ability |
| GET | `{base}/export` | `{base}.export` | CSV download of every row matching the search and filters | The table's ability |

The `bulk` route reads `action`, `selected[]`, `all_matching`, `token` and the table state (`q`, `filters`, `sort`, `dir`, `page`, `per_page`). Actions that ask for confirmation need the one-time `token` the table props carry. Each selected record is checked again on its own, and records the user may not change are skipped and counted in the toast.

The tables, their abilities, and their bulk actions are listed in each area below.

## Shell

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/` | `dashboard` | `DashboardController@show` | Page `Dashboard` | Any user who can enter the admin. Each widget has its own ability. |
| GET | `/spotlight` | `spotlight` | `SpotlightController@search` | JSON: an array of `SpotlightGroup` (`[]` when the palette is off) | Any user who can enter the admin. Each provider has its own ability. |
| GET | `/nav` | `nav` | `NavigationController@index` | JSON: `{ sections }`, the sidebar with fresh badge counts. `?url=` marks the active entry. | Any user who can enter the admin |
| GET | `/pickers/{type}` | `pickers.search` | `PickerController@search` | JSON: `{ options }`. Reads `search`, `selected[]` and `exclude[]`. | The picker source's ability: `product.viewAny` for `product`, `variant`, `category` and `tag`, `customer.viewAny` for `customer`. An unknown type is `403`. |
| POST | `/notes/{subjectType}/{subject}` | `notes.store` | `NotesController@store` | Back | `view` and `update` on the subject. `{subjectType}` is `order` or `customer`. |
| DELETE | `/notes/{subjectType}/{subject}/{note}` | `notes.destroy` | `NotesController@destroy` | Back | `view` and `update` on the subject |
| GET | `/timeline/{subjectType}/{subject}` | `timeline.index` | `TimelineController@index` | JSON: the activity timeline. Reads `filter` and `limit`. | `view` on the subject. `{subjectType}` is `order`, `customer`, `product` or `promotion`. |

## Orders

The orders table checks `order.viewAny`. Its bulk actions are **Change sub-status** (`change-substatus`, `order.update` on each order) and **Export selection** (`export`).

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/orders` | `orders.index` | `OrdersController@index` | Page `Orders/Index` | `order.viewAny` |
| POST | `/orders/bulk` | `orders.bulk` | `OrdersController@bulk` | Back or download | See above |
| GET | `/orders/export` | `orders.export` | `OrdersController@export` | CSV | `order.viewAny` |
| GET | `/orders/{order}` | `orders.show` | `OrdersController@show` | Page `Orders/Show` | `view` on the order |
| POST | `/orders/{order}/status` | `orders.status.update` | `OrderStatusController@update` | Back | `view` and `update` on the order |
| POST | `/orders/{order}/substatus` | `orders.substatus.update` | `OrderStatusController@substatus` | Back | `view` and `update` on the order |
| POST | `/orders/{order}/cancel` | `orders.cancel` | `OrderStatusController@cancel` | Back | `view` and `cancel` on the order. One-time token. |
| POST | `/orders/{order}/boards` | `orders.boards.store` | `OrderBoardsController@store` | Back | `view` on the order and `kanbanCard.move` |
| DELETE | `/orders/{order}/boards/{board}` | `orders.boards.destroy` | `OrderBoardsController@destroy` | Back | `view` on the order and `kanbanCard.move` |
| POST | `/orders/{order}/shipments` | `orders.shipments.store` | `OrderShipmentsController@store` | Back | `view` and `update` on the order. One-time token. |
| PATCH | `/orders/{order}/shipments/{shipment}/tracking` | `orders.shipments.tracking` | `OrderShipmentsController@tracking` | Back | `view` and `update` on the order |
| POST | `/orders/{order}/shipments/{shipment}/label` | `orders.shipments.label` | `OrderShipmentsController@label` | Back | `view` and `update` on the order. One-time token. |
| POST | `/orders/{order}/refunds` | `orders.refunds.store` | `OrderRefundsController@store` | Back | `view` and `refund` on the order. One-time token. |
| GET | `/orders/{order}/edits/product` | `orders.edits.product` | `OrderEditsController@product` | JSON: `{ variants, line }` for a product being added | `view` and `update` on the order, `order.edit-fulfilled` once fulfillment has started, and `view` on the product |
| POST | `/orders/{order}/edits/preview` | `orders.edits.preview` | `OrderEditsController@preview` | JSON: the before and after totals. Not rate limited. | As `orders.edits.product`, without the product check |
| POST | `/orders/{order}/edits` | `orders.edits.store` | `OrderEditsController@store` | Back | `view` and `update` on the order, plus `order.edit-fulfilled` once fulfillment has started. One-time token. |
| POST | `/orders/{order}/edits/{edit}/rollback` | `orders.edits.rollback` | `OrderEditsController@rollback` | Back | As `orders.edits.store`. One-time token. |

## Order statuses

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/order-statuses` | `order-statuses.index` | `OrderStatusesController@index` | Page `OrderStatuses/Index` | `orderSubstatus.viewAny` |
| POST | `/order-statuses` | `order-statuses.store` | `OrderStatusesController@store` | Back | `orderSubstatus.create` |
| PUT | `/order-statuses/{substatus}` | `order-statuses.update` | `OrderStatusesController@update` | Back | `update` on the sub-status |
| POST | `/order-statuses/{substatus}/move` | `order-statuses.move` | `OrderStatusesController@move` | Back | `update` on the sub-status |
| GET | `/order-statuses/{substatus}/delete` | `order-statuses.deletion` | `OrderStatusesController@deletion` | JSON: what deleting it affects, with a token | `delete` on the sub-status |
| DELETE | `/order-statuses/{substatus}` | `order-statuses.destroy` | `OrderStatusesController@destroy` | Back | `delete` on the sub-status. One-time token. |

## Products

The products table checks `product.viewAny`. Its bulk actions are **Publish** (`publish`), **Archive** (`archive`), **Mark featured** (`feature`), **Unmark featured** (`unfeature`), **Add to category** (`add-category`), **Remove from category** (`remove-category`), **Add tag** (`add-tag`) and **Remove tag** (`remove-tag`), each needing `product.update` on each product; **Delete** (`delete`, `product.delete` on each product, confirmed); **Export catalog CSV** (`export-catalog`); and **Export selection** (`export`).

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/products` | `products.index` | `ProductsController@index` | Page `Products/Index` | `product.viewAny` |
| POST | `/products/bulk` | `products.bulk` | `ProductsController@bulk` | Back or download | See above |
| GET | `/products/export` | `products.export` | `ProductsController@export` | CSV | `product.viewAny` |
| GET | `/products/export-catalog` | `products.export-catalog` | `ProductsController@exportCatalog` | Catalog CSV of every matching product. See [Product CSV](../usage/product-csv.md). | `product.viewAny` |
| GET | `/products/create` | `products.create` | `ProductsController@create` | Page `Products/Form` | `product.create` |
| POST | `/products` | `products.store` | `ProductsController@store` | Redirect to `products.edit` | `product.create` |
| GET | `/products/{product}/edit` | `products.edit` | `ProductsController@edit` | Page `Products/Form` (read-only without `update`) | `view` on the product |
| PUT | `/products/{product}` | `products.update` | `ProductsController@update` | Back | The form must not be read-only: `update` on the product, and the product type installed |
| GET | `/products/{product}/variants` | `products.variants` | `ProductsController@variants` | JSON: `{ options }`, the product's variants for the grouped and bundled panels | `view` on the product |

### Product import

Every import route needs `product.create` or `product.update`. An import belongs to the user who uploaded it: another user's import id answers `404`.

| Method | Path | Name | Action | Response |
| --- | --- | --- | --- | --- |
| GET | `/products/import` | `products.import` | `ProductImportsController@show` | Page `Products/Import`. `?import={id}` opens an import; otherwise the user's latest unfinished one; `?fresh=1` opens the upload step. |
| POST | `/products/import` | `products.import.upload` | `ProductImportsController@upload` | Redirect to the import |
| GET | `/products/import/sample` | `products.import.sample` | `ProductImportsController@sample` | `products-import-sample.csv` |
| POST | `/products/import/{import}/check` | `products.import.check` | `ProductImportsController@check` | Redirect to the import, with the dry-run report |
| POST | `/products/import/{import}/mapping` | `products.import.edit-mapping` | `ProductImportsController@editMapping` | Redirect to the import, back on the mapping step |
| POST | `/products/import/{import}/apply` | `products.import.apply` | `ProductImportsController@apply` | Redirect to the import. Queues the job. One-time token. |
| POST | `/products/import/{import}/resume` | `products.import.resume` | `ProductImportsController@resume` | Redirect to the import. One-time token. |
| DELETE | `/products/import/{import}` | `products.import.discard` | `ProductImportsController@discard` | Redirect to `products.import?fresh=1` |
| GET | `/products/import/{import}/errors` | `products.import.errors` | `ProductImportsController@errors` | CSV of the failed rows |
| GET | `/products/import/{import}/progress` | `products.import.progress` | `ProductImportsController@progress` | JSON: the import's status and counts, for polling |

## Catalog

### Categories

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/categories` | `categories.index` | `CategoriesController@index` | Page `Categories/Index` | `product.viewAny` |
| POST | `/categories` | `categories.store` | `CategoriesController@store` | Back | `product.viewAny` and `product.create` |
| GET | `/categories/{category}/edit` | `categories.edit` | `CategoriesController@edit` | JSON: the edit form | `product.viewAny` and `product.update` |
| PUT | `/categories/{category}` | `categories.update` | `CategoriesController@update` | Back | `product.viewAny` and `product.update` |
| POST | `/categories/{category}/move` | `categories.move` | `CategoriesController@move` | Back | `product.viewAny` and `product.update` |
| GET | `/categories/{category}/delete` | `categories.deletion` | `CategoriesController@deletion` | JSON: what deleting it affects, with a token | `product.viewAny` and `product.delete` |
| DELETE | `/categories/{category}` | `categories.destroy` | `CategoriesController@destroy` | Back | `product.viewAny` and `product.delete`. One-time token. |

### Tags

The tags table checks `product.viewAny`. Its bulk actions are **Merge** (`merge`, `product.update`, confirmed), **Delete** (`delete`, `product.delete`, confirmed) and **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/tags` | `tags.index` | `TagsController@index` | Page `Tags/Index` | `product.viewAny` |
| POST | `/tags/bulk` | `tags.bulk` | `TagsController@bulk` | Back or download | See above |
| GET | `/tags/export` | `tags.export` | `TagsController@export` | CSV | `product.viewAny` |
| POST | `/tags` | `tags.store` | `TagsController@store` | Back | `product.viewAny` and `product.create` |
| GET | `/tags/merge` | `tags.merge` | `TagsController@merge` | JSON: `{ confirm, token }` for merging into `?target=` | `product.viewAny` and `product.update` |
| PATCH | `/tags/{tag}` | `tags.update` | `TagsController@update` | Back | `product.viewAny` and `product.update` |

### Inventory

The inventory table checks `inventory.viewAny`. Its only bulk action is **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/inventory` | `inventory.index` | `InventoryController@index` | Page `Inventory/Index` | `inventory.viewAny` |
| POST | `/inventory/bulk` | `inventory.bulk` | `InventoryController@bulk` | Download | `inventory.viewAny` |
| GET | `/inventory/export` | `inventory.export` | `InventoryController@export` | CSV | `inventory.viewAny` |
| GET | `/inventory/{item}/adjust` | `inventory.adjustment` | `InventoryController@adjustment` | JSON: the adjust form, with a token | `inventory.viewAny` and `inventory.adjust` on the item. A read-only item is `404`. |
| POST | `/inventory/{item}/adjust` | `inventory.adjust` | `InventoryController@adjust` | Back | `inventory.viewAny` and `inventory.adjust` on the item. One-time token. |
| PATCH | `/inventory/{item}/threshold` | `inventory.threshold` | `InventoryController@threshold` | Back | `inventory.viewAny` and `inventory.adjust` on the item |
| PATCH | `/inventory/{item}/backorder` | `inventory.backorder` | `InventoryController@backorder` | Back | `inventory.viewAny` and `inventory.adjust` on the item |
| POST | `/inventory/bulk-adjust/check` | `inventory.bulk-adjust.check` | `InventoryController@checkBulkAdjust` | JSON: the dry-run report, with a token | `inventory.viewAny` and `inventory.adjust` |
| POST | `/inventory/bulk-adjust` | `inventory.bulk-adjust.apply` | `InventoryController@applyBulkAdjust` | Back | `inventory.viewAny` and `inventory.adjust`. One-time token. |

### Digital files

The digital files table checks `digitalFile.viewAny`. Its bulk actions are **Delete** (`delete`, `digitalFile.delete`), **Archive** (`archive`, `digitalFile.update`) and **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/digital-files` | `digital-files.index` | `DigitalFilesController@index` | Page `DigitalFiles/Index` | `digitalFile.viewAny` |
| POST | `/digital-files/bulk` | `digital-files.bulk` | `DigitalFilesController@bulk` | Back or download | See above |
| GET | `/digital-files/export` | `digital-files.export` | `DigitalFilesController@export` | CSV | `digitalFile.viewAny` |
| POST | `/digital-files` | `digital-files.store` | `DigitalFilesController@store` | Back | `digitalFile.viewAny` and `digitalFile.create` |
| GET | `/digital-files/variants` | `digital-files.variants` | `DigitalFilesController@variants` | JSON: a product's variants for the file form | `digitalFile.viewAny` |
| GET | `/digital-files/{file}/edit` | `digital-files.edit` | `DigitalFilesController@edit` | JSON: the edit form | `digitalFile.viewAny` and `update` on the file |
| PUT | `/digital-files/{file}` | `digital-files.update` | `DigitalFilesController@update` | Back | `digitalFile.viewAny` and `update` on the file |

### License keys

The license keys table opens with `licenseKey.view` or `licenseKey.revoke`. Its only bulk action is **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/license-keys` | `license-keys.index` | `LicenseKeysController@index` | Page `LicenseKeys/Index` | `licenseKey.view` or `licenseKey.revoke` |
| POST | `/license-keys/bulk` | `license-keys.bulk` | `LicenseKeysController@bulk` | Download | `licenseKey.view` or `licenseKey.revoke` |
| GET | `/license-keys/export` | `license-keys.export` | `LicenseKeysController@export` | CSV (keys masked without `licenseKey.view`) | `licenseKey.view` or `licenseKey.revoke` |
| GET | `/license-keys/{key}/activations` | `license-keys.activations` | `LicenseKeysController@activations` | JSON: the key's drawer | `licenseKey.view` or `licenseKey.revoke` on the key |
| POST | `/license-keys/{key}/revoke` | `license-keys.revoke` | `LicenseKeysController@revoke` | Back | `licenseKey.revoke` and `revoke` on the key. One-time token. |
| DELETE | `/license-keys/{key}/activations/{activation}` | `license-keys.activations.destroy` | `LicenseKeysController@deactivate` | Back | `licenseKey.revoke` and `revoke` on the key. One-time token. |

### Reviews

The reviews table checks `review.viewAny` and lists pending reviews unless another status filter is set. Its bulk actions are **Approve** (`approve`), **Reject** (`reject`, with an optional `reason`), **Mark as spam** (`spam`) and **Back to pending** (`requeue`), each needing `review.moderate`, **Delete** (`delete`, `review.delete`) and **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/reviews` | `reviews.index` | `ReviewsController@index` | Page `Reviews/Index` | `review.viewAny` |
| POST | `/reviews/bulk` | `reviews.bulk` | `ReviewsController@bulk` | Back or download | See above |
| GET | `/reviews/export` | `reviews.export` | `ReviewsController@export` | CSV | `review.viewAny` |
| GET | `/reviews/{review}` | `reviews.show` | `ReviewsController@show` | JSON: the review's drawer | `review.viewAny` and `view` on the review |
| POST | `/reviews/{review}/moderate` | `reviews.moderate` | `ReviewsController@moderate` | Back | `review.viewAny`, `review.moderate` and `moderate` on the review |
| POST | `/reviews/{review}/reject` | `reviews.reject` | `ReviewsController@reject` | Back | As `reviews.moderate` |

## Customers

The customers table checks `customer.viewAny`. Its only bulk action is **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/customers` | `customers.index` | `CustomersController@index` | Page `Customers/Index` | `customer.viewAny` |
| POST | `/customers/bulk` | `customers.bulk` | `CustomersController@bulk` | Download | `customer.viewAny` |
| GET | `/customers/export` | `customers.export` | `CustomersController@export` | CSV | `customer.viewAny` |
| GET | `/customers/{customer}` | `customers.show` | `CustomersController@show` | Page `Customers/Show`. `?tab=` picks the tab. | `view` on the customer |
| PATCH | `/customers/{customer}` | `customers.update` | `CustomersController@update` | Back | `view` and `update` on the customer |
| DELETE | `/customers/{customer}` | `customers.destroy` | `CustomersController@destroy` | Redirect to `customers.index` | `view` and `delete` on the customer. One-time token. |
| POST | `/customers/{customer}/addresses` | `customers.addresses.store` | `CustomerAddressesController@store` | Back | `view` and `update` on the customer |
| PATCH | `/customers/{customer}/addresses/{address}` | `customers.addresses.update` | `CustomerAddressesController@update` | Back | `view` and `update` on the customer |
| POST | `/customers/{customer}/addresses/{address}/default` | `customers.addresses.default` | `CustomerAddressesController@makeDefault` | Back | `view` and `update` on the customer |
| DELETE | `/customers/{customer}/addresses/{address}` | `customers.addresses.destroy` | `CustomerAddressesController@destroy` | Back | `view` and `update` on the customer. One-time token. |
| PUT | `/customers/{customer}/preferences` | `customers.preferences.update` | `CustomerPreferencesController@update` | Back | `view` and `update` on the customer |

## Promotions

The promotions table checks `promotion.viewAny`. Its bulk actions are **Switch on** (`activate`) and **Switch off** (`deactivate`), each needing `promotion.update`, **Delete** (`delete`, `promotion.delete` on each promotion, confirmed) and **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/promotions` | `promotions.index` | `PromotionsController@index` | Page `Promotions/Index` | `promotion.viewAny` |
| POST | `/promotions/bulk` | `promotions.bulk` | `PromotionsController@bulk` | Back or download | See above |
| GET | `/promotions/export` | `promotions.export` | `PromotionsController@export` | CSV | `promotion.viewAny` |
| GET | `/promotions/create` | `promotions.create` | `PromotionsController@create` | Page `Promotions/Form` | `promotion.create` |
| POST | `/promotions` | `promotions.store` | `PromotionsController@store` | Redirect to `promotions.edit` | `promotion.create` |
| POST | `/promotions/rules/summary` | `promotions.rules.summary` | `PromotionsController@summary` | JSON: the plain-language rule summary. Not rate limited. | `promotion.create` or `promotion.update` |
| GET | `/promotions/{promotion}/edit` | `promotions.edit` | `PromotionsController@edit` | Page `Promotions/Form` (read-only without `update`). `?tab=` picks the tab. | `view` on the promotion |
| PUT | `/promotions/{promotion}` | `promotions.update` | `PromotionsController@update` | Back | `update` on the promotion |
| POST | `/promotions/{promotion}/coupons` | `promotions.coupons.store` | `PromotionCouponsController@store` | Back | `coupon.create` and `update` on the promotion |
| POST | `/promotions/{promotion}/coupons/generate` | `promotions.coupons.generate` | `PromotionCouponsController@generate` | Back | `coupon.create` and `update` on the promotion |
| GET | `/promotions/{promotion}/coupons/export` | `promotions.coupons.export` | `PromotionCouponsController@export` | CSV of the promotion's codes | `view` on the promotion |
| PATCH | `/promotions/{promotion}/coupons/{coupon}` | `promotions.coupons.update` | `PromotionCouponsController@update` | Back | `view` on the promotion and `update` on the coupon |
| DELETE | `/promotions/{promotion}/coupons/{coupon}` | `promotions.coupons.destroy` | `PromotionCouponsController@destroy` | Back | `view` on the promotion and `delete` on the coupon. One-time token. |

## Shipping

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/shipping` | `shipping.index` | `ShippingController@index` | Page `Shipping/Index` | `shippingZone.viewAny` |
| POST | `/shipping/zones` | `shipping.zones.store` | `ShippingController@store` | Back | `shippingZone.create` |
| PUT | `/shipping/zones/{zone}` | `shipping.zones.update` | `ShippingController@update` | Back | `update` on the zone |
| GET | `/shipping/zones/{zone}/delete` | `shipping.zones.deletion` | `ShippingController@deletion` | JSON: what deleting it affects, with a token | `delete` on the zone |
| DELETE | `/shipping/zones/{zone}` | `shipping.zones.destroy` | `ShippingController@destroy` | Back | `delete` on the zone. One-time token. |
| GET | `/shipping/methods/config` | `shipping.methods.config` | `ShippingMethodsController@config` | JSON: `{ configForm }` for a method type (`?key=`, and `?method=` when editing) | `shippingZone.update`, or `update` on the method's zone |
| POST | `/shipping/zones/{zone}/methods` | `shipping.methods.store` | `ShippingMethodsController@store` | Back | `update` on the zone |
| PUT | `/shipping/methods/{method}` | `shipping.methods.update` | `ShippingMethodsController@update` | Back | `update` on the method's zone |
| POST | `/shipping/methods/{method}/move` | `shipping.methods.move` | `ShippingMethodsController@move` | Back | `update` on the method's zone |
| GET | `/shipping/methods/{method}/delete` | `shipping.methods.deletion` | `ShippingMethodsController@deletion` | JSON: what deleting it affects, with a token | `update` on the method's zone |
| DELETE | `/shipping/methods/{method}` | `shipping.methods.destroy` | `ShippingMethodsController@destroy` | Back | `update` on the method's zone. One-time token. |

## Tax

The tax rates table checks `taxRate.viewAny`. Its bulk actions are **Switch on** (`activate`) and **Switch off** (`deactivate`), each needing `taxRate.update`, **Delete** (`delete`, `taxRate.delete`) and **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/tax` | `tax.index` | `TaxController@index` | Page `Tax/Index` | `taxRate.viewAny` |
| POST | `/tax/bulk` | `tax.bulk` | `TaxController@bulk` | Back or download | See above |
| GET | `/tax/export` | `tax.export` | `TaxController@export` | CSV | `taxRate.viewAny` |
| POST | `/tax/rates` | `tax.rates.store` | `TaxController@store` | Back | `taxRate.create` |
| GET | `/tax/rates/download` | `tax.rates.download` | `TaxController@download` | CSV of every rate, in the import format | `taxRate.viewAny` |
| PUT | `/tax/rates/{rate}` | `tax.rates.update` | `TaxController@update` | Back | `update` on the rate |
| POST | `/tax/classes` | `tax.classes.store` | `TaxClassesController@store` | Back | `taxRate.create` |
| PUT | `/tax/classes/{class}` | `tax.classes.update` | `TaxClassesController@update` | Back | `taxRate.update` on the class |
| GET | `/tax/classes/{class}/delete` | `tax.classes.deletion` | `TaxClassesController@deletion` | JSON: what uses the class, and a token when nothing does | `taxRate.delete` on the class |
| DELETE | `/tax/classes/{class}` | `tax.classes.destroy` | `TaxClassesController@destroy` | Back | `taxRate.delete` on the class. One-time token. |
| POST | `/tax/import/check` | `tax.import.check` | `TaxImportController@check` | JSON: the dry-run report | `taxRate.create` |
| POST | `/tax/import` | `tax.import.store` | `TaxImportController@store` | Back | `taxRate.create`; rows that change an existing rate also need `update` on it. One-time token. |
| GET | `/tax/import/sample` | `tax.import.sample` | `TaxImportController@sample` | `tax-rates-sample.csv` | `taxRate.viewAny` |

## Settings and reports

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/settings/{group}` | `settings.show` | `SettingsController@show` | Page `Settings/Show`. An unknown group is `404`. | `settings.view` |
| PUT | `/settings/{group}` | `settings.update` | `SettingsController@update` | Back | `settings.view` and `settings.update` |
| POST | `/settings/{group}/reset` | `settings.reset` | `SettingsController@reset` | Back | `settings.view` and `settings.update` |
| GET | `/reports/{report}` | `reports.show` | `ReportsController@show` | Page `Reports/Show`. An unknown report is `404`. | `report.view` |
| GET | `/reports/{report}/export` | `reports.export` | `ReportsController@export` | CSV of the report's table, or a redirect to `reports.show` when the range is invalid | `report.view` |

## Kanban boards

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/kanban-boards` | `kanban-boards.index` | `KanbanBoardsController@index` | Page `KanbanBoards/Index` | `kanbanBoard.viewAny` |
| POST | `/kanban-boards` | `kanban-boards.store` | `KanbanBoardsController@store` | Redirect to `kanban-boards.edit` | `kanbanBoard.create` |
| POST | `/kanban-boards/rules/summary` | `kanban-boards.rules.summary` | `KanbanBoardsController@summary` | JSON: the routing rule summary. Not rate limited. | `kanbanBoard.update` |
| GET | `/kanban-boards/{board}/edit` | `kanban-boards.edit` | `KanbanBoardsController@edit` | Page `KanbanBoards/Edit`. `?automation=new` or `?automation={id}` opens the automation drawer. | `view` on the board |
| PUT | `/kanban-boards/{board}` | `kanban-boards.update` | `KanbanBoardsController@update` | Back | `update` on the board |
| POST | `/kanban-boards/{board}/default` | `kanban-boards.default` | `KanbanBoardsController@makeDefault` | Back | `update` on the board |
| POST | `/kanban-boards/{board}/move` | `kanban-boards.move` | `KanbanBoardsController@move` | Back | `update` on the board and on the board it swaps with |
| GET | `/kanban-boards/{board}/delete` | `kanban-boards.deletion` | `KanbanBoardsController@deletion` | JSON: what deleting it affects, with a token | `delete` on the board |
| DELETE | `/kanban-boards/{board}` | `kanban-boards.destroy` | `KanbanBoardsController@destroy` | Back | `delete` on the board. One-time token. |
| POST | `/kanban-boards/{board}/columns` | `kanban-boards.columns.store` | `KanbanColumnsController@store` | Back | `update` on the board |
| PUT | `/kanban-boards/{board}/columns/{column}` | `kanban-boards.columns.update` | `KanbanColumnsController@update` | Back | `update` on the board |
| POST | `/kanban-boards/{board}/columns/{column}/move` | `kanban-boards.columns.move` | `KanbanColumnsController@move` | Back | `update` on the board |
| GET | `/kanban-boards/{board}/columns/{column}/delete` | `kanban-boards.columns.deletion` | `KanbanColumnsController@deletion` | JSON: what deleting it affects, with a token | `update` on the board |
| DELETE | `/kanban-boards/{board}/columns/{column}` | `kanban-boards.columns.destroy` | `KanbanColumnsController@destroy` | Back | `update` on the board. One-time token. |
| GET | `/kanban-boards/{board}/automations/config` | `kanban-boards.automations.config` | `KanbanAutomationsController@config` | JSON: the settings form for a trigger | `update` on the board |
| POST | `/kanban-boards/{board}/automations` | `kanban-boards.automations.store` | `KanbanAutomationsController@store` | Back | `update` on the board |
| PUT | `/kanban-boards/{board}/automations/{automation}` | `kanban-boards.automations.update` | `KanbanAutomationsController@update` | Back | `update` on the board |
| POST | `/kanban-boards/{board}/automations/{automation}/toggle` | `kanban-boards.automations.toggle` | `KanbanAutomationsController@toggle` | Back | `update` on the board |
| GET | `/kanban-boards/{board}/automations/{automation}/delete` | `kanban-boards.automations.deletion` | `KanbanAutomationsController@deletion` | JSON: what deleting it affects, with a token | `update` on the board |
| DELETE | `/kanban-boards/{board}/automations/{automation}` | `kanban-boards.automations.destroy` | `KanbanAutomationsController@destroy` | Back | `update` on the board. One-time token. |

## Notifications

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/notifications` | `notifications.index` | `NotificationsController@index` | Page `Notifications/Index` | `notificationTemplate.viewAny` |
| GET | `/notifications/{template}/edit` | `notifications.edit` | `NotificationsController@edit` | Page `Notifications/Edit` (read-only without `update`) | `view` on the template |
| PUT | `/notifications/{template}` | `notifications.update` | `NotificationsController@update` | Back | `update` on the template |
| POST | `/notifications/{template}/preview` | `notifications.preview` | `NotificationsController@preview` | JSON: the rendered preview. Not rate limited. | `update` on the template |
| PATCH | `/notifications/{template}/active` | `notifications.active` | `NotificationsController@active` | Back | `update` on the template |
| POST | `/notifications/{template}/reset` | `notifications.reset` | `NotificationsController@reset` | Back | `update` on the template |
| POST | `/notifications/{template}/translations` | `notifications.translations.store` | `NotificationsController@storeTranslation` | Redirect to the new translation's `notifications.edit` | `update` on the template |
| POST | `/notifications/{template}/test` | `notifications.test` | `NotificationsController@test` | Back | `update` on the template |

## Webhooks

The subscriptions table and each subscription's deliveries table check `webhookSubscription.viewAny`. Their only bulk action is **Export selection**.

| Method | Path | Name | Action | Response | Ability |
| --- | --- | --- | --- | --- | --- |
| GET | `/webhooks` | `webhooks.index` | `WebhooksController@index` | Page `Webhooks/Index`. `?edit={id}` opens that subscription's edit drawer. | `webhookSubscription.viewAny` |
| POST | `/webhooks/bulk` | `webhooks.bulk` | `WebhooksController@bulk` | Download | `webhookSubscription.viewAny` |
| GET | `/webhooks/export` | `webhooks.export` | `WebhooksController@export` | CSV | `webhookSubscription.viewAny` |
| POST | `/webhooks` | `webhooks.store` | `WebhooksController@store` | Back, with the new signing secret shown once | `webhookSubscription.create` |
| GET | `/webhooks/{subscription}` | `webhooks.show` | `WebhooksController@show` | Page `Webhooks/Show` | `webhookSubscription.viewAny` |
| PUT | `/webhooks/{subscription}` | `webhooks.update` | `WebhooksController@update` | Back | `webhookSubscription.update` on the subscription |
| DELETE | `/webhooks/{subscription}` | `webhooks.destroy` | `WebhooksController@destroy` | Back | `webhookSubscription.delete` on the subscription. One-time token. |
| POST | `/webhooks/{subscription}/rotate` | `webhooks.rotate` | `WebhooksController@rotate` | Back, with the new secret shown once | `webhookSubscription.update` on the subscription. One-time token. |
| POST | `/webhooks/{subscription}/enable` | `webhooks.enable` | `WebhooksController@enable` | Back | `webhookSubscription.update` on the subscription |
| POST | `/webhooks/{subscription}/send-missed` | `webhooks.send-missed` | `WebhooksController@sendMissed` | Back | `webhookSubscription.update` on the subscription |
| POST | `/webhooks/{subscription}/deliveries/bulk` | `webhooks.deliveries.bulk` | `WebhookDeliveriesController@bulk` | Download | `webhookSubscription.viewAny` |
| GET | `/webhooks/{subscription}/deliveries/export` | `webhooks.deliveries.export` | `WebhookDeliveriesController@export` | CSV | `webhookSubscription.viewAny` |
| GET | `/webhooks/{subscription}/deliveries/{delivery}` | `webhooks.deliveries.show` | `WebhookDeliveriesController@show` | JSON: the delivery's drawer (payload, response, attempts) | `webhookSubscription.viewAny` |
| POST | `/webhooks/{subscription}/deliveries/{delivery}/replay` | `webhooks.deliveries.replay` | `WebhookDeliveriesController@replay` | Back | `webhookSubscription.update` on the subscription. One-time token. |
