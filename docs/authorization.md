---
title: Authorization
menu_order: 60
meta_description: The engine abilities behind every admin screen and action, the ecommerce.admin gate, and how cms-framework RBAC permissions map to them.
---

# Authorization

The admin calls the engine's services in-process, so it doesn't pass through the REST layer's `ecommerce.can` middleware. It enforces the engine's abilities itself, on the server, for every request:

- **Entering the admin.** Every admin route runs `EnsureAdminAccess` (`ecommerce-admin.access`), which lets a user in only when they hold the permission of at least one navigation entry (`AdminNav::canAccess()`). The entry's route doesn't have to be registered, so the entry needn't be visible. That covers the pages and every JSON and form route the pages call.
- **Each screen.** The controller action that renders a page authorizes the screen's ability before it builds any props.
- **Each action.** Every write, and every JSON read, authorizes again in its controller or form request, because any route can be called directly with a forged request.

What a page shows follows from the same checks: the props carry flags such as `canCreate`, `canUpdate` and `canDelete`, and a page hides or disables what the user may not do. Hiding a button is only a convenience; the route refuses the request either way.

A denial ends in a `403` ("You are not allowed to do that."). A record id that doesn't exist answers `404` only to users who hold the ability the route checks before looking the record up, and `403` to everyone else, so ids can't be probed. For most screens that ability is listing that kind of record (`order.viewAny`, `product.viewAny`, …). Some routes check more first: a review's detail also needs `review.view`, a digital file's edit needs `digitalFile.update`, and a webhook delivery's write actions need `webhookSubscription.update`. The default is deny: a screen answers `403` unless a Gate ability, an assigned cms-framework permission, or an ability filter grants access.

## How an ability is decided

Abilities are `{resource}.{action}`, such as `order.viewAny` or `order.edit-fulfilled`. The admin checks them through `Authorization::allows()`, and the engine's policies do the same for record checks. Both end in the engine's `EcommerceAuthorizer`, which decides in this order:

1. the Gate ability `ecommerce.{resource}.{action}`, when it's defined, with the record as its argument when there is one;
2. otherwise the umbrella `ecommerce.admin` gate, when it's defined;
3. then the `ap.ecommerce.abilities.{resource}.{action}` filter, which receives the answer so far and can change it.

The simplest setup is the umbrella gate:

```php
// app/Providers/AppServiceProvider.php
use Illuminate\Support\Facades\Gate;

public function boot(): void
{
	Gate::define( 'ecommerce.admin', fn ( $user ) => $user->is_admin );
}
```

For finer control, define individual abilities. A Gate ability receives the record when there is one, so it can check ownership:

```php
use Illuminate\Support\Facades\Gate;

Gate::define( 'ecommerce.order.viewAny', fn ( $user ) => $user->hasRole( 'fulfillment' ) );
Gate::define( 'ecommerce.order.view', fn ( $user, $order = null ) => $user->hasRole( 'fulfillment' ) );
Gate::define( 'ecommerce.order.update', fn ( $user, $order = null ) => $user->hasRole( 'fulfillment' ) );
```

Or grant an ability through its filter. The callback receives the answer so far, the user, the request and the record:

```php
addFilter( 'ap.ecommerce.abilities.inventory.adjust', function ( bool $allowed, $user, $request, $subject ): bool {
	return $allowed || $user->hasRole( 'warehouse' );
} );
```

To check an ability yourself, for example in a satellite's own controller, use the same class the admin uses:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;

if ( ! Authorization::allows( $request->user(), 'order.refund', $order ) ) {
	abort( 403, __( 'You are not allowed to do that.' ) );
}
```

A product whose type comes from a satellite that isn't installed always opens read-only, with a warning, and can't be saved. This applies even to a full admin.

## With cms-framework

When `artisanpack-ui/cms-framework` is installed (and the engine's `artisanpack.ecommerce.cms_framework.enabled` is on), the engine:

- registers one RBAC permission per ability, with the slug `ecommerce.{resource}.{action}`;
- creates a `shop-manager` role that holds all of them;
- defines each ability as a Gate you haven't defined yourself, deferring to the `ecommerce.admin` umbrella.

The permissions come from the engine's ability catalog, which this admin and ecommerce-admin-livewire share, so they always match the abilities the admin checks. They are registered by `php artisan ecommerce:sync-permissions` and after every `php artisan migrate`. `ecommerce-admin-inertia:install` doesn't sync them; it reminds you to assign the `shop-manager` role, or individual permissions, to your staff.

Because each ability is now a defined Gate, cms-framework's RBAC `Gate::before` check decides it from the user's roles first. In practice:

- **Roles decide.** A user is granted an ability when one of their roles holds the matching permission, and refused when none does. The `ecommerce.admin` gate is only reached for abilities RBAC doesn't answer.
- **Your own gates don't override roles.** When you `Gate::define()` an `ecommerce.{resource}.{action}` ability yourself, the engine doesn't redefine it, but RBAC's `Gate::before` answers every synced permission first, granting it when a role holds it and refusing it when none does, so your closure never runs for that ability. Use roles and permissions, or an ability filter, to grant or deny it.
- **Filters run last.** An `ap.ecommerce.abilities.{resource}.{action}` filter can still grant (or deny) an ability after RBAC has answered, which is the way to give a user access without assigning a role.

## Two-factor authentication

Neither the engine nor the admin applies 2FA. Add your 2FA and `verified` middleware to `admin.middleware`, which wraps every admin route, including the command palette's search and the pickers:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'admin' => [
	'middleware' => [ 'web', 'auth', 'verified', 'two-factor' ],
],
```

## Every ability

These are the engine's abilities, registered as RBAC permissions with an `ecommerce.` prefix.

| Resource | Actions |
| --- | --- |
| `product` | `viewAny`, `view`, `create`, `update`, `delete`, `restore` |
| `order` | `viewAny`, `view`, `create`, `update`, `edit-fulfilled`, `cancel`, `refund` |
| `refund` | `create`, `view` |
| `customer` | `viewAny`, `view`, `update`, `delete` |
| `promotion` | `viewAny`, `view`, `create`, `update`, `delete` |
| `coupon` | `create`, `update`, `delete` |
| `taxRate` | `viewAny`, `create`, `update`, `delete` |
| `shippingZone` | `viewAny`, `create`, `update`, `delete` |
| `kanbanBoard` | `viewAny`, `view`, `create`, `update`, `delete` |
| `kanbanCard` | `move` |
| `notificationTemplate` | `viewAny`, `view`, `update` |
| `webhookSubscription` | `viewAny`, `create`, `update`, `delete` |
| `digitalFile` | `viewAny`, `create`, `update`, `delete` |
| `licenseKey` | `view`, `revoke` |
| `review` | `viewAny`, `view`, `moderate`, `delete` |
| `orderSubstatus` | `viewAny`, `view`, `create`, `update`, `delete` |
| `inventory` | `viewAny`, `adjust` |
| `settings` | `view`, `update` |
| `report` | `view` |

Satellites add resources to the catalog with the engine's `ap.ecommerce.abilities.catalog` filter.

Inventory has its own abilities, separate from `product.*`, so staff can count and adjust stock without editing products. `product.viewAny` and `product.update` don't grant them. Tax classes use the `taxRate.*` abilities.

The admin issues refunds under `order.refund`. `refund.create` and `refund.view` are used by the engine's REST API, not by the admin. Coupons have no view abilities of their own: they're shown inside their promotion, so viewing and exporting them needs `view` on the promotion, and the command palette's coupon results need `promotion.viewAny` and `view` on the coupon's promotion.

## Abilities per screen

| Screen | Route name (`artisanpack.ecommerce.admin.…`) | To open it |
| --- | --- | --- |
| Dashboard | `dashboard` | Any user who can enter the admin. Each widget and figure has its own ability; see [Dashboard](usage/dashboard.md). |
| Orders | `orders.index` | `order.viewAny` |
| Order detail | `orders.show` | `view` on the order |
| Reviews | `reviews.index` | `review.viewAny` |
| Products | `products.index` | `product.viewAny` |
| New product | `products.create` | `product.create` |
| Edit product | `products.edit` | `view` on the product (read-only without `update`) |
| Product import | `products.import` | `product.create` or `product.update` |
| Categories | `categories.index` | `product.viewAny` |
| Tags | `tags.index` | `product.viewAny` |
| Inventory | `inventory.index` | `inventory.viewAny` |
| Digital files | `digital-files.index` | `digitalFile.viewAny` |
| License keys | `license-keys.index` | `licenseKey.view` or `licenseKey.revoke`¹ |
| Customers | `customers.index` | `customer.viewAny` |
| Customer detail | `customers.show` | `view` on the customer |
| Promotions | `promotions.index` | `promotion.viewAny` |
| New promotion | `promotions.create` | `promotion.create` |
| Edit promotion | `promotions.edit` | `view` on the promotion (read-only without `update`) |
| Shipping | `shipping.index` | `shippingZone.viewAny` |
| Tax | `tax.index` | `taxRate.viewAny` |
| Notifications | `notifications.index` | `notificationTemplate.viewAny` |
| Edit notification | `notifications.edit` | `view` on the template (read-only without `update`) |
| Webhooks | `webhooks.index`, `webhooks.show` | `webhookSubscription.viewAny` |
| Order statuses | `order-statuses.index` | `orderSubstatus.viewAny` |
| Kanban boards | `kanban-boards.index` | `kanbanBoard.viewAny` |
| Edit kanban board | `kanban-boards.edit` | `view` on the board |
| Reports | `reports.show` | `report.view` |
| Settings | `settings.show` | `settings.view` |

¹ A user with only `licenseKey.revoke` can open the screen, but sees each key masked to its last four characters and can't search by key. Keys are shown in full only with `licenseKey.view`. The License keys navigation entry needs `licenseKey.view`, and no core entry accepts `licenseKey.revoke`, so a user whose only ability is `licenseKey.revoke` gets a 403 when entering the admin. They can open the screen by its URL only when another ability, or a satellite's navigation entry, lets them into the admin.

Screens appear in the navigation only for users who can open them.

## Abilities per action

Viewing on every list screen (search, filter, sort, paginate, select rows, export the selection or the whole list as CSV) needs only the screen's ability. The tables below list everything else, with the route each action posts to. For every route, its method and its response, see [Routes](reference/routes.md).

A bulk action is offered only to users who hold its ability, and is checked again when it runs. Each selected record is also checked on its own: records the user may not change are skipped, and the result says how many were skipped.

### Orders

| Action | Route | Ability |
| --- | --- | --- |
| Bulk: change sub-status | `orders.bulk` (`change-substatus`) | `order.update` on each order |
| Change status or sub-status | `orders.status.update`, `orders.substatus.update` | `update` on the order |
| Cancel the order | `orders.cancel` | `cancel` on the order |
| Issue a refund | `orders.refunds.store` | `refund` on the order |
| Create a shipment | `orders.shipments.store` | `update` on the order |
| Edit tracking | `orders.shipments.tracking` | `update` on the order |
| Buy a shipping label | `orders.shipments.label` | `update` on the order |
| Edit the order (add a product, preview, apply, roll back) | `orders.edits.product`, `orders.edits.preview`, `orders.edits.store`, `orders.edits.rollback` | `update` on the order; also `order.edit-fulfilled` once fulfillment has started. Adding a product also needs `view` on it. |
| Search products while editing | `pickers.search` (`product`, `variant`) | `product.viewAny` |
| Add or remove a board assignment | `orders.boards.store`, `orders.boards.destroy` | `kanbanCard.move` |
| Add or delete a note | `notes.store`, `notes.destroy` | `update` on the order |
| Load more timeline entries | `timeline.index` | `view` on the order |

Every order action also needs `view` on the order. License keys on the order are shown in full only with `licenseKey.view`. **Open board** on a board assignment shows only with `kanbanBoard.view` on that board.

### Reviews

| Action | Route | Ability |
| --- | --- | --- |
| Show a review | `reviews.show` | `view` on the review |
| Approve, mark as spam, requeue | `reviews.moderate` | `review.moderate`, and `moderate` on the review |
| Reject with a reason | `reviews.reject` | `review.moderate`, and `moderate` on the review |
| Bulk: approve, reject, mark as spam, back to pending | `reviews.bulk` | `review.moderate` |
| Bulk: delete | `reviews.bulk` (`delete`) | `review.delete` |

### Products

| Action | Route | Ability |
| --- | --- | --- |
| Save a new product | `products.store` | `product.create` |
| Save an existing product | `products.update` | `update` on the product, with its type installed |
| Load a child product's variants (grouped and bundled panels) | `products.variants` | `view` on the child product |
| Search categories, tags, child products, or linked products | `pickers.search` | `product.viewAny` |
| Export catalog CSV | `products.export-catalog`, `products.bulk` (`export-catalog`) | `product.viewAny` |
| Bulk: publish, archive, mark or unmark featured, add or remove a category or tag | `products.bulk` | `product.update` on each product |
| Bulk: delete | `products.bulk` (`delete`) | `product.delete` on each product |

### Product import

| Action | Route | Ability |
| --- | --- | --- |
| Upload, map columns, check, apply, resume, discard | `products.import.*` | `product.create` or `product.update` |
| Download failed rows or the sample file | `products.import.errors`, `products.import.sample` | `product.create` or `product.update` |
| Each imported row | | `product.create` (new) or `product.update` (existing), for the user who started the import. Creating a tag needs `product.create`. Stock columns need `inventory.adjust`, and are skipped with a warning without it. |

### Categories and tags

| Action | Route | Ability |
| --- | --- | --- |
| Create a category | `categories.store` | `product.create` |
| Edit or reorder a category | `categories.edit`, `categories.update`, `categories.move` | `product.update` |
| Delete a category | `categories.deletion`, `categories.destroy` | `product.delete` |
| Create a tag | `tags.store` | `product.create` |
| Rename a tag | `tags.update` | `product.update` |
| Delete tags | `tags.bulk` (`delete`) | `product.delete` |
| Merge tags | `tags.merge`, `tags.bulk` (`merge`) | `product.update` |

Every category and tag action also needs `product.viewAny`.

### Inventory

| Action | Route | Ability |
| --- | --- | --- |
| Adjust stock | `inventory.adjustment`, `inventory.adjust` | `inventory.adjust` on the item |
| Edit the low-stock threshold | `inventory.threshold` | `inventory.adjust` on the item |
| Toggle backorders | `inventory.backorder` | `inventory.adjust` on the item |
| Bulk adjust from CSV | `inventory.bulk-adjust.check`, `inventory.bulk-adjust.apply` | `inventory.adjust` |

### Digital files and license keys

| Action | Route | Ability |
| --- | --- | --- |
| Create a digital file | `digital-files.store` | `digitalFile.create` |
| Edit a digital file | `digital-files.edit`, `digital-files.update` | `update` on the file |
| Delete digital files | `digital-files.bulk` (`delete`) | `digitalFile.delete`, and `delete` on each file |
| Archive digital files | `digital-files.update` (the Archived switch), `digital-files.bulk` (`archive`) | `digitalFile.update` |
| Search products for a file | `pickers.search`, `digital-files.variants` | `product.viewAny`; `digitalFile.viewAny` for the variants |
| Show a key's activations | `license-keys.activations` | `licenseKey.view` or `licenseKey.revoke` on the key (fingerprints masked and IP addresses hidden without `licenseKey.view`) |
| Deactivate a machine | `license-keys.activations.destroy` | `licenseKey.revoke`, and `revoke` on the key |
| Revoke a key | `license-keys.revoke` | `licenseKey.revoke`, and `revoke` on the key |

### Customers

| Action | Route | Ability |
| --- | --- | --- |
| Edit details | `customers.update` | `update` on the customer |
| Delete and anonymize | `customers.destroy` | `delete` on the customer |
| Add, edit, or delete an address; set a default | `customers.addresses.*` | `update` on the customer |
| Save notification preferences | `customers.preferences.update` | `update` on the customer |
| Add or delete a note | `notes.store`, `notes.destroy` | `update` on the customer |
| See the Orders tab's orders | | `order.viewAny` |

Every customer action also needs `view` on the customer.

### Promotions and coupons

| Action | Route | Ability |
| --- | --- | --- |
| Save a new promotion | `promotions.store` | `promotion.create` |
| Save an existing promotion | `promotions.update` | `update` on the promotion |
| Preview the rule summary | `promotions.rules.summary` | `promotion.create` or `promotion.update` |
| Search products in a rule | `pickers.search` | `product.viewAny` |
| Bulk: switch on, switch off | `promotions.bulk` | `promotion.update` |
| Bulk: delete | `promotions.bulk` (`delete`) | `promotion.delete` on each promotion |
| Add or generate codes | `promotions.coupons.store`, `promotions.coupons.generate` | `coupon.create`, and `update` on the promotion |
| Rename a code | `promotions.coupons.update` | `update` on the coupon |
| Delete a code | `promotions.coupons.destroy` | `delete` on the coupon |
| Export codes | `promotions.coupons.export` | `view` on the promotion |
| See linked orders and customer names on the Usage tab | | `order.view` and `customer.view` |

Every coupon action also needs `view` on the promotion.

### Shipping and tax

| Action | Route | Ability |
| --- | --- | --- |
| Create a zone | `shipping.zones.store` | `shippingZone.create` |
| Edit a zone | `shipping.zones.update` | `update` on the zone |
| Delete a zone | `shipping.zones.deletion`, `shipping.zones.destroy` | `delete` on the zone |
| Add, edit, reorder, or delete a method | `shipping.methods.*` | `update` on the method's zone |
| Create a tax rate or class | `tax.rates.store`, `tax.classes.store` | `taxRate.create` |
| Edit a tax rate or class | `tax.rates.update`, `tax.classes.update` | `update` on the rate or class |
| Delete a tax class | `tax.classes.deletion`, `tax.classes.destroy` | `delete` on the class |
| Bulk: switch rates on or off | `tax.bulk` | `taxRate.update` |
| Bulk: delete rates | `tax.bulk` (`delete`) | `taxRate.delete` |
| Import rates from CSV | `tax.import.check`, `tax.import.store` | `taxRate.create`; rows that update an existing rate also need `update` on it |
| Download rates, download the sample | `tax.rates.download`, `tax.import.sample` | `taxRate.viewAny` |

### Notifications and webhooks

| Action | Route | Ability |
| --- | --- | --- |
| Save a template, preview it | `notifications.update`, `notifications.preview` | `update` on the template |
| Switch a template on or off | `notifications.active` | `update` on the template |
| Reset to default | `notifications.reset` | `update` on the template |
| Add a locale | `notifications.translations.store` | `update` on the template |
| Send a test | `notifications.test` | `update` on the template |
| Create a subscription | `webhooks.store` | `webhookSubscription.create` |
| Edit a subscription | `webhooks.update` | `webhookSubscription.update` on it |
| Delete a subscription | `webhooks.destroy` | `webhookSubscription.delete` on it |
| Rotate the secret | `webhooks.rotate` | `webhookSubscription.update` on it |
| Re-enable a disabled subscription, send missed deliveries | `webhooks.enable`, `webhooks.send-missed` | `webhookSubscription.update` on it |
| Inspect a delivery | `webhooks.deliveries.show` | `webhookSubscription.viewAny` |
| Replay a delivery | `webhooks.deliveries.replay` | `webhookSubscription.update` on the subscription |

### Order statuses and kanban boards

| Action | Route | Ability |
| --- | --- | --- |
| Create a sub-status | `order-statuses.store` | `orderSubstatus.create` |
| Edit or reorder a sub-status | `order-statuses.update`, `order-statuses.move` | `update` on the sub-status |
| Delete a sub-status | `order-statuses.deletion`, `order-statuses.destroy` | `delete` on the sub-status |
| Create a board | `kanban-boards.store` | `kanbanBoard.create` |
| Make a board the default, reorder boards | `kanban-boards.default`, `kanban-boards.move` | `update` on the board (and on the board it swaps with) |
| Delete a board | `kanban-boards.deletion`, `kanban-boards.destroy` | `delete` on the board |
| Edit a board, its routing rules, columns, and automations | `kanban-boards.update`, `kanban-boards.rules.summary`, `kanban-boards.columns.*`, `kanban-boards.automations.*` | `update` on the board |
| Search products in a rule | `pickers.search` | `product.viewAny` |

### Reports and settings

| Action | Route | Ability |
| --- | --- | --- |
| Export a report as CSV | `reports.export` | `report.view` |
| Save settings, reset a value, confirm a base-currency change | `settings.update`, `settings.reset` | `settings.view` and `settings.update` |

## One-time action tokens

Destructive and money-moving actions (refunds, cancellations, shipments, labels, order edits and rollbacks, confirmed bulk actions, deletes, secret rotation, replays, imports) carry a one-time token. The page receives the token in its props, minted by `ActionGuard::issue()` for the user, the screen, the action and the record. It posts the token back with the write, and the controller runs the write through `ActionGuard::run()`.

A token is spent on first use and expires after 12 hours (`ActionTokens::TTL_SECONDS`). A second submission of the same token, from a double click or a replayed request, changes nothing and shows "That action was already submitted." An expired or forged token shows "This action has expired." When the write fails, the token is released so the user can try again, unless the write limits that with `$releaseOn`. See [One-time actions](advanced.md#one-time-actions) for writes with external side effects.

To give your own action the same protection:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

// When rendering the page.
$props['archiveToken'] = ActionGuard::issue( 'my-satellite.subscriptions', 'archive', $subscription );

// In the controller action the page posts to.
$archived = ActionGuard::run(
	(string) $request->input( 'token' ),
	'my-satellite.subscriptions',
	'archive',
	static fn (): bool => $subscription->archive(),
	$subscription,
);

if ( true === $archived ) {
	Toasts::success( __( 'Subscription archived.' ) );
}

return back( 303 );
```
