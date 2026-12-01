---
title: Hooks
menu_order: 20
meta_description: Every server filter and client hook the Inertia ecommerce admin fires, and the hooks from other packages it uses.
---

# Hooks

Every filter the admin applies on the server, the client hooks the React and Vue admins fire, and the hooks from other packages the admin uses.

Register server filters with `addFilter()` from `artisanpack-ui/hooks`, usually in a service provider's `boot()`. A filter must return a value of the same shape it received. Register client hooks with `addAction()` and `addFilter()` from `@artisanpack-ui/hooks-js`; the names are in `HOOKS` from `@artisanpack-ui/ecommerce-admin-core`.

The admin fires no server actions (`doAction()`). Every hook here is **Since:** 1.0.0.

## Server filters

| Filter | Arguments | Return | Applied when | Docs |
| --- | --- | --- | --- | --- |
| `ap.ecommerceAdminInertia.nav.items` | `array $items` | Navigation entries | Building the navigation (every admin page) | [Navigation](../extending/navigation.md) |
| `ap.ecommerceAdminInertia.nav.sections` | `array $sections` (key => `[ 'label' => ?string, 'position' => int ]`) | Sections | Building the navigation | [Navigation](../extending/navigation.md) |
| `ap.ecommerceAdminInertia.nav.badge` | `null $count`, `string $badge` | `int\|null` count | Resolving a badge key the admin doesn't know | [Navigation](../extending/navigation.md) |
| `ap.ecommerceAdminInertia.nav.badgeLabel` | `string $label`, `string $badge`, `int $count` | `string` accessible badge description | Describing a badge the admin doesn't know | [Navigation](../extending/navigation.md) |
| `ap.ecommerceAdminInertia.dashboard.widgets` | `array $widgets`, `?Authenticatable $user` | Widgets | Building the dashboard | [Dashboard widgets](../extending/dashboard-widgets.md) |
| `ap.ecommerceAdminInertia.spotlight.providers` | `array $providers` (name => `SpotlightProvider` instance or class name), `?Authenticatable $user` | Providers | Building the command palette and every palette search | [Command palette](../extending/command-palette.md) |
| `ap.ecommerceAdminInertia.table.{screen}.columns` | `array $columns`, `ResourceTable $table` | Columns | Rendering, querying or exporting an index screen | [Resource tables](../extending/resource-tables.md) |
| `ap.ecommerceAdminInertia.table.{screen}.filters` | `array $filters`, `ResourceTable $table` | Filters | Rendering or querying an index screen | [Resource tables](../extending/resource-tables.md) |
| `ap.ecommerceAdminInertia.table.{screen}.bulkActions` | `array $actions`, `ResourceTable $table` | Bulk actions | Rendering or running a bulk action | [Resource tables](../extending/resource-tables.md) |
| `ap.ecommerceAdminInertia.sharedProps` | `array $props`, `Request $request` | The `ecommerceAdmin` shared prop | Every admin page response | [Shared props](../frontend/shared-props.md) |
| `ap.ecommerceAdminInertia.layout.viteEntries` | `array $entries` (Vite entry paths, starting with `inertia.entry`) | Vite entry paths | Rendering the root view | [Layout](../extending/layout.md) |
| `ap.ecommerceAdminInertia.timeline.entry` | `array $presented` (`icon`, `tone`, `description`, `known`), `Model $row`, `Model $subject` | `array` with any of `icon`, `tone`, `description`, `known` | Presenting each activity timeline entry | [Below](#describe-a-satellites-timeline-event) |
| `ap.ecommerceAdminInertia.statusBadge` | `array $presented` (`label`, `color`), `string $type`, `string $value` | `array` with `label`, `color` | Presenting any status badge | [Below](#label-a-status-value) |
| `ap.ecommerceAdminInertia.ruleBuilder.describe` | `?string $text` (`null`), `string $registry`, `string $type`, `array $config` | Lower-case phrase, or `null` | Describing a rule row in a promotion or kanban rule summary | [Config forms](../extending/config-forms.md) |
| `ap.ecommerceAdminInertia.reports.{report}.table` | `array $table` (`columns`, `rows`, `totals`), `array $result` | Table | Rendering or exporting a report | [Below](#add-columns-to-a-report) |
| `ap.ecommerceAdminInertia.order.taxBreakdown` | `array $lines` (`[ 'label' => string, 'amount' => int ]`), `Order $order` | Tax lines | Presenting an order's totals | [Below](#show-a-jurisdiction-tax-breakdown) |
| `ap.ecommerceAdminInertia.currencies` | `array $currencies` (ISO codes), `?Product $product` | ISO codes | Building the product form's price rows | [Below](#offer-extra-price-currencies) |
| `ap.ecommerceAdminInertia.coupons.usage` | `array $counts` (empty), `Promotion $promotion`, `array $codes` (the codes on the page) | code => count | Presenting a coupon promotion's codes | [Below](#per-code-coupon-usage) |
| `ap.ecommerceAdminInertia.notifications.locales` | `array $locales` | Locale codes | Offering locales to add to a notification template | [Below](#notification-template-locales) |
| `ap.ecommerceAdminInertia.kanban.boardUrl` | `?string $url`, `KanbanBoard $board`, `array $query` | URL, or `null` for no link | Building an "Open board" link | [Below](#kanban-open-board-link) |

### Screen and report names

`{screen}` in the table filters is the screen's key (`ResourceTable::screen()`). Each table filter runs first under the camelCase name and then, when the key has more than one word, again under the kebab-case name, with the value the camelCase subscribers returned:

| Screen | camelCase `{screen}` (runs first) | kebab-case `{screen}` (runs second) |
| --- | --- | --- |
| Orders | `orders` | Same name, runs once |
| Products | `products` | Same name, runs once |
| Reviews | `reviews` | Same name, runs once |
| Tags | `tags` | Same name, runs once |
| Inventory | `inventory` | Same name, runs once |
| Digital files | `digitalFiles` | `digital-files` |
| License keys | `licenseKeys` | `license-keys` |
| Customers | `customers` | Same name, runs once |
| Promotions | `promotions` | Same name, runs once |
| Tax rates | `taxRates` | `tax-rates` |
| Webhook subscriptions | `webhooks` | Same name, runs once |
| Webhook deliveries | `webhookDeliveries` | `webhook-deliveries` |

So the full names include both `ap.ecommerceAdminInertia.table.licenseKeys.columns` and `ap.ecommerceAdminInertia.table.license-keys.columns`. Both forms are supported; subscribe to one of them, not both, or your change is applied twice. Every table filter gets the `ResourceTable` instance as its second argument.

`{report}` is a report key from the engine's `ReportRegistry` in camelCase: `sales`, `topProducts`, `revenueByCategory`, `tax`, `inventory`, `lowStock`, `summary`, or a satellite's own report. Report table filters run only under the camelCase name.

## Client hooks

The React and Vue admins fire these with `@artisanpack-ui/hooks-js`. The names are properties of `HOOKS`, and all start with `CLIENT_HOOK_PREFIX` (`ap.ecommerceAdmin.`).

| Hook | Constant | Type | Arguments | Return | Fired when | Docs |
| --- | --- | --- | --- | --- | --- | --- |
| `ap.ecommerceAdmin.register` | `HOOKS.register` | Action | `registries: EcommerceAdminRegistries` (`orderPanels`, `customerTabs`, `productTypePanels`, `settingsTabs`, `dashboardWidgets`, `tableCells`) | None | Once, before the first admin page renders | [Client hooks](../extending/client-hooks.md) |
| `ap.ecommerceAdmin.pageProps` | `HOOKS.pageProps` | Filter | `props` (the page's props), `pageName: string` (such as `EcommerceAdmin/Orders/Show`) | The props | Before every admin page renders | [Client hooks](../extending/client-hooks.md) |
| `ap.ecommerceAdmin.toast` | `HOOKS.toast` | Filter | `toast: AdminToast` (`title`, `description`, `color`) | The toast, or `null` to drop it | Before each toast is shown | [Toasts](../frontend/toasts.md) |

Register a component under `HOOKS.register` with the same key the server uses: see [Order panels](../extending/order-panels.md), [Product type panels](../extending/product-type-panels.md), [Customer tabs](../extending/customer-tabs.md), [Settings tabs](../extending/settings-tabs.md), [Dashboard widgets](../extending/dashboard-widgets.md) and [Resource tables](../extending/resource-tables.md).

## Hooks from other packages

| Hook | Owner | Type | How the admin uses it |
| --- | --- | --- | --- |
| `ap.ecommerce.abilities.{resource}.{action}` | `artisanpack-ui/ecommerce` | Filter: `bool $allowed`, `Authenticatable $user`, `Request $request`, `mixed $subject`; returns `bool` | Applied through the engine's `EcommerceAuthorizer` every time the admin checks an ability. Subscribe to grant or deny an ability. See [Authorization](../authorization.md). |
| `ap.ecommerce.product.listQuery` | `artisanpack-ui/ecommerce` | Filter: `Builder $query`, `array $filters` (the screen's filter values plus `search`); returns `Builder` | The admin applies it to the Products index query, with the screen's filters and search. A return value that isn't a query builder is ignored. |
| `ap.cmsFramework.admin.menu` | `artisanpack-ui/cms-framework` | Filter: `array $menu`; returns the menu | The admin subscribes and adds its navigation to the CMS admin menu, when cms-framework is installed, the admin routes are on and `admin.auto_register_cms_nav` is true. See [Navigation](../extending/navigation.md). |

The admin doesn't use the `ap.livewireUiComponents.spotlightCommands` filter that ecommerce-admin-livewire applies to its palette. Add palette results with `ap.ecommerceAdminInertia.spotlight.providers` instead.

## Browser events

Livewire's order, customer and product-panel browser events (`ecommerce-admin-order-updated`, `ecommerce-admin-customer-updated`, `ecommerce-admin-product-saved`) have no Inertia counterpart. End a write with a redirect back and the page reloads its props. See [Order panels](../extending/order-panels.md#keeping-the-page-in-step).

## Examples

### Describe a satellite's timeline event

Entries the admin doesn't know show their raw event type and the payload, with personal and secret values hidden, in a "Details" disclosure. Describe yours:

```php
addFilter( 'ap.ecommerceAdminInertia.timeline.entry', function ( array $presented, $row, $subject ): array {
	if ( 'loyalty.points_awarded' !== $row->event_type ) {
		return $presented;
	}

	return [
		'icon'        => 'gift',
		'tone'        => 'success',
		'description' => __( ':points points awarded', [ 'points' => $row->payload['points'] ?? 0 ] ),
		'known'       => true,
	];
} );
```

- `icon` is a design-system (Lucide) icon name. Leave it out to keep the event's own icon.
- `tone` is optional and colors the entry's marker: `success`, `warning`, `error` or `info`. Any other value leaves the marker neutral. Leaving `tone` out keeps the event's own tone, so a filter that only changes a core event's description doesn't change its color. A satellite's event has no tone of its own.
- An entry counts as known when the filter returns a non-empty `description`, or `known: true` with one.

The timeline covers orders, products, customers and promotions.

### Label a status value

```php
addFilter( 'ap.ecommerceAdminInertia.statusBadge', function ( array $presented, string $type, string $value ): array {
	if ( 'fulfillment' === $type && 'awaiting_pickup' === $value ) {
		return [ 'label' => __( 'Awaiting pickup' ), 'color' => 'info' ];
	}

	return $presented;
} );
```

`$type` is `system`, `payment`, `fulfillment`, `review` or `shipment`. Unknown values otherwise show a headline-cased label in the neutral color. `color` is a design-system badge color (`neutral`, `primary`, `secondary`, `accent`, `info`, `success`, `warning` or `error`) or a `#rrggbb` hex color, which draws a neutral badge with that color as its dot. Any other color falls back to `neutral`.

### Add columns to a report

```php
addFilter( 'ap.ecommerceAdminInertia.reports.topProducts.table', function ( array $table, array $result ): array {
	$table['columns'][] = [ 'key' => 'margin', 'label' => __( 'Margin' ), 'type' => 'percent' ];

	foreach ( $table['rows'] as $index => $row ) {
		$table['rows'][ $index ]['margin'] = MarginCalculator::for( $row );
	}

	return $table;
} );
```

Column types are `text`, `int`, `money`, `percent` and `rate`. The same table drives the screen and the CSV export.

### Show a jurisdiction tax breakdown

An order's tax lines come from `meta.tax_breakdown`, the per-rate rows the engine records when the order is placed or edited (the legacy `meta.tax_lines` is still read). Without them there's one line labeled with the engine's `TaxLabel`:

```php
addFilter( 'ap.ecommerceAdminInertia.order.taxBreakdown', function ( array $lines, $order ): array {
	return app( AvalaraTax::class )->linesFor( $order ) ?: $lines;
} );
```

Each line is `[ 'label' => string, 'amount' => int ]` in the order currency's minor units. Lines without both keys are dropped.

### Offer extra price currencies

```php
addFilter( 'ap.ecommerceAdminInertia.currencies', function ( array $currencies, $product ): array {
	return [ ...$currencies, 'CAD', 'AUD' ];
} );
```

The list starts as the engine's enabled currencies plus any the product already has prices in. The base currency always comes first, and values that aren't three upper-case letters are dropped.

### Per-code coupon usage

The engine records usage per promotion, not per code. A satellite that tracks codes can fill the codes list's "Uses" column, which appears only when this filter returns counts:

```php
addFilter( 'ap.ecommerceAdminInertia.coupons.usage', function ( array $counts, $promotion, array $codes ): array {
	return CouponRedemption::query()
		->whereIn( 'code', $codes )
		->selectRaw( 'code, count(*) as uses' )
		->groupBy( 'code' )
		->pluck( 'uses', 'code' )
		->all();
} );
```

Non-numeric counts are dropped.

### Notification template locales

The default list is `en`, `es`, `fr` and `de` (`TemplateEditor::DEFAULT_LOCALES`), plus the engine's default notification locale. Values that don't look like a locale code are dropped, and locales the template already has aren't offered again:

```php
addFilter( 'ap.ecommerceAdminInertia.notifications.locales', fn ( array $locales ): array => [ ...$locales, 'it', 'pt_BR' ] );
```

### Kanban "Open board" link

The link appears on order detail and on the kanban board settings screens when `artisanpack-ui/ecommerce-kanban-inertia` or `artisanpack-ui/ecommerce-kanban-livewire` is installed and active, and on order detail only when the user has `kanbanBoard.view` on the board. Point it somewhere else, or show it for your own board UI:

```php
addFilter( 'ap.ecommerceAdminInertia.kanban.boardUrl', fn ( ?string $url, $board, array $query = [] ): ?string => route( 'my-boards.show', [ $board, ...$query ] ) );
```

`$query` holds extra query parameters for the link. Order detail passes `[ 'card' => $order->id ]`, so the board opens with that order's card focused. It's `[]` for a plain board link. An empty string counts as no link.

`KanbanBoards::boardUrl( $board, array $query = [] )` builds the same link, filter included.
