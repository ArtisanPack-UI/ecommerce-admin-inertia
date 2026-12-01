---
title: Resource Tables
menu_order: 100
meta_description: Add columns, filters and bulk actions to the Inertia ecommerce admin's index screens, draw cells with your own component, or build your own table screen.
---

# Resource Tables

Every index screen is a `ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable` subclass. Each screen's columns, filters and bulk actions pass through a filter, so other packages can add to them on the server. A column can also name a client component that draws its cells.

## The filters

| Filter | Arguments | Returns |
| --- | --- | --- |
| `ap.ecommerceAdminInertia.table.{screen}.columns` | `array $columns`, `ResourceTable $table` | The columns |
| `ap.ecommerceAdminInertia.table.{screen}.filters` | `array $filters`, `ResourceTable $table` | The filters |
| `ap.ecommerceAdminInertia.table.{screen}.bulkActions` | `array $actions`, `ResourceTable $table` | The bulk actions |

Each definition is keyed by its `key`; a later definition with the same key replaces an earlier one. Malformed definitions are skipped.

`{screen}` is the screen key in camelCase, from the table below (`ap.ecommerceAdminInertia.table.licenseKeys.columns`). For a multi-word screen, the filter then runs again under the kebab-case key (`table.license-keys.columns`), on the value the camelCase subscribers returned. Use the camelCase name, which matches the Livewire admin's.

## Screens

| `{screen}` | Kebab-case key | Screen | Query model |
| --- | --- | --- | --- |
| `orders` | | Orders | `Order` |
| `reviews` | | Reviews | `ProductReview` |
| `products` | | Products | `Product` |
| `tags` | | Tags | `ProductTag` |
| `inventory` | | Inventory | `InventoryItem` |
| `digitalFiles` | `digital-files` | Digital files | `DigitalFile` |
| `licenseKeys` | `license-keys` | License keys | `LicenseKey` |
| `customers` | | Customers | `Customer` |
| `promotions` | | Promotions | `Promotion` |
| `taxRates` | `tax-rates` | Tax rates | `TaxRate` |
| `webhooks` | | Webhook subscriptions | `WebhookSubscription` |
| `webhookDeliveries` | `webhook-deliveries` | One subscription's deliveries | `WebhookDelivery` |

The products screen also runs the engine's `ap.ecommerce.product.listQuery` filter on its query, so a filter there narrows the admin list and the engine's own lists alike.

## Columns

| Key | Meaning |
| --- | --- |
| `key` | Required. Unique key; also the row attribute shown when there is no `value`. |
| `label` | Required. Column heading |
| `sortable` | Whether the column sorts. Only honored when the screen's query class can sort by `key`. |
| `class` | Extra classes on the cell |
| `numeric` | `true` aligns the column to the inline end, for numbers and money. Defaults to `true` when `class` contains `text-end`. |
| `value` | A callable receiving the row and returning its cell value |
| `component` | The key of a client component in the `tableCells` registry that draws the cell. Without one, the cell is text. |
| `export` | A callable overriding the CSV value |
| `exportable` | `false` leaves the column out of CSV exports |
| `listed` | `false` keeps the column out of the grid but in CSV exports |
| `labelHidden` | `true` keeps the heading for screen readers only, for an image or icon column |

A text cell is the value cast to a string; dates are formatted in the admin's locale. An exception in `value` is reported and the cell is left empty. The column sent to the page is a `TableColumn` and each row a `TableRow` (both in `-core`).

```php
addFilter( 'ap.ecommerceAdminInertia.table.customers.columns', function ( array $columns ): array {
	$columns[] = [
		'key'   => 'points',
		'label' => __( 'Points' ),
		'value' => fn ( $customer ): string => number_format( PointsLedger::balanceFor( $customer->id ) ),
	];

	return $columns;
} );
```

Avoid a query per row. Eager-load through `ap.ecommerce.product.listQuery` on products, or cache.

### Drawing a cell with your own component

When text isn't enough, set `component` and return an array from `value`. The array is sent as the cell's data, and the React or Vue admin draws the cell with the component registered under that key in the `tableCells` client registry:

```php
addFilter( 'ap.ecommerceAdminInertia.table.customers.columns', function ( array $columns ): array {
	$columns[] = [
		'key'       => 'tier',
		'label'     => __( 'Loyalty tier' ),
		'component' => 'loyalty-tier',
		'value'     => fn ( $customer ): array => [
			'tier'  => LoyaltyTier::for( $customer )->name,
			'label' => LoyaltyTier::for( $customer )->label(),
		],
		'export'    => fn ( $customer ): string => LoyaltyTier::for( $customer )->label(),
	];

	return $columns;
} );
```

```ts
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS } from '@artisanpack-ui/ecommerce-admin-core';
import LoyaltyTierCell from './LoyaltyTierCell';

addAction(HOOKS.register, (registries) => {
  registries.tableCells.register('loyalty-tier', LoyaltyTierCell);
});
```

Give such a column an `export` callable, so the CSV gets text rather than an array.

## Filters

| Key | Meaning |
| --- | --- |
| `key` | Required. Unique key; also the URL key (`filters[key]=…`) |
| `label` | Required. Visible label |
| `type` | `select` (default), `multiselect`, `text`, `boolean`, `date-range` or `number-range` (`ResourceTable::FILTER_TYPES`). A filter with any other type is skipped. |
| `options` | For `select` and `multiselect`: `[ [ 'id' => …, 'name' => … ] ]`. `boolean` gets Yes/No automatically. |
| `apply` | `callable( Builder $query, mixed $value )`. Required for filters the screen's query class doesn't handle, which is every filter you add. |

A `date-range` value is `[ 'from' => 'Y-m-d', 'to' => 'Y-m-d' ]`. A `number-range` value is `[ 'min' => …, 'max' => … ]`. Either end may be missing. Values from the URL are normalized against the definition before `apply` runs: a `select` value must be one of its options, a date must be a real calendar date, and empty values never reach `apply`.

```php
addFilter( 'ap.ecommerceAdminInertia.table.orders.filters', function ( array $filters ): array {
	$filters[] = [
		'key'   => 'subscription',
		'label' => __( 'Subscription renewals' ),
		'type'  => 'boolean',
		'apply' => function ( $query, $value ): void {
			'1' === (string) $value
				? $query->whereNotNull( 'meta->subscription_id' )
				: $query->whereNull( 'meta->subscription_id' );
		},
	];

	return $filters;
} );
```

## Bulk actions

| Key | Meaning |
| --- | --- |
| `key` | Required. Unique key |
| `label` | Required. Button label |
| `handler` | Required. `callable( Builder $selection, ResourceTable $table )`. Return a success message (shown as a success toast), a `Response` such as a download, or `null`. |
| `icon` | A design-system (Lucide) icon name (default `zap`) |
| `ability` | `{resource}.{action}`. The action is hidden from, and refused for, users without it. |
| `confirm` | A confirmation message. The action then asks first and carries a one-time token, so it runs once. |
| `download` | `true` when the handler answers with a file, so the client posts the action outside Inertia. |

The React and Vue admins treat an action with `confirm` as destructive: they ask before it runs and send its token (`TableBulkAction.token`) with the request.

`$selection` is a query for the selected rows, or for every row matching the current search and filters when the user chose "select all matching". The `ability` is an account-level check. Authorize each record in your handler when your rules depend on the record, and use `ResourceTable::withDeniedNote()` to say how many rows were skipped:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable;

addFilter( 'ap.ecommerceAdminInertia.table.orders.bulkActions', function ( array $actions ): array {
	$actions[] = [
		'key'     => 'pause-subscriptions',
		'label'   => __( 'Pause subscriptions' ),
		'icon'    => 'pause',
		'ability' => 'order.update',
		'confirm' => __( 'Pause the subscriptions on the selected orders?' ),
		'handler' => function ( $selection ): string {
			$paused = 0;
			$denied = 0;

			$selection->each( function ( $order ) use ( &$paused, &$denied ): void {
				if ( ! Authorization::allows( auth()->user(), 'order.update', $order ) ) {
					$denied++;

					return;
				}

				app( SubscriptionService::class )->pauseFor( $order );
				$paused++;
			} );

			return ResourceTable::withDeniedNote(
				trans_choice( ':count subscription paused.|:count subscriptions paused.', $paused, [ 'count' => $paused ] ),
				$denied,
			);
		},
	];

	return $actions;
} );
```

A bulk action posts to the screen's `bulk` route and redirects back to the list with its toast. The client keeps the selection, but the server trusts none of it: selected keys must be positive integers and are capped at `tables.max_selection` (by default the largest page size times 50), "select all matching" re-runs the filters the client sends, and each action re-checks its ability.

Every core table also offers "Export selection" (`ResourceTable::EXPORT_ACTION`) and an export of the filtered table, both as CSV capped at `tables.export_max_rows`. An export that was cut short carries the `X-Ecommerce-Admin-Export-Limit` header (`ResourceTable::TRUNCATED_HEADER`) with the number of rows it holds.

## Building your own index screen

A satellite's own list screen can reuse the whole table: search, filters, sorting, paging, selection, bulk actions, export and the `table.{screen}.*` filters under its own screen key. You supply:

1. **A `ResourceQuery` subclass** (`ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery`) with `baseQuery()`, `applySearch()`, `filters()`, `sorts()` and `defaultSort()`. `build()` ignores unknown filters and sorts and caps the search.
2. **A `ResourceTable` subclass** with `screen()`, `query()`, `ability()`, `columns()` and `caption()`, and optionally `filters()`, `bulkActions()` (add `$this->exportBulkAction()` for "Export selection"), `rowLabel()`, `rowData()` and `routeBase()`.
3. **A controller** that renders `$table->props( TableState::fromRequest( $request ) )` into your page and uses the `HandlesResourceTable` concern, implementing `resourceTable( Request $request ): ResourceTable`.
4. **The bulk and export routes**, registered with `ResourceTableRoutes::register( $base, $controller )` under the admin's route-name prefix, so `routeBase()` returning `$base` finds them.

```php
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\EnsureAdminAccess;
use ArtisanPackUI\EcommerceAdminInertia\Http\Middleware\ThrottleAdminMutations;
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes;
use Illuminate\Support\Facades\Route;

Route::prefix( AdminRoutes::pathPrefix() )
	->middleware( [
		...(array) config( 'artisanpack.ecommerce-admin-inertia.admin.middleware', [ 'web', 'auth' ] ),
		EnsureAdminAccess::class,
		ThrottleAdminMutations::class,
	] )
	->name( AdminRoutes::prefix() )
	->group( function (): void {
		Route::get( 'subscriptions', [ SubscriptionsController::class, 'index' ] )->name( 'subscriptions.index' );
		ResourceTableRoutes::register( 'subscriptions', SubscriptionsController::class );
	} );
```

`ThrottleAdminMutations` puts the bulk and export writes under the engine's `ecommerce.admin.mutate` rate limit, as on the admin's own routes.

Your page receives a `ResourceTableProps`. The table state travels in the query string under the names the Livewire admin uses (`q`, `filters[…]`, `sort`, `dir`, `per_page`, `page`), so `-core`'s table helpers build every request: `tableQuery()` for the URL, `bulkActionBody()` for a bulk action, `exportLimit()` for a cut-short export, and `toggleSort()`, `ariaSort()`, `pageSelectionState()`, `togglePageSelection()` and `offersSelectAll()` for the controls. See the [TypeScript reference](../reference/typescript.md) and the [PHP API reference](../reference/php-api.md).

The admin's own Vite entry only resolves `EcommerceAdmin/` pages, so render your page through an Inertia entry that can resolve it, such as the host's own entry with the two resolvers combined (see [Your own Inertia entry](../installation/own-inertia-entry.md)). See [Routes](../reference/routes.md) for the middleware the admin's routes run.

## Other screens

Categories, shipping, notification templates, order statuses and kanban boards aren't resource tables and have no table filters.
