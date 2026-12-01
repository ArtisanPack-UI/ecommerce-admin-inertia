---
title: PHP API
menu_order: 50
meta_description: Every public registry, base class, contract, trait and support class the Inertia admin offers your app or satellite's PHP code.
---

# PHP API

The PHP classes your app or satellite package can call, implement or extend. Everything sits under the `ArtisanPackUI\EcommerceAdminInertia\` namespace. The guides in [Extending](../extending.md) and [Frontend](../frontend.md) show each one in context; this page is the lookup.

The server half of every extension point lives here. The client half (the React or Vue component you register under the same key) is in [Client hooks](../extending/client-hooks.md) and [TypeScript](typescript.md). The filters and actions the admin fires are in [Hooks](hooks.md).

Every entry is **Since:** 1.0.0. Examples include the `use` statements they need.

- [Registries](#registries): singletons you resolve from the container and register with.
- [Product type panels](#product-type-panels): the base class for a product form panel.
- [Tables](#tables): the base classes, value object, trait and route helper behind every list screen.
- [Entity pickers](#entity-pickers): picker sources and the picker helper.
- [Command palette](#command-palette): Spotlight providers and the palette itself.
- [Support classes](#support-classes): static helpers for routes, navigation, authorization, toasts, shared props, translations and more.
- [Inertia](#inertia): page names, prop presenters and middleware.
- [Service provider](#service-provider): public constants and the satellite descriptor.
- [Testing](#testing): the demo store seeder.
- [Screen helpers](#screen-helpers): the remaining public classes the built-in screens use.

Controllers (`Http\Controllers\*`), form requests (`Http\Requests\*`), most presenters (`Inertia\Presenters\*`), the `RunProductImport` job and the Artisan commands are not meant to be called or extended by apps. The routes the controllers serve are listed in [Routes](routes.md) and the commands in [Commands](commands.md).

## Registries

Each registry is bound as a singleton. Resolve it with `app()` and register from your service provider's `boot()`, or from an `afterResolving()` callback when you'd rather not resolve the registry early:

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;

public function boot(): void
{
	app( OrderPanelRegistry::class )->register( 'loyalty', 'loyalty', 'side', 30 );
}
```

Registering an existing key replaces the earlier registration. A registry entry is the server half only: it names a client component key, and your React or Vue package registers the component under that key in the matching client registry with `HOOKS.register` (see [Client hooks](../extending/client-hooks.md)).

## OrderPanelRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry` holds the panels on the order detail page, each in its `main` or `side` column. The page sends each column's panels as `{ key, component, props }` (typed as `OrderPanel` in `-core`), sorted by position then key. Guide: [Order panels](../extending/order-panels.md).

The package registers `fulfillment`, `refunds` and `edits` in the `main` column at positions 10, 20 and 30 (see [`ORDER_PANELS`](#service-provider-constants)).

| Constant | Value | Meaning |
| --- | --- | --- |
| `COLUMNS` | `[ 'main', 'side' ]` | The columns a panel can sit in |

### `OrderPanelRegistry::register()`

```php
public function register( string $key, string $component, string $column = 'main', int $position = 100, ?callable $props = null ): void
```

Registers a panel, replacing one with the same key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The panel key, unique on the page. |
| `$component` | `string` | The client component key in the `orderPanels` client registry (usually the panel key). |
| `$column` | `string` | `main` (default) or `side`. |
| `$position` | `int` | Sort order; lower first (default `100`). Built-ins use 10, 20 and 30. |
| `$props` | `callable\|null` | `( Order $order, ?Authenticatable $user ): ?array`. Returns the panel's props, or `null` to leave the panel out for that order or user. Without a provider the panel gets `{ orderId }`. |

**Returns:** `void`. Throws `InvalidArgumentException` for an empty key or component, or an unknown column.

**Since:** 1.0.0

```php
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;
use Illuminate\Contracts\Auth\Authenticatable;

app( OrderPanelRegistry::class )->register(
	'loyalty',
	'loyalty',
	'side',
	30,
	static function ( Order $order, ?Authenticatable $user ): ?array {
		if ( ! Authorization::allows( $user, 'order.view', $order ) ) {
			return null;
		}

		return [ 'orderId' => (int) $order->getKey(), 'points' => 120 ];
	},
);
```

### `OrderPanelRegistry::unregister()`

```php
public function unregister( string $key ): void
```

Removes a panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The panel key. |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;

app( OrderPanelRegistry::class )->unregister( 'edits' );
```

### `OrderPanelRegistry::has()`

```php
public function has( string $key ): bool
```

Whether a panel is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The panel key. |

**Returns:** `bool`

**Since:** 1.0.0

### `OrderPanelRegistry::all()`

```php
public function all(): array
```

Every registered panel, keyed by panel key, in registration order.

**Returns:** `array<string, array{key: string, component: string, column: string, position: int, props: Closure|null}>`

**Since:** 1.0.0

### `OrderPanelRegistry::forColumn()`

```php
public function forColumn( string $column ): array
```

The panels in one column, sorted by position and then key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$column` | `string` | `main` or `side`. |

**Returns:** `array<int, array{key: string, component: string, column: string, position: int, props: Closure|null}>`

**Since:** 1.0.0

### `OrderPanelRegistry::present()`

```php
public function present( string $column, Order $order, ?Authenticatable $user ): array
```

One column's panels for an order, with their props, as the order page sends them. A provider that returns `null` leaves its panel out; one that throws is reported and left out, so a broken satellite can't take the page down.

| Parameter | Type | Description |
| --- | --- | --- |
| `$column` | `string` | `main` or `side`. |
| `$order` | `Order` | The order. |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array<int, array{key: string, component: string, props: array<string, mixed>}>`

**Since:** 1.0.0

## CustomerTabRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry` holds the tabs on the customer detail page. Only the open tab is built: the page lists every tab the user may see and sends the open tab's props alone. Guide: [Customer tabs](../extending/customer-tabs.md).

The package registers `orders`, `addresses`, `notifications`, `notes` and `activity` at positions 10 to 50 (see [`CUSTOMER_TABS`](#service-provider-constants)).

### `CustomerTabRegistry::register()`

```php
public function register( string $key, string|Closure $label, string $component, int $position = 100, ?callable $props = null, ?string $ability = null ): void
```

Registers or replaces a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | A unique kebab-case key; also the page's `tab` query value. |
| `$label` | `string\|Closure` | The label, or a closure returning it so it is translated per request. |
| `$component` | `string` | The client component key in the `customerTabs` client registry (usually the tab key). |
| `$position` | `int` | Lower positions come first (default `100`). Built-ins use 10 to 50. |
| `$props` | `callable\|null` | `( Customer $customer, ?Authenticatable $user ): ?array`. Without a provider the tab gets `{ customerId }`. It should authorize what it shows itself. |
| `$ability` | `string\|null` | A `{resource}.{action}` ability the tab needs. Users without it don't see the tab. |

**Returns:** `void`. Throws `InvalidArgumentException` for a key that isn't kebab-case, or an empty component.

**Since:** 1.0.0

```php
use ArtisanPackUI\Ecommerce\Models\Customer;
use ArtisanPackUI\EcommerceAdminInertia\Registries\CustomerTabRegistry;
use Illuminate\Contracts\Auth\Authenticatable;

app( CustomerTabRegistry::class )->register(
	'points',
	fn (): string => __( 'Points' ),
	'loyalty-points',
	props: fn ( Customer $customer, ?Authenticatable $user ): array => [
		'customerId' => (int) $customer->getKey(),
		'balance'    => 0,
	],
	ability: 'customer.view',
);
```

### `CustomerTabRegistry::unregister()`

```php
public function unregister( string $key ): void
```

Removes a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |

**Returns:** `void`

**Since:** 1.0.0

### `CustomerTabRegistry::has()`

```php
public function has( string $key ): bool
```

Whether a tab is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |

**Returns:** `bool`

**Since:** 1.0.0

### `CustomerTabRegistry::all()`

```php
public function all(): array
```

Every tab in display order, with labels resolved.

**Returns:** `array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>`

**Since:** 1.0.0

### `CustomerTabRegistry::visible()`

```php
public function visible( Customer $customer, ?Authenticatable $user ): array
```

The tabs a user may see on a customer's page, as `{ key, label, component }` (typed as `CustomerTab` in `-core`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$customer` | `Customer` | The customer. |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array<int, array{key: string, label: string, component: string}>`

**Since:** 1.0.0

### `CustomerTabRegistry::present()`

```php
public function present( string $key, Customer $customer, ?Authenticatable $user ): ?array
```

One visible tab with its props, as `{ key, component, props }` (typed as `CustomerTabContent` in `-core`). `null` for an unknown or hidden tab. A provider that returns `null`, or throws (the exception is reported), leaves `props` null and the client shows the tab empty.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |
| `$customer` | `Customer` | The customer. |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array{key: string, component: string, props: array<string, mixed>|null}|null`

**Since:** 1.0.0

## SettingsTabRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry` holds custom tabs on the settings screen. Every group in the engine's `SettingsRegistry` already gets a generated form tab, so register here only when a satellite needs its own screen. A key that matches an engine group replaces that group's generated form, and `satellites` replaces the built-in Satellites tab. Guide: [Settings tabs](../extending/settings-tabs.md).

### `SettingsTabRegistry::register()`

```php
public function register( string $key, string|Closure $label, string $component, int $position = 100, ?callable $props = null, ?string $ability = null ): void
```

Registers or replaces a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | Lower-case letters and digits, separated by `-` or `_`; also the URL segment (`/settings/{key}`). |
| `$label` | `string\|Closure` | The label, or a closure returning it so it is translated per request. |
| `$component` | `string` | The client component key in the `settingsTabs` client registry (usually the tab key). |
| `$position` | `int` | Lower positions come first (default `100`). The engine's groups sit at 10 to 100. |
| `$props` | `callable\|null` | `( ?Authenticatable $user ): ?array`. Without a provider the tab gets `{ tab }`. It must authorize what it shows. |
| `$ability` | `string\|null` | A `{resource}.{action}` ability the tab needs besides `settings.view`. Users without it don't see the tab, and its URL answers 404. |

**Returns:** `void`. Throws `InvalidArgumentException` when the key is malformed or the component is blank.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\SettingsTabRegistry;
use Illuminate\Contracts\Auth\Authenticatable;

app( SettingsTabRegistry::class )->register(
	'paypal',
	fn (): string => __( 'PayPal' ),
	'paypal-settings',
	60,
	props: fn ( ?Authenticatable $user ): array => [ 'mode' => 'sandbox' ],
);
```

### `SettingsTabRegistry::unregister()`

```php
public function unregister( string $key ): void
```

Removes a tab.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |

**Returns:** `void`

**Since:** 1.0.0

### `SettingsTabRegistry::has()`

```php
public function has( string $key ): bool
```

Whether a tab is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |

**Returns:** `bool`

**Since:** 1.0.0

### `SettingsTabRegistry::get()`

```php
public function get( string $key ): ?array
```

One tab, with its label resolved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |

**Returns:** `array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}|null`

**Since:** 1.0.0

### `SettingsTabRegistry::all()`

```php
public function all(): array
```

Every tab in display order, with labels resolved.

**Returns:** `array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>`

**Since:** 1.0.0

### `SettingsTabRegistry::visible()`

```php
public function visible( ?Authenticatable $user ): array
```

The tabs a user may see, in display order.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array<int, array{key: string, label: string, component: string, position: int, props: Closure|null, ability: string|null}>`

**Since:** 1.0.0

### `SettingsTabRegistry::present()`

```php
public function present( string $key, ?Authenticatable $user ): ?array
```

One visible tab with its props, as `{ key, component, props }` (typed as `SettingsTabContent` in `-core`). `null` for an unknown or hidden tab. A provider that returns `null`, or throws (the exception is reported), leaves `props` null.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The tab key. |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array{key: string, component: string, props: array<string, mixed>|null}|null`

**Since:** 1.0.0

## ProductTypePanelRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry` maps a product type to the [`ProductTypePanel`](#producttypepanel) subclass that is the server half of its panel, and to a client component key in the `productTypePanels` client registry. The key defaults to the type; types that share a panel share a key (`grouped` and `bundled` both use `children`). A registered type without a panel class shows no panel tab; an unregistered type shows a notice that it has no settings panel here. Guide: [Product type panels](../extending/product-type-panels.md).

The package registers `simple` (no panel), `variable`, `digital`, `grouped` and `bundled` (see [`PRODUCT_TYPE_PANELS`](#service-provider-constants)).

### `ProductTypePanelRegistry::register()`

```php
public function register( string $typeKey, ?string $panelClass, ?string $component = null ): void
```

Registers a type's panel, replacing an earlier one.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |
| `$panelClass` | `class-string<ProductTypePanel>\|null` | The panel class, or `null` for a type with no panel. |
| `$component` | `string\|null` | The client component key; defaults to the type. |

**Returns:** `void`. Throws `InvalidArgumentException` when the type is empty or the class doesn't extend `ProductTypePanel`.

**Since:** 1.0.0

```php
use App\Products\SubscriptionPanel;
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;

public function register(): void
{
	$this->app->afterResolving( ProductTypePanelRegistry::class, static function ( ProductTypePanelRegistry $panels ): void {
		$panels->register( 'subscription', SubscriptionPanel::class );
	} );
}
```

### `ProductTypePanelRegistry::forget()`

```php
public function forget( string $typeKey ): void
```

Removes a type's registration, so the form shows its "no settings panel" notice.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |

**Returns:** `void`

**Since:** 1.0.0

### `ProductTypePanelRegistry::has()`

```php
public function has( string $typeKey ): bool
```

Whether a type is registered, with or without a panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |

**Returns:** `bool`

**Since:** 1.0.0

### `ProductTypePanelRegistry::panelClass()`

```php
public function panelClass( string $typeKey ): ?string
```

A type's panel class.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |

**Returns:** `class-string<ProductTypePanel>|null`

**Since:** 1.0.0

### `ProductTypePanelRegistry::component()`

```php
public function component( string $typeKey ): ?string
```

A type's client component key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |

**Returns:** `string|null`

**Since:** 1.0.0

### `ProductTypePanelRegistry::all()`

```php
public function all(): array
```

Every registration, keyed by type.

**Returns:** `array<string, array{class: class-string<ProductTypePanel>|null, component: string|null}>`

**Since:** 1.0.0

### `ProductTypePanelRegistry::present()`

```php
public function present( string $typeKey, ?Product $product, ?Authenticatable $user ): ?array
```

A type's panel for the product form (typed as `ProductTypePanelProps` in `-core`): its component, tab label, initial state and props, or `null` when the type has no panel.

| Parameter | Type | Description |
| --- | --- | --- |
| `$typeKey` | `string` | The product type key. |
| `$product` | `Product\|null` | The product, or `null` when creating. |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array{type: string, component: string, label: string, state: array<string, mixed>, props: array<string, mixed>}|null`

**Since:** 1.0.0

## PickerSourceRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry` maps a picker type to its [`PickerSource`](#pickersource). The package registers `product`, `variant`, `customer`, `category` and `tag`. Guide: [Pickers](../extending/pickers.md).

### `PickerSourceRegistry::register()`

```php
public function register( string $type, PickerSource $source ): void
```

Registers or replaces a source.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The picker type, such as `subscription-plan`. |
| `$source` | `PickerSource` | The source. |

**Returns:** `void`

**Since:** 1.0.0

```php
use App\Pickers\PlanPickerSource;
use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;

app( PickerSourceRegistry::class )->register( 'plan', new PlanPickerSource() );
```

### `PickerSourceRegistry::has()`

```php
public function has( string $type ): bool
```

Whether a type is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The picker type. |

**Returns:** `bool`

**Since:** 1.0.0

### `PickerSourceRegistry::get()`

```php
public function get( string $type ): ?PickerSource
```

The source for a type.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The picker type. |

**Returns:** `PickerSource|null`

**Since:** 1.0.0

### `PickerSourceRegistry::all()`

```php
public function all(): array
```

Every registered source.

**Returns:** `array<string, PickerSource>`

**Since:** 1.0.0

## ConfigFormRegistry

`ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry` holds field schemas for the free-form `config` JSON of engine registry entries: promotion conditions and actions, shipping method types, kanban triggers and kanban card widgets. A schema per `{registry}:{key}` lets the admin render a form for the entry (see [`ConfigForms`](#configforms)). When the engine entry declares its own schema (it implements the engine's `DescribesConfig`), that wins and is adapted to this shape; a key with no schema at all falls back to a JSON editor. Guide: [Config forms](../extending/config-forms.md).

A field is `name`, `type`, `label`, and optionally `hint`, `rules` (extra Laravel rules), `options` (for `select` and `multiselect`), `default`, `multiple` (for `product`, `category` and `product-tag`, default `true`), `source` (for `product` fields: `product` or `variant`) and `fields` (the columns of a `repeater`). A rule may name a sibling field as `@name`, as in `required_without:@amount`. A schema may be a closure, resolved on use, so labels and options follow the current locale.

| Constant | Value | Meaning |
| --- | --- | --- |
| `TYPES` | `text`, `textarea`, `number`, `money`, `percent`, `boolean`, `select`, `multiselect`, `product`, `category`, `tag`, `product-tag`, `date`, `daterange`, `weekday`, `template`, `json`, `repeater` | The field types a schema may use. `tag` is a free-form list of strings, `product-tag` picks product tags by id, `json` is any JSON value edited as text, and `repeater` is a list of rows of other fields. |
| `REGISTRIES` | `promotion-condition`, `promotion-action`, `shipping-method`, `kanban-trigger`, `kanban-widget` | The registry names, each mapped to the engine registry class behind it (`PromotionConditionRegistry`, `PromotionActionRegistry`, `ShippingMethodTypeRegistry`, `KanbanAutomationRegistry`, `KanbanCardWidgetRegistry`). |
| `MAX_ROWS` | `50` | The most rows a repeater accepts |

### `ConfigFormRegistry::register()`

```php
public function register( string $registry, string $key, array|Closure $schema ): void
```

Registers or replaces the schema for a registry entry. An array schema is checked now; a closure is checked when it is resolved.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name, such as `promotion-action`. |
| `$key` | `string` | The entry key, such as `percent-off-cart`. |
| `$schema` | `array\|Closure` | The fields, or a closure returning them. |

**Returns:** `void`. Throws `InvalidArgumentException` when the schema is malformed.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;

app( ConfigFormRegistry::class )->register( 'promotion-action', 'my-action', fn (): array => [
	[ 'name' => 'amount', 'type' => 'money', 'label' => __( 'Amount' ), 'rules' => [ 'required' ] ],
] );
```

### `ConfigFormRegistry::refine()`

```php
public function refine( string $registry, string $key, array $rules ): void
```

Adds rules to fields of an entry's schema, whether the schema is registered here or declared by the engine. Use it for checks the engine schema can't express, such as cross-field rules.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |
| `$rules` | `array<string, array<int, mixed>>` | Rules keyed by field path; `tiers.percent` is the `percent` column of the `tiers` repeater. |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ConfigFormRegistry;

app( ConfigFormRegistry::class )->refine( 'promotion-action', 'tiered-discount', [
	'tiers.percent' => [ 'required_without:@amount' ],
] );
```

### `ConfigFormRegistry::has()`

```php
public function has( string $registry, string $key ): bool
```

Whether the entry has a schema, registered here or declared by the engine.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |

**Returns:** `bool`

**Since:** 1.0.0

### `ConfigFormRegistry::schema()`

```php
public function schema( string $registry, string $key ): ?array
```

The normalized schema, or `null` when the entry has none.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |

**Returns:** `array<int, array<string, mixed>>|null`

**Since:** 1.0.0

### `ConfigFormRegistry::keys()`

```php
public function keys(): array
```

The registered `{registry}:{key}` names.

**Returns:** `array<int, string>`

**Since:** 1.0.0

### `ConfigFormRegistry::rules()`

```php
public function rules( string $registry, string $key, string $prefix ): array
```

Validation rules for a config held at `$prefix`. With a schema, one rule set per field (and per repeater cell); without one, the value at `$prefix` must be a JSON object string.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |
| `$prefix` | `string` | The property path, such as `config`. |

**Returns:** `array<string, array<int, mixed>>`

**Since:** 1.0.0

### `ConfigFormRegistry::attributes()`

```php
public function attributes( string $registry, string $key, string $prefix ): array
```

Human-readable attribute names for validation messages.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |
| `$prefix` | `string` | The property path. |

**Returns:** `array<string, string>`

**Since:** 1.0.0

### `ConfigFormRegistry::defaults()`

```php
public function defaults( string $registry, string $key ): array
```

The starting config: each field's default, or an empty value of its type.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ConfigFormRegistry::formValues()`

```php
public function formValues( string $registry, string $key, array $config ): array
```

A stored config as form state: the defaults, overlaid with the stored values, with `json` fields encoded as text for their editor.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |
| `$config` | `array<string, mixed>` | The stored config. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ConfigFormRegistry::validateDeclared()`

```php
public function validateDeclared( string $registry, string $key, array $config, string $prefix ): void
```

Checks a cast config against the schema the engine entry declares, with the engine's own `ConfigSchema::validate()`. The admin writes promotion, shipping and kanban rows directly, so this is the engine-side check they would otherwise skip. Does nothing when the entry declares no schema.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name. |
| `$key` | `string` | The entry key. |
| `$config` | `array<string, mixed>` | The cast config. |
| `$prefix` | `string` | The property path, such as `config`; errors are keyed under it. |

**Returns:** `void`. Throws `ValidationException` when the engine rejects the config.

**Since:** 1.0.0

### `ConfigFormRegistry::emptyRow()`

```php
public static function emptyRow( array $field ): array
```

An empty repeater row for a field.

| Parameter | Type | Description |
| --- | --- | --- |
| `$field` | `array<string, mixed>` | The repeater field. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ConfigFormRegistry::cast()`

```php
public static function cast( array $schema, array $config ): array
```

A validated config, ready to store: keys outside the schema and empty values dropped, the rest cast to their field types.

| Parameter | Type | Description |
| --- | --- | --- |
| `$schema` | `array<int, array<string, mixed>>` | The normalized schema. |
| `$config` | `array<string, mixed>` | The validated input. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ConfigFormRegistry::normalize()`

```php
public static function normalize( array $schema, bool $nested = false ): array
```

Checks a raw schema and fills in each field's defaults.

| Parameter | Type | Description |
| --- | --- | --- |
| `$schema` | `array<int, mixed>` | The raw fields. |
| `$nested` | `bool` | Whether these are repeater columns. |

**Returns:** `array<int, array{name: string, type: string, label: string, hint: string|null, rules: array<int, mixed>, options: array<int, array{id: string, name: string}>, default: mixed, multiple: bool, source: string, fields: array<int, array<string, mixed>>}>`. Throws `InvalidArgumentException` when a field is malformed.

**Since:** 1.0.0

## Product type panels

A product type panel has a server half (a [`ProductTypePanel`](#producttypepanel) subclass registered with [`ProductTypePanelRegistry`](#producttypepanelregistry)) and a client half (a component in the `productTypePanels` client registry). Guide: [Product type panels](../extending/product-type-panels.md).

## ProductTypePanel

`ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel` is the abstract base class for a panel's server half. Every method is static.

The panel's state lives on the client, inside the product form: the page sends `initialState()` as the form's `panelState`, the client component edits it, and the form posts it back with the product. The product save validates it with `rules()` (errors come back under `panelState.*`) and, inside the save's transaction, writes it with `save()`. A `ProductWriteException` thrown from `save()` rolls the whole product back, with its fields reported under `panelState.*`.

### `ProductTypePanel::initialState()`

```php
abstract public static function initialState( ?Product $product ): array
```

The panel state for a product, or for a new product.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product\|null` | The product, or `null` when creating. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ProductTypePanel::rules()`

```php
abstract public static function rules( array $state, ?Product $product ): array
```

Validation rules for the panel state, with keys relative to the state.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | The submitted state. |
| `$product` | `Product\|null` | The product, or `null` when creating. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ProductTypePanel::save()`

```php
abstract public static function save( Product $product, array $state ): void
```

Writes the panel state after the product itself is saved, inside the same transaction.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product` | The saved product. |
| `$state` | `array<string, mixed>` | The validated state. |

**Returns:** `void`

**Since:** 1.0.0

### `ProductTypePanel::validationAttributes()`

```php
public static function validationAttributes(): array
```

Validation attribute names for the panel's fields. Defaults to none.

**Returns:** `array<string, string>`

**Since:** 1.0.0

### `ProductTypePanel::label()`

```php
public static function label(): string
```

The panel's tab label. Defaults to "Type settings".

**Returns:** `string`

**Since:** 1.0.0

### `ProductTypePanel::loadedStock()`

```php
public static function loadedStock( array $state ): array
```

For a panel that keeps stock of its own (variants): each saved row's stock the page opened with, by id. The product form's stock token is signed over these, so a client can't choose the quantity a stock change is measured from. Defaults to none.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | The panel state. |

**Returns:** `array<int, int>`

**Since:** 1.0.0

### `ProductTypePanel::changesStock()`

```php
public static function changesStock( array $state ): bool
```

Whether the submitted state changes stock the panel keeps. A save that does spends the product form's stock token. Defaults to `false`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `array<string, mixed>` | The submitted state. |

**Returns:** `bool`

**Since:** 1.0.0

### `ProductTypePanel::props()`

```php
public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
```

Extra props the client component needs to draw the panel, such as options, previews and limits. Defaults to none.

| Parameter | Type | Description |
| --- | --- | --- |
| `$product` | `Product\|null` | The product, or `null` when creating. |
| `$user` | `Authenticatable\|null` | The current user. |
| `$state` | `array<string, mixed>` | The panel state the page sends. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

```php
use App\Models\SubscriptionPlan;
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;

class SubscriptionPanel extends ProductTypePanel
{
	public static function label(): string
	{
		return __( 'Subscription' );
	}

	public static function initialState( ?Product $product ): array
	{
		$interval = null === $product
			? null
			: SubscriptionPlan::query()->where( 'product_id', $product->getKey() )->value( 'interval' );

		return [ 'interval' => $interval ?? 'month' ];
	}

	public static function rules( array $state, ?Product $product ): array
	{
		return [ 'interval' => [ 'required', 'in:week,month,year' ] ];
	}

	public static function save( Product $product, array $state ): void
	{
		SubscriptionPlan::query()->updateOrCreate(
			[ 'product_id' => $product->getKey() ],
			[ 'interval' => $state['interval'] ],
		);
	}
}
```

## Built-in panels

The package's own panels extend `ProductTypePanel` and can be extended in turn. Each implements every base method; the extra public members are listed.

| Class | Types | Client key | Extra public members |
| --- | --- | --- | --- |
| `Products\Panels\VariablePanel` | `variable` | `variable` | `CONFIRM_ABOVE = 50` (ask before generating more variants than this), `MAX_VARIANTS` (the engine's `ProductService::MAX_GENERATED_VARIANTS`) |
| `Products\Panels\DigitalPanel` | `digital` | `digital` | None |
| `Products\Panels\ChildrenPanel` | `grouped`, `bundled` | `children` | `MAX_CHILDREN = 100`; `variantOptions( array $productIds ): array`, each product's variants as options |

## Tables

Every list screen is a [`ResourceTable`](#resourcetable) subclass over a [`ResourceQuery`](#resourcequery). The screen's controller renders the table's props, and the [`HandlesResourceTable`](#handlesresourcetable) trait plus [`ResourceTableRoutes`](#resourcetableroutes) add its bulk-action and export routes. Columns, filters and bulk actions pass through the `ap.ecommerceAdminInertia.table.{screen}.columns`, `.filters` and `.bulkActions` filters (see [Hooks](hooks.md)). Guide: [Resource tables](../extending/resource-tables.md).

## ResourceTable

`ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTable` is the abstract table behind an index screen: search, filters, sorting, paging, selection, bulk actions and CSV export. The client keeps the selection and the server trusts none of it: selected keys are capped, "every matching row" re-runs the filters the client sends, unknown filters, sorts and page sizes fall back to the defaults, each bulk action re-checks its ability, and an action with a confirmation needs the one-shot token its props carry.

| Constant | Value | Meaning |
| --- | --- | --- |
| `EXPORT_ACTION` | `export` | The key of the built-in "Export selection" bulk action |
| `TRUNCATED_HEADER` | `X-Ecommerce-Admin-Export-Limit` | The response header an export that hit `tables.export_max_rows` carries, holding the number of rows in it |
| `FILTER_TYPES` | `[ 'select', 'multiselect', 'text', 'boolean', 'date-range', 'number-range' ]` | The filter types a filter definition may use |

### Methods to implement

A subclass implements these.

#### `ResourceTable::screen()`

```php
abstract public function screen(): string
```

The screen key, such as `orders` or `digital-files`. It names the table's filters and its action-token context.

**Returns:** `string`

**Since:** 1.0.0

#### `ResourceTable::query()`

```php
abstract protected function query(): ResourceQuery
```

The screen's query.

**Returns:** `ResourceQuery`

**Since:** 1.0.0

#### `ResourceTable::ability()`

```php
abstract protected function ability(): string
```

The engine ability (`{resource}.{action}`) that opens the table.

**Returns:** `string`

**Since:** 1.0.0

#### `ResourceTable::columns()`

```php
abstract protected function columns(): array
```

The columns: `{ key, label, sortable?, class?, numeric?, component?, value?(Model): mixed, export?(Model): mixed, exportable?, listed?, labelHidden? }`. `component` names the client cell renderer (a key of the `tableCells` client registry), and its `value` may then be an array of props. Without one the cell is text.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::caption()`

```php
abstract protected function caption(): string
```

The table's accessible caption.

**Returns:** `string`

**Since:** 1.0.0

### Methods to override

These have defaults a subclass may override.

#### `ResourceTable::filters()`

```php
protected function filters(): array
```

The filters: `{ key, label, type, options?, apply?(Builder, mixed): void }`, with `type` one of `FILTER_TYPES`. `apply` is for filters the query class doesn't know, such as a satellite's. Defaults to none.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::bulkActions()`

```php
protected function bulkActions(): array
```

The bulk actions: `{ key, label, icon?, ability?, confirm?, download?, handler(Builder $selection, ResourceTable $table): string|Response|null }`. A string result is shown as a success toast; a response (a download) is returned as it is. `confirm` is the question asked first, and an action with one needs its token. Defaults to none.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::routeBase()`

```php
protected function routeBase(): ?string
```

The route-name base of the screen's bulk and export routes, such as `orders` for `orders.bulk` and `orders.export`, or `null` for none. Defaults to `null`.

**Returns:** `string|null`

**Since:** 1.0.0

#### `ResourceTable::rowLabel()`

```php
protected function rowLabel( Model $row ): string
```

The name a row's checkbox reads ("Select :row"). Defaults to the row's key.

| Parameter | Type | Description |
| --- | --- | --- |
| `$row` | `Model` | The row. |

**Returns:** `string`

**Since:** 1.0.0

#### `ResourceTable::rowData()`

```php
protected function rowData( Model $row ): array
```

Extra data sent with each row, such as its `url`. Defaults to none.

| Parameter | Type | Description |
| --- | --- | --- |
| `$row` | `Model` | The row. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

#### `ResourceTable::bulkActionTokenSubject()`

```php
protected function bulkActionTokenSubject( string $key ): mixed
```

The subject a bulk action's token is scoped to, such as the parent record of a table nested in a detail page. Defaults to `null`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The action key. |

**Returns:** `mixed`

**Since:** 1.0.0

### Protected helpers

| Method | Description |
| --- | --- |
| `user(): ?Authenticatable` | The signed-in user. |
| `exportBulkAction(): array` | The built-in "Export selection" bulk action, to include in `bulkActions()`. |
| `paginate( TableState $state ): LengthAwarePaginator` | The rows on the requested page. |
| `presentRow( Model $row, array $columns ): array` | One row of the table prop. |
| `cellValue( Model $row, array $column ): mixed` | A cell's value: its `value` callback's result (or the attribute), with dates localized and text cast to strings. An array is kept for a column's cell component. |
| `applyTableFilter( string $part, array $value ): array` | Applies the `ap.ecommerceAdminInertia.table.{screen}.{part}` filter, `$part` being `columns`, `filters` or `bulkActions`. |
| `static deny(): never` | Refuses the request with a 403. |

### Public methods

#### `ResourceTable::authorize()`

```php
public function authorize(): void
```

Refuses (403) a user without the table's ability.

**Returns:** `void`

**Since:** 1.0.0

#### `ResourceTable::tokenContext()`

```php
public function tokenContext(): string
```

The context the table's action tokens are scoped to: `table.{screen}`.

**Returns:** `string`

**Since:** 1.0.0

#### `ResourceTable::props()`

```php
public function props( TableState $state ): array
```

The table prop the screen's page renders (typed as `ResourceTableProps` in `-core`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The requested state. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

#### `ResourceTable::filteredQuery()`

```php
public function filteredQuery( TableState $state ): Builder
```

The query for the state's search, filters and sort.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The state. |

**Returns:** `Builder`

**Since:** 1.0.0

#### `ResourceTable::selectionQuery()`

```php
public function selectionQuery( TableState $state, array $selected, bool $allMatching ): Builder
```

The rows a bulk action acts on: the selected keys, or every row matching the state when `$allMatching`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The state. |
| `$selected` | `array<int, mixed>` | The selected keys the client sent. |
| `$allMatching` | `bool` | Whether every matching row is selected. |

**Returns:** `Builder`

**Since:** 1.0.0

#### `ResourceTable::runBulkAction()`

```php
public function runBulkAction( string $key, TableState $state, array $selected, bool $allMatching, ?string $token = null ): ?Response
```

Runs a bulk action on the selection. Refuses (403) an unknown action or one the user may not run, warns when nothing is selected, and runs an action that asks for confirmation only with its unspent token (see [`ActionGuard`](#actionguard)).

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The action key. |
| `$state` | `TableState` | The state the selection was made in. |
| `$selected` | `array<int, mixed>` | The selected keys. |
| `$allMatching` | `bool` | Whether every matching row is selected. |
| `$token` | `string\|null` | The action token, for an action that confirms. |

**Returns:** `Response|null`, a download, or `null` when the outcome is a toast.

**Since:** 1.0.0

#### `ResourceTable::export()`

```php
public function export( Builder $query ): Response
```

The CSV export of a query's rows, capped at `tables.export_max_rows`. An export that was cut short carries the `TRUNCATED_HEADER` header.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder` | The rows: the filtered table or a selection. |

**Returns:** `Response`

**Since:** 1.0.0

#### `ResourceTable::columnDefinitions()`

```php
public function columnDefinitions(): array
```

The column definitions, normalized, after the columns filter.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::filterDefinitions()`

```php
public function filterDefinitions(): array
```

The filter definitions, normalized, after the filters filter.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::bulkActionDefinitions()`

```php
public function bulkActionDefinitions(): array
```

The bulk action definitions, normalized, after the bulkActions filter.

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::visibleBulkActions()`

```php
public function visibleBulkActions(): array
```

The bulk actions the user may run.

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

#### `ResourceTable::normalizedFilters()`

```php
public function normalizedFilters( TableState $state ): array
```

The valid, non-empty filter values of a state.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The state. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

#### `ResourceTable::currentSort()`

```php
public function currentSort( TableState $state ): array
```

The sort to apply: the requested one when the query supports it, else the query's default.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The state. |

**Returns:** `array{0: string, 1: string}`, the sort key and direction.

**Since:** 1.0.0

#### `ResourceTable::perPageValues()`

```php
public function perPageValues(): array
```

The page sizes a user may pick (`tables.per_page_values`).

**Returns:** `array<int, int>`

**Since:** 1.0.0

#### `ResourceTable::perPageValue()`

```php
public function perPageValue( TableState $state ): int
```

The page size to use: the requested one when allowed, else `tables.per_page`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$state` | `TableState` | The state. |

**Returns:** `int`

**Since:** 1.0.0

#### `ResourceTable::normalizedSelection()`

```php
public function normalizedSelection( array $selected ): array
```

The selected keys: positive integers, unique, at most `maxSelection()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$selected` | `array<int, mixed>` | The keys the client sent. |

**Returns:** `array<int, int>`

**Since:** 1.0.0

#### `ResourceTable::maxSelection()`

```php
public function maxSelection(): int
```

How many rows can be selected one by one: `tables.max_selection`, or the largest page size times 50.

**Returns:** `int`

**Since:** 1.0.0

#### `ResourceTable::withDeniedNote()`

```php
public static function withDeniedNote( string $message, int $denied ): string
```

Appends ":count rows skipped because you may not change them." to a bulk action's message.

| Parameter | Type | Description |
| --- | --- | --- |
| `$message` | `string` | The message. |
| `$denied` | `int` | How many rows were skipped. |

**Returns:** `string`

**Since:** 1.0.0

## TableState

`ArtisanPackUI\EcommerceAdminInertia\Tables\TableState` is a final value object holding what a list screen shows: its search, filters, sort and page size. It is read from the query-string names ecommerce-admin-livewire uses (`q`, `filters[...]`, `sort`, `dir`, `per_page`, `page`), so a URL of either admin opens the same view. Its values are raw; `ResourceTable` validates them.

The constructor's parameters are public read-only properties: `$search`, `$filters`, `$sort`, `$direction`, `$perPage` and `$page`.

### `TableState::__construct()`

```php
public function __construct( string $search = '', array $filters = [], string $sort = '', string $direction = '', mixed $perPage = null, int $page = 1 )
```

Creates the state.

| Parameter | Type | Description |
| --- | --- | --- |
| `$search` | `string` | The search text (`q`). |
| `$filters` | `array<string, mixed>` | The raw filter values (`filters`). |
| `$sort` | `string` | The sort column (`sort`). |
| `$direction` | `string` | `asc` or `desc` (`dir`). |
| `$perPage` | `mixed` | The requested page size (`per_page`). |
| `$page` | `int` | The page (`page`). |

**Since:** 1.0.0

### `TableState::fromRequest()`

```php
public static function fromRequest( Request $request ): self
```

Reads the state from a request's query string and body. Bulk actions and exports send the same keys, so "every matching row" means the rows the user was looking at.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `TableState`

**Since:** 1.0.0

## ResourceTableRoutes

`ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes` registers a list screen's bulk-action and export routes.

### `ResourceTableRoutes::register()`

```php
public static function register( string $base, string $controller ): void
```

Registers `POST {base}/bulk` (named `{base}.bulk`, to the controller's `bulk()`) and `GET {base}/export` (named `{base}.export`, to `export()`). Call it inside the admin route group, next to the screen's index route, so the names get the admin's prefix. The table's `routeBase()` returns the same base, so the table prop carries both URLs.

| Parameter | Type | Description |
| --- | --- | --- |
| `$base` | `string` | The URI and route-name base, such as `orders` or `digital-files`. |
| `$controller` | `class-string` | A controller using [`HandlesResourceTable`](#handlesresourcetable). |

**Returns:** `void`

**Since:** 1.0.0

```php
use App\Http\Controllers\Admin\PlansController;
use ArtisanPackUI\EcommerceAdminInertia\Tables\ResourceTableRoutes;

ResourceTableRoutes::register( 'plans', PlansController::class );
```

## HandlesResourceTable

`ArtisanPackUI\EcommerceAdminInertia\Http\Controllers\Concerns\HandlesResourceTable` is a trait for a list screen's controller that adds the bulk-action and export actions.

### `HandlesResourceTable::resourceTable()`

```php
abstract protected function resourceTable( Request $request ): ResourceTable
```

The screen's table. Your controller implements it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `ResourceTable`

**Since:** 1.0.0

### `HandlesResourceTable::bulk()`

```php
public function bulk( BulkActionRequest $request ): Response
```

Runs a bulk action on the selected (or every matching) row. A toast outcome redirects back with a 303; a download (the "Export selection" action) is returned as the response, so the client posts that one outside Inertia.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `BulkActionRequest` | The request: the table state plus `action`, `selected`, `all_matching` and `token`. |

**Returns:** `Response`

**Since:** 1.0.0

### `HandlesResourceTable::export()`

```php
public function export( Request $request ): Response
```

Authorizes the table and downloads the filtered table as CSV.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `Response`

**Since:** 1.0.0

## ResourceQuery

`ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery` is the abstract query behind an index screen: search, filters and sort, testable without rendering anything. `build()` trusts nothing: unknown filters and sorts are ignored, and the search is trimmed and capped.

| Constant | Value | Meaning |
| --- | --- | --- |
| `MAX_SEARCH_LENGTH` | `200` | The longest search term applied |

### Methods to implement

#### `ResourceQuery::sorts()`

```php
abstract public function sorts(): array
```

The columns this query can sort by: key => column, or a callback that applies the order for a direction.

**Returns:** `array<string, Closure(Builder, string): void|string>`

**Since:** 1.0.0

#### `ResourceQuery::defaultSort()`

```php
abstract public function defaultSort(): array
```

The sort used when none (or an unknown one) is requested.

**Returns:** `array{0: string, 1: string}`, the sort key and direction.

**Since:** 1.0.0

#### `ResourceQuery::baseQuery()`

```php
abstract protected function baseQuery(): Builder
```

The query with its eager loads and scoping, before search and filters.

**Returns:** `Builder`

**Since:** 1.0.0

#### `ResourceQuery::applySearch()`

```php
abstract protected function applySearch( Builder $query, string $search ): void
```

Applies the search term.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder` | The query. |
| `$search` | `string` | The trimmed, non-empty term. |

**Returns:** `void`

**Since:** 1.0.0

#### `ResourceQuery::filters()`

```php
abstract protected function filters(): array
```

The filters this query understands: key => callback applying a non-empty value.

**Returns:** `array<string, Closure(Builder, mixed): void>`

**Since:** 1.0.0

### Protected helpers

| Method | Description |
| --- | --- |
| `applySort( Builder $query, string $sort, string $direction ): void` | Applies the requested sort, or the default, then the primary key so pagination is stable. |
| `static date( mixed $value ): ?Carbon` | A `Y-m-d` date in the store's time zone, or `null` when the value isn't a real calendar date. |
| `static dayStart( mixed $value ): ?Carbon` | The start of a store-time-zone day, in the app time zone (the one timestamps are stored in). |
| `static dayEnd( mixed $value ): ?Carbon` | The end of a store-time-zone day, in the app time zone. |
| `static minorBound( mixed $major, int $subunit, bool $roundUp ): ?int` | An amount bound in a currency's minor units, rounded inward (a minimum up, a maximum down). Anything that isn't a plain decimal is ignored. |

### `ResourceQuery::withFilters()`

```php
public function withFilters( array $filters ): static
```

Adds filters that are not part of the query class, such as those a satellite registers through the table's filters filter. A key the class already handles is ignored.

| Parameter | Type | Description |
| --- | --- | --- |
| `$filters` | `array<string, callable(Builder, mixed): void>` | The callbacks. |

**Returns:** `static`

**Since:** 1.0.0

### `ResourceQuery::build()`

```php
public function build( string $search = '', array $filters = [], string $sort = '', string $direction = '' ): Builder
```

The query for a search, a set of filter values and a sort.

| Parameter | Type | Description |
| --- | --- | --- |
| `$search` | `string` | The search term. |
| `$filters` | `array<string, mixed>` | Filter values keyed by filter key; empty values are skipped. |
| `$sort` | `string` | The sort key. |
| `$direction` | `string` | `asc` or `desc`. |

**Returns:** `Builder`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Queries\OrdersQuery;

$orders = ( new OrdersQuery() )->build( 'A1B2', [ 'payment_status' => 'paid' ], 'placed', 'desc' )->get();
```

### `ResourceQuery::canSortBy()`

```php
public function canSortBy( string $sort ): bool
```

Whether a sort key is supported.

| Parameter | Type | Description |
| --- | --- | --- |
| `$sort` | `string` | The sort key. |

**Returns:** `bool`

**Since:** 1.0.0

### `ResourceQuery::isEmptyValue()`

```php
public static function isEmptyValue( mixed $value ): bool
```

Whether a filter value counts as "not set": `null`, blank strings, empty arrays, and arrays whose values are all empty (a date range with neither end).

| Parameter | Type | Description |
| --- | --- | --- |
| `$value` | `mixed` | The value. |

**Returns:** `bool`

**Since:** 1.0.0

### `ResourceQuery::orWhereContains()`

```php
public static function orWhereContains( Builder $query, string $column, string $term ): void
```

Adds an `OR column contains term` clause: case-insensitive, with the term's `%`, `_` and `\` matched literally on every driver.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder` | The query, usually a nested `where` group. |
| `$column` | `string` | The column, qualified when the query joins. |
| `$term` | `string` | The raw term. |

**Returns:** `void`

**Since:** 1.0.0

### `ResourceQuery::column()`

```php
public static function column( string $modelClass, string $column ): string
```

A column qualified with its model's table. Queries never hard-code table names, because the engine prefixes them.

| Parameter | Type | Description |
| --- | --- | --- |
| `$modelClass` | `class-string<Model>` | The model. |
| `$column` | `string` | The column, or `*`. |

**Returns:** `string`

**Since:** 1.0.0

### `ResourceQuery::raw()`

```php
public static function raw( Builder $query, string $modelClass, string $column ): string
```

`column()`, wrapped by the query's grammar for raw SQL.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder` | The query whose grammar wraps the identifier. |
| `$modelClass` | `class-string<Model>` | The model. |
| `$column` | `string` | The column. |

**Returns:** `string`

**Since:** 1.0.0

## Built-in tables and queries

Each built-in list screen has a table under `Tables\` and a query under `Queries\`. None is final, so a satellite can extend one. The extra public methods on the tables are the screens' bulk-action handlers and helpers, called by their own handlers and controllers.

| Table | Screen | Ability | Query | Extra public members |
| --- | --- | --- | --- | --- |
| `OrdersTable` | `orders` | `order.viewAny` | `OrdersQuery` | `__construct( ?int $highlightAfterId = null, ?int $highlightUpToId = null )`, `CHANGE_SUBSTATUS`, `matchingBetween( TableState $state, int $after, int $upTo ): int`, `bulkSubstatusProps( TableState $state ): array`, `changeSubstatus( Builder $selection ): ?string` |
| `ProductsTable` | `products` | `product.viewAny` | `ProductsQuery` | `INLINE_BULK_ACTIONS`, `EXPORT_CATALOG`, `bulkOptionsProps(): array`, `catalogDownload( Builder $products ): Response`, `setStatus( Builder $selection, string $status ): string`, `setFeatured( Builder $selection, bool $featured ): string`, `deleteSelection( Builder $selection ): string`, `changeCategory( Builder $selection, string $mode ): string`, `changeTag( Builder $selection, string $mode ): string` |
| `CustomersTable` | `customers` | `customer.viewAny` | `CustomersQuery` | None |
| `PromotionsTable` | `promotions` | `promotion.viewAny` | `PromotionsQuery` | `setActive( Builder $selection, bool $active ): string`, `deleteSelection( Builder $selection ): ?string` |
| `TaxRatesTable` | `tax-rates` | `taxRate.viewAny` | `TaxRatesQuery` | None |
| `WebhookSubscriptionsTable` | `webhooks` | `webhookSubscription.viewAny` | `WebhookSubscriptionsQuery` | None |
| `WebhookDeliveriesTable` | `webhook-deliveries` | `webhookSubscription.viewAny` | `WebhookDeliveriesQuery` | `__construct( int $subscriptionId )`; overrides `props()` |
| `Catalog\DigitalFilesTable` | `digital-files` | `digitalFile.viewAny` | `DigitalFilesQuery` | `KEPT_SESSION_KEY`, `static mediaNames( array $ids ): array`, `static ownerProductId( DigitalFile $file ): ?int`, `static location( DigitalFile $file ): string`, `static owner( DigitalFile $file ): string`, `deleteSelection( Builder $selection ): ?string`, `archiveSelection( Builder $selection ): ?string` |
| `Catalog\InventoryTable` | `inventory` | `inventory.viewAny` | `InventoryQuery` | `canAdjust( InventoryItem $item ): bool` |
| `Catalog\LicenseKeysTable` | `license-keys` | `licenseKey.view` | `LicenseKeysQuery` | Overrides `authorize()`; `searchHint(): string` |
| `Catalog\ReviewsTable` | `reviews` | `review.viewAny` | `ReviewsQuery` | `ANY_STATUS`, `REASON`, `moderateSelection( Builder $selection, string $action ): ?string`, `deleteSelection( Builder $selection ): ?string`, `static message( string $action, int $count ): string` |
| `Catalog\TagsTable` | `tags` | `product.viewAny` | `TagsQuery` | `MERGE`, `DELETE`, `MERGE_TARGET`, `static mergeConfirmation( ?ProductTag $target ): string`, `static mergeTokenSubject( int $targetId ): string`, `mergeSelection( Builder $selection ): ?string`, `deleteSelection( Builder $selection ): ?string` |

Extra public members on the queries:

| Query | Members |
| --- | --- |
| `InventoryQuery` | `static availableSql( Builder $query ): string` |
| `LicenseKeysQuery` | `__construct( bool $searchKeys = false )` |
| `ProductsQuery` | Overrides `build()`; `static effectivePrice( Collection $rows ): ?int`, `static priceRange( Product $product ): array`, `static baseCurrency(): string` |
| `PromotionsQuery` | `static state( Promotion $promotion, ?Carbon $at = null ): string` |
| `WebhookDeliveriesQuery` | `__construct( int $subscriptionId )` |

## Entity pickers

An entity picker searches a [`PickerSource`](#pickersource) registered with [`PickerSourceRegistry`](#pickersourceregistry). A page sends a picker's first options with [`Pickers::field()`](#pickers), and the picker searches the `pickers.search` JSON route as the user types. Guide: [Pickers](../extending/pickers.md).

## PickerSource

`ArtisanPackUI\EcommerceAdminInertia\Pickers\PickerSource` is the interface for one kind of picker's options. Options are `[ 'id' => …, 'name' => …, 'description' => … ]` arrays; [`Pickers`](#pickers) maps them onto the design system's `{ value, label, description }`.

| Constant | Value | Meaning |
| --- | --- | --- |
| `MAX_IDS` | `200` | The most ids `find()` is asked to label at once. The selection comes from the client, so it is capped before it reaches a `whereIn`. |

### `PickerSource::ability()`

```php
public function ability(): string
```

The `{resource}.{action}` ability needed to search this source.

**Returns:** `string`

**Since:** 1.0.0

### `PickerSource::search()`

```php
public function search( string $term, int $limit ): array
```

Options matching a search term.

| Parameter | Type | Description |
| --- | --- | --- |
| `$term` | `string` | The search term; empty returns the first options. |
| `$limit` | `int` | The maximum number of options. |

**Returns:** `array<int, array{id: int|string, name: string, description: string|null}>`

**Since:** 1.0.0

### `PickerSource::find()`

```php
public function find( array $ids ): array
```

Options for the given ids, so selected values keep their labels. Callers pass at most `MAX_IDS` ids; implementations should cap the list as well.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ids` | `array<int, int\|string>` | The selected ids. |

**Returns:** `array<int, array{id: int|string, name: string, description: string|null}>`

**Since:** 1.0.0

## EloquentPickerSource

`ArtisanPackUI\EcommerceAdminInertia\Pickers\EloquentPickerSource` is an abstract `PickerSource` backed by an Eloquent query. It implements `search()` and `find()`; a subclass implements `ability()` and the three methods below.

| Constant | Value | Meaning |
| --- | --- | --- |
| `LIKE_ESCAPE` | `!` | The LIKE escape character. Not a backslash, whose quoting differs between MySQL and SQLite or PostgreSQL. |

### `EloquentPickerSource::query()`

```php
abstract protected function query(): Builder
```

The base query.

**Returns:** `Builder<Model>`

**Since:** 1.0.0

### `EloquentPickerSource::applySearch()`

```php
abstract protected function applySearch( Builder $query, string $like ): void
```

Narrows the query to a search term. Use `whereLike()` for each column so wildcards in the term match literally.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder<Model>` | The query. |
| `$like` | `string` | The escaped `%term%` pattern. |

**Returns:** `void`

**Since:** 1.0.0

### `EloquentPickerSource::toOption()`

```php
abstract protected function toOption( Model $model ): array
```

One model as an option.

| Parameter | Type | Description |
| --- | --- | --- |
| `$model` | `Model` | The model. |

**Returns:** `array{id: int|string, name: string, description: string|null}`

**Since:** 1.0.0

### `EloquentPickerSource::whereLike()`

```php
protected function whereLike( Builder $query, string $column, string $like, string $boolean = 'and' ): void
```

Adds a `{column} LIKE ? ESCAPE '!'` clause, joined with OR when asked.

| Parameter | Type | Description |
| --- | --- | --- |
| `$query` | `Builder<Model>` | The query. |
| `$column` | `string` | The column. |
| `$like` | `string` | The escaped pattern. |
| `$boolean` | `string` | `and` (default) or `or`. |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Pickers\EloquentPickerSource;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PlanPickerSource extends EloquentPickerSource
{
	public function ability(): string
	{
		return 'product.viewAny';
	}

	protected function query(): Builder
	{
		return Plan::query()->orderBy( 'name' );
	}

	protected function applySearch( Builder $query, string $like ): void
	{
		$this->whereLike( $query, 'name', $like );
	}

	protected function toOption( Model $model ): array
	{
		return [ 'id' => $model->getKey(), 'name' => $model->name, 'description' => null ];
	}
}
```

## Built-in picker sources

Each extends `EloquentPickerSource`.

| Type | Class | Ability |
| --- | --- | --- |
| `product` | `Pickers\ProductPickerSource` | `product.viewAny` |
| `variant` | `Pickers\VariantPickerSource` | `product.viewAny` |
| `customer` | `Pickers\CustomerPickerSource` | `customer.viewAny` |
| `category` | `Pickers\CategoryPickerSource` | `product.viewAny` |
| `tag` | `Pickers\TagPickerSource` | `product.viewAny` |

## Command palette

The command palette asks each [`SpotlightProvider`](#spotlightprovider) for results. Add or replace providers with the `ap.ecommerceAdminInertia.spotlight.providers` filter (see [Hooks](hooks.md)). Guide: [Command palette](../extending/command-palette.md).

## SpotlightProvider

`ArtisanPackUI\EcommerceAdminInertia\Spotlight\SpotlightProvider` is the interface for one source of palette results. A provider returns at most `$limit` results for a search and should run at most one query.

### `SpotlightProvider::ability()`

```php
public function ability(): ?string
```

The engine ability (such as `order.viewAny`) the user needs before the provider runs, or `null` for none.

**Returns:** `string|null`

**Since:** 1.0.0

### `SpotlightProvider::search()`

```php
public function search( string $search, Authenticatable $user, int $limit ): array
```

Results for a search. `icon` is a Heroicon name (`o-cube`) or a design-system icon name; the palette maps Heroicons to the design system's icons (see [`AdminSpotlight::icon()`](#adminspotlighticon)). Links that aren't relative paths or http(s) URLs on the app's host are dropped.

| Parameter | Type | Description |
| --- | --- | --- |
| `$search` | `string` | The trimmed search text (never empty). |
| `$user` | `Authenticatable` | The current user. |
| `$limit` | `int` | The most results to return. |

**Returns:** `array<int, array{name: string, description?: string|null, link: string, icon?: string|null}>`

**Since:** 1.0.0

```php
use App\Models\Plan;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\SpotlightProvider;
use Illuminate\Contracts\Auth\Authenticatable;

class PlansProvider implements SpotlightProvider
{
	public function ability(): ?string
	{
		return 'product.viewAny';
	}

	public function search( string $search, Authenticatable $user, int $limit ): array
	{
		return Plan::query()
			->where( 'name', 'like', '%' . $search . '%' )
			->limit( $limit )
			->get()
			->map( fn ( Plan $plan ): array => [
				'name' => $plan->name,
				'link' => route( 'plans.edit', $plan ),
				'icon' => 'o-cube',
			] )
			->all();
	}
}
```

## Built-in providers

The providers the filter receives, keyed by name, in this order. None is final.

| Key | Class | Ability |
| --- | --- | --- |
| `orders` | `Spotlight\OrdersProvider` | `order.viewAny` |
| `products` | `Spotlight\ProductsProvider` | `product.viewAny` |
| `customers` | `Spotlight\CustomersProvider` | `customer.viewAny` |
| `promotions` | `Spotlight\PromotionsProvider` | `promotion.viewAny` |
| `coupons` | `Spotlight\CouponsProvider` | `promotion.viewAny` |
| `actions` | `Spotlight\ActionsProvider` | None (each action checks its own ability) |

`CustomersProvider` has a `MAX_WORDS = 5` constant: the most words of a search it matches against names. `ActionsProvider` adds `commands( Authenticatable $user ): array`, every action the user may run for the palette's always-on Actions group (`{ name, description, link, icon, keywords }`), and a protected `actions( Authenticatable $user ): array` that builds them.

## AdminSpotlight

`ArtisanPackUI\EcommerceAdminInertia\Spotlight\AdminSpotlight` is the palette itself. The React and Vue layouts draw it from the `ecommerceAdmin.spotlight` shared prop and search the admin's `spotlight` JSON route. Each provider is skipped unless the user holds its ability, and is asked for at most `spotlight.limit` results. Users who can't open any admin screen get nothing.

| Constant | Value | Meaning |
| --- | --- | --- |
| `PROVIDERS_FILTER` | `ap.ecommerceAdminInertia.spotlight.providers` | The provider extension filter |
| `SEARCHES_PER_MINUTE` | `120` | Searches allowed per user per minute |
| `MAX_LIMIT` | `20` | The upper bound for `spotlight.limit` |
| `RESULTS_PER_LIMIT` | `3` | How many results a provider may return per `spotlight.limit`; anything over is cut |
| `HEROICON_ICONS` | `[ 'o-cube' => 'box', … ]` | The design-system icon for each Heroicon the providers use |

### `AdminSpotlight::enabled()`

```php
public static function enabled(): bool
```

Whether the palette is enabled (`spotlight.enabled`).

**Returns:** `bool`

**Since:** 1.0.0

### `AdminSpotlight::shortcut()`

```php
public static function shortcut(): string
```

The configured keyboard shortcut, in Alpine key-modifier form (`meta.k`).

**Returns:** `string`

**Since:** 1.0.0

### `AdminSpotlight::ariaShortcut()`

```php
public static function ariaShortcut(): string
```

The `aria-keyshortcuts` value for the shortcut (`Meta+K`).

**Returns:** `string`

**Since:** 1.0.0

### `AdminSpotlight::paletteShortcut()`

```php
public static function paletteShortcut(): string
```

The shortcut in the design-system Spotlight's spelling (`mod+k`). `meta` becomes `mod`, so the palette opens with ⌘ on Apple platforms and Ctrl elsewhere, and Alpine's named keys become the characters they name.

**Returns:** `string`

**Since:** 1.0.0

### `AdminSpotlight::limit()`

```php
public static function limit(): int
```

Results per provider (`spotlight.limit`, at most `MAX_LIMIT`).

**Returns:** `int`

**Since:** 1.0.0

### `AdminSpotlight::search()`

```php
public static function search( string $search, Authenticatable $user ): array
```

Every provider's results for a search, in provider order, as one flat list.

| Parameter | Type | Description |
| --- | --- | --- |
| `$search` | `string` | The search text. |
| `$user` | `Authenticatable` | The user. |

**Returns:** `array<int, array{name: string, description: string|null, link: string, icon: string|null}>`

**Since:** 1.0.0

### `AdminSpotlight::groups()`

```php
public static function groups( string $search, Authenticatable $user, array $except = [] ): array
```

Every provider's results as the palette's groups (typed as `SpotlightGroup` in `-core`): one per provider with results, labeled with what it finds, in provider order.

| Parameter | Type | Description |
| --- | --- | --- |
| `$search` | `string` | The raw search text. |
| `$user` | `Authenticatable` | The current user. |
| `$except` | `array<int, string>` | Provider keys to leave out. |

**Returns:** `array<int, array{id: string, label: string, items: array<int, array{name: string, description: string|null, link: string, icon: string|null}>}>`

**Since:** 1.0.0

### `AdminSpotlight::actionGroup()`

```php
public static function actionGroup( Authenticatable $user ): ?array
```

The palette's Actions group for an empty search: every action the user may run, filtered in the browser as they type. `null` when the actions provider was replaced or removed, or there is no action.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable` | The current user. |

**Returns:** `array{id: string, label: string, items: array<int, array{name: string, description: string|null, link: string, icon: string|null, keywords: array<int, string>}>}|null`

**Since:** 1.0.0

### `AdminSpotlight::actionsProvider()`

```php
public static function actionsProvider( Authenticatable $user ): ?ActionsProvider
```

The core actions provider, when the extension filter kept it under its `actions` key and the user holds its ability. A subclass doesn't count: it may add results in its own `search()`, so it stays among the searched providers.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable` | The current user. |

**Returns:** `ActionsProvider|null`

**Since:** 1.0.0

### `AdminSpotlight::groupLabel()`

```php
public static function groupLabel( string $key, SpotlightProvider $provider ): string
```

A provider's group label: what it finds.

| Parameter | Type | Description |
| --- | --- | --- |
| `$key` | `string` | The provider key. |
| `$provider` | `SpotlightProvider` | The provider. |

**Returns:** `string`

**Since:** 1.0.0

### `AdminSpotlight::safeLink()`

```php
public static function safeLink( string $link ): bool
```

Whether a result link may be used: a relative path (not `//host`), or an http(s) URL on the app's host. Anything else (`javascript:`, other hosts) is dropped.

| Parameter | Type | Description |
| --- | --- | --- |
| `$link` | `string` | The link. |

**Returns:** `bool`

**Since:** 1.0.0

### `AdminSpotlight::providers()`

```php
public static function providers( ?Authenticatable $user = null ): array
```

The providers after the extension filter. A filter may return a provider instance or a class name, which is resolved from the container; anything else is dropped.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `array<string, SpotlightProvider>`

**Since:** 1.0.0

### `AdminSpotlight::props()`

```php
public static function props( ?Authenticatable $user ): ?array
```

The `ecommerceAdmin.spotlight` shared prop (typed as `SpotlightProps` in `-core`), or `null` when the palette is off or the user can open no admin screen.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array{url: string, shortcut: string, paletteShortcut: string, ariaShortcut: string, actions: array<string, mixed>|null}|null`

**Since:** 1.0.0

### `AdminSpotlight::icon()`

```php
public static function icon( ?string $name ): ?string
```

The palette's icon for a result: a design-system icon name. A Heroicon name (`o-user`) maps to its counterpart, any other icon name passes through, and anything else (including markup) gets no icon.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string\|null` | A Heroicon name or a design-system icon name. |

**Returns:** `string|null`

**Since:** 1.0.0

### `AdminSpotlight::searchIcon()`

```php
public static function searchIcon( ?string $name ): ?string
```

A searched result's icon. Behaves as `icon()`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string\|null` | A Heroicon name or a design-system icon name. |

**Returns:** `string|null`

**Since:** 1.0.0

## Support classes

Static helpers under `ArtisanPackUI\EcommerceAdminInertia\Support\`, all final.

## AdminRoutes

`Support\AdminRoutes` builds the admin's route names from `admin.route_name_prefix`. Name admin routes through it, so they still resolve when an app running both admins gives this one another prefix (see [Running beside the Livewire admin](../installation/beside-livewire.md)).

| Constant | Value | Meaning |
| --- | --- | --- |
| `DEFAULT_PREFIX` | `artisanpack.ecommerce.admin.` | The default route-name prefix, shared with ecommerce-admin-livewire |

### `AdminRoutes::prefix()`

```php
public static function prefix(): string
```

The configured route-name prefix, always ending in a dot. A blank setting falls back to `DEFAULT_PREFIX`.

**Returns:** `string`, such as `artisanpack.ecommerce.admin.`

**Since:** 1.0.0

### `AdminRoutes::name()`

```php
public static function name( string $name ): string
```

The full name of an admin route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix, such as `orders.index`. |

**Returns:** `string`

**Since:** 1.0.0

### `AdminRoutes::has()`

```php
public static function has( string $name ): bool
```

Whether an admin route is registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix. |

**Returns:** `bool`

**Since:** 1.0.0

### `AdminRoutes::url()`

```php
public static function url( string $name, array $parameters = [], bool $absolute = true ): string
```

The URL of an admin route.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The name after the prefix. |
| `$parameters` | `array<string, mixed>` | The route parameters. |
| `$absolute` | `bool` | Whether to return an absolute URL (default `true`). |

**Returns:** `string`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\AdminRoutes;

return redirect( AdminRoutes::url( 'orders.show', [ 'order' => $order ] ) );
```

### `AdminRoutes::pathPrefix()`

```php
public static function pathPrefix(): string
```

The URI prefix every admin path sits under (`admin.route_prefix`).

**Returns:** `string`, without surrounding slashes, such as `ecommerce-admin`.

**Since:** 1.0.0

## AdminNav

`Support\AdminNav` is the single source of the admin navigation: the standalone layout and the cms-framework menu both render from it. Each entry has the engine's `AdminMenuRegistry` shape, `{ key, label, icon, route, position, permission, badge? }`, plus its `section` and optional route `parameters`. An entry is visible when the user holds its `permission` and its route is registered. Satellites register entries with the engine's `AdminMenuRegistry` and sections with the `ap.ecommerceAdminInertia.nav.sections` filter. The entries are built once per request. Guide: [Navigation](../extending/navigation.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `TOP` | `top` | The section for entries that sit above every other section |
| `MENU_REGISTRY` | `ArtisanPackUI\Ecommerce\Registries\AdminMenuRegistry` | The engine registry satellites add nav entries to |
| `MEMO` | `artisanpack.ecommerce-admin-inertia.nav.memo` | The container key of the per-request memo (a scoped binding, so queue workers and Octane flush it) |

### `AdminNav::sections()`

```php
public static function sections(): array
```

The navigation sections, after the `ap.ecommerceAdminInertia.nav.sections` filter. An entry whose section is unknown sits in the top section.

**Returns:** `array<string, array{label: string|null, position: int}>`

**Since:** 1.0.0

### `AdminNav::items()`

```php
public static function items(): array
```

Every navigation entry, sorted by section and position. Core entries are merged with those satellites add to the engine's `AdminMenuRegistry`, then passed through the `ap.ecommerceAdminInertia.nav.items` filter. A later entry replaces an earlier one with the same `key`.

**Returns:** `array<int, array{key: string, label: string, icon: string, route: string, parameters: array<string, mixed>, position: int, permission: string|null, section: string, badge: string|null}>`

**Since:** 1.0.0

### `AdminNav::flush()`

```php
public static function flush(): void
```

Drops the entries built for this request, so the next call rebuilds them (after a satellite registers an entry mid-request, for example).

**Returns:** `void`

**Since:** 1.0.0

### `AdminNav::visibleItems()`

```php
public static function visibleItems( ?Authenticatable $user ): array
```

The entries the user may see.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

### `AdminNav::grouped()`

```php
public static function grouped( ?Authenticatable $user ): array
```

The visible entries grouped by section, with empty sections dropped.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array<string, array{label: string|null, items: array<int, array<string, mixed>>}>`

**Since:** 1.0.0

### `AdminNav::canAccess()`

```php
public static function canAccess( ?Authenticatable $user ): bool
```

Whether the user may enter the admin at all: true when they hold the permission of at least one entry. Route registration is ignored here. A `null` permission (the dashboard's) never grants access on its own.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `bool`

**Since:** 1.0.0

### `AdminNav::url()`

```php
public static function url( array $item ): string
```

The entry's URL, or `#` when its route is not registered.

| Parameter | Type | Description |
| --- | --- | --- |
| `$item` | `array<string, mixed>` | The entry. |

**Returns:** `string`

**Since:** 1.0.0

### `AdminNav::isActive()`

```php
public static function isActive( array $item ): bool
```

Whether the entry is the current page. Matches the entry's route and any route nested under it, so `products.edit` marks "Products" active.

| Parameter | Type | Description |
| --- | --- | --- |
| `$item` | `array<string, mixed>` | The entry. |

**Returns:** `bool`

**Since:** 1.0.0

## NavBadges

`Support\NavBadges` resolves the count shown on a navigation entry's badge. Each core badge is one count query, cached for `TTL` seconds. A satellite answers its own badge keys through the `ap.ecommerceAdminInertia.nav.badge` filter. Guide: [Navigation](../extending/navigation.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `ORDERS_AWAITING_FULFILLMENT` | `orders-awaiting-fulfillment` | Orders paid for and not fully shipped |
| `PENDING_REVIEWS` | `pending-reviews` | Reviews waiting for moderation |
| `LOW_STOCK` | `low-stock` | Tracked stock at or below its low-stock threshold |
| `TTL` | `60` | How long a count is cached, in seconds |
| `CACHE_PREFIX` | `artisanpack.ecommerce-admin-inertia.nav.badge.` | The cache key prefix |

### `NavBadges::count()`

```php
public static function count( string $badge ): ?int
```

The count for a badge key, or `null` when there is nothing to show.

| Parameter | Type | Description |
| --- | --- | --- |
| `$badge` | `string` | The badge key. |

**Returns:** `int|null`

**Since:** 1.0.0

### `NavBadges::describe()`

```php
public static function describe( string $badge, int $count ): string
```

The accessible description of a badge, such as "7 low-stock items".

| Parameter | Type | Description |
| --- | --- | --- |
| `$badge` | `string` | The badge key. |
| `$count` | `int` | The count. |

**Returns:** `string`

**Since:** 1.0.0

### `NavBadges::tone()`

```php
public static function tone( ?string $badge ): string
```

The badge's color: `primary` for orders to ship, `warning` for low stock, `neutral` otherwise.

| Parameter | Type | Description |
| --- | --- | --- |
| `$badge` | `string\|null` | The badge key. |

**Returns:** `string`

**Since:** 1.0.0

### `NavBadges::flush()`

```php
public static function flush(): void
```

Clears the cached counts.

**Returns:** `void`

**Since:** 1.0.0

## Authorization

`Support\Authorization` checks `{resource}.{action}` abilities through the engine's authorizer. The engine checks the `ecommerce.{resource}.{action}` Gate ability, falls back to the umbrella `ecommerce.admin` gate, then applies the `ap.ecommerce.abilities.{resource}.{action}` filter; the default is deny. Guide: [Authorization](../authorization.md).

### `Authorization::allows()`

```php
public static function allows( ?Authenticatable $user, string $ability, mixed $subject = null ): bool
```

Whether the user holds the ability.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user to check. |
| `$ability` | `string` | A `{resource}.{action}` ability, such as `product.viewAny`. |
| `$subject` | `mixed` | The model the ability applies to, when there is one. |

**Returns:** `bool`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Authorization;

if ( ! Authorization::allows( $request->user(), 'order.update', $order ) ) {
	abort( 403 );
}
```

### `Authorization::split()`

```php
public static function split( string $ability ): array
```

Splits a `{resource}.{action}` ability.

| Parameter | Type | Description |
| --- | --- | --- |
| `$ability` | `string` | The ability. |

**Returns:** `array{0: string, 1: string}`. Throws `InvalidArgumentException` when the ability isn't `{resource}.{action}`.

**Since:** 1.0.0

## Toasts

`Support\Toasts` queues toasts for the next admin page the user sees. A controller action queues a toast and redirects; the next page receives it in the `ecommerceAdmin.toasts` shared prop. Toasts are flashed to the session, so each one shows once. Without a session bound, the calls do nothing. Guide: [Toasts](../frontend/toasts.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `SESSION_KEY` | `ecommerce-admin-inertia.toasts` | The session key the queued toasts are flashed under |

### `Toasts::success()`

```php
public static function success( string $title, ?string $description = null ): void
```

Queues a success toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |

**Returns:** `void`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

Toasts::success( __( 'Points adjusted.' ) );

return back( 303 );
```

### `Toasts::warning()`

```php
public static function warning( string $title, ?string $description = null ): void
```

Queues a warning toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::error()`

```php
public static function error( string $title, ?string $description = null ): void
```

Queues an error toast.

| Parameter | Type | Description |
| --- | --- | --- |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::push()`

```php
public static function push( string $color, string $title, ?string $description = null ): void
```

Queues a toast of any color.

| Parameter | Type | Description |
| --- | --- | --- |
| `$color` | `string` | `success`, `warning`, `error` or `info`. |
| `$title` | `string` | The toast title. |
| `$description` | `string\|null` | Optional detail below the title. |

**Returns:** `void`

**Since:** 1.0.0

### `Toasts::pull()`

```php
public static function pull(): array
```

The toasts queued for this request, removed from the session. The shared props call it; you rarely need to.

**Returns:** `array<int, array{title: string, description: string|null, color: string}>`

**Since:** 1.0.0

## SharedProps

`Support\SharedProps` builds the `ecommerceAdmin` shared prop (typed as `EcommerceAdminSharedProps` in `-core`): the locale and direction, route naming, toasts, the store name, the sidebar navigation, the command palette and the real-time settings. Satellites and hosts add keys with the `ap.ecommerceAdminInertia.sharedProps` filter. Guide: [Shared props](../frontend/shared-props.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `KEY` | `ecommerceAdmin` | The shared prop's key |
| `FILTER` | `ap.ecommerceAdminInertia.sharedProps` | The filter that can change the shared props |

### `SharedProps::resolve()`

```php
public static function resolve( Request $request ): array
```

The shared props for a request, after the filter.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

## Translations

`Support\Translations` builds the translation catalogue the React and Vue pages read. The root view embeds the current locale's catalogue once per full page load, and `__()` and `trans_choice()` from `-core` look strings up in it. The catalogue holds only the admin's own keys with the values the translator resolves, so a host's overrides in `lang/vendor/ecommerce-admin` or `lang/{locale}.json` apply. Keys whose value is the key itself are left out. Guide: [Localization](../localization.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `RTL_LANGUAGES` | `[ 'ar', 'ckb', 'dv', 'fa', 'he', 'ps', 'sd', 'ug', 'ur', 'yi' ]` | Language codes written right to left |

### `Translations::catalogue()`

```php
public static function catalogue( ?string $locale = null ): array
```

The admin's translated strings for a locale.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `array<string, string>`, key => translated string.

**Since:** 1.0.0

### `Translations::json()`

```php
public static function json( ?string $locale = null ): string
```

The catalogue as JSON, safe to embed in a `<script>` element.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

```blade
<script type="application/json" id="ecommerce-admin-translations">{!! \ArtisanPackUI\EcommerceAdminInertia\Support\Translations::json() !!}</script>
```

### `Translations::direction()`

```php
public static function direction( ?string $locale = null ): string
```

The text direction of a locale.

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`, `rtl` or `ltr`.

**Since:** 1.0.0

### `Translations::htmlLang()`

```php
public static function htmlLang( ?string $locale = null ): string
```

The locale as an HTML `lang` value (`pt_BR` becomes `pt-BR`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

### `Translations::flush()`

```php
public static function flush(): void
```

Forgets the catalogues built so far, for tests and long-running workers.

**Returns:** `void`

**Since:** 1.0.0

## DashboardWidgets

`Support\DashboardWidgets` is the dashboard's widget registry. Satellites and hosts add, replace, remove or reorder widgets with the `ap.ecommerceAdminInertia.dashboard.widgets` filter, which receives the widgets and the user. Each widget is `{ key, label, component, props?, permission?, position?, width? }`:

- `component` is the key the client draws the widget with, in the `dashboardWidgets` client registry. The core widgets use their own keys.
- `props` is the widget's data: an array, or a closure that receives the user and returns one. It is only built for widgets the user may see.
- `permission` is an engine ability (`{resource}.{action}`; an `ecommerce.` prefix is accepted). `null` shows the widget to anyone who can reach the admin.
- `width` is `full` (both columns) or `half`.

Widgets without a key or component, or with a malformed permission, are skipped. Guide: [Dashboard widgets](../extending/dashboard-widgets.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `FILTER` | `ap.ecommerceAdminInertia.dashboard.widgets` | The filter that adds, replaces or removes widgets |
| `KPIS` | `kpis` | The key figures |
| `SALES` | `sales` | The 30-day sales sparkline |
| `LOW_STOCK` | `low-stock` | The lowest stock |
| `RECENT_ORDERS` | `recent-orders` | The recent orders |

### `DashboardWidgets::visible()`

```php
public static function visible( ?Authenticatable $user ): array
```

The widgets a user may see, in position order.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array<int, array{key: string, label: string, component: string, props: array<string, mixed>|Closure|null, permission: string|null, position: int, width: string}>`

**Since:** 1.0.0

### `DashboardWidgets::all()`

```php
public static function all( ?Authenticatable $user ): array
```

Every registered widget, normalized, in position order.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user, passed to the filter. |

**Returns:** `array<int, array{key: string, label: string, component: string, props: array<string, mixed>|Closure|null, permission: string|null, position: int, width: string}>`

**Since:** 1.0.0

### `DashboardWidgets::core()`

```php
public static function core(): array
```

The core widgets. Their props are built by the dashboard itself.

**Returns:** `array<int, array<string, mixed>>`

**Since:** 1.0.0

## AdminBroadcasts

`Support\AdminBroadcasts` covers the engine's admin broadcasts on `private-ecommerce.admin`. The React and Vue admins subscribe with Laravel Echo from the `ecommerceAdmin.realtime` shared prop, only when `realtime.enabled` is on (it is off by default), the engine broadcasts, and the user passes the channel's own check. On a broadcast a screen reloads the props its `broadcasts` prop lists, sending the event's name in the `HEADER` header. Guide: [Real-time updates](../usage/real-time.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `CHANNEL` | `ecommerce.admin` | The private channel name, without the `private-` prefix |
| `ORDER_STATUS_CHANGED` | `orderStatusChanged` | An order changed system status |
| `PAYMENT_SUCCEEDED` | `paymentSucceeded` | An order's payment succeeded (a new paid order) |
| `STOCK_CHANGED` | `stockChanged` | Stock was adjusted |
| `REVIEW_SUBMITTED` | `reviewSubmitted` | A review was submitted |
| `EVENTS` | The four broadcast names above | Every broadcast the admin listens for |
| `HEADER` | `X-Ecommerce-Admin-Broadcast` | The header a broadcast reload names its broadcast in |

### `AdminBroadcasts::enabled()`

```php
public static function enabled( ?Authenticatable $user ): bool
```

Whether the user's screens subscribe to the admin channel. The engine registers the channel only when rebing/graphql-laravel is installed, so without it nothing subscribes.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The current user. |

**Returns:** `bool`

**Since:** 1.0.0

### `AdminBroadcasts::graphQlInstalled()`

```php
public static function graphQlInstalled(): bool
```

Whether rebing/graphql-laravel is installed.

**Returns:** `bool`

**Since:** 1.0.0

### `AdminBroadcasts::fakeGraphQl()`

```php
public static function fakeGraphQl( ?bool $installed ): void
```

Pretends rebing/graphql-laravel is (or isn't) installed, for tests. Pass `null` to go back to checking for the class.

| Parameter | Type | Description |
| --- | --- | --- |
| `$installed` | `bool\|null` | Whether it counts as installed. |

**Returns:** `void`

**Since:** 1.0.0

### `AdminBroadcasts::echoEvent()`

```php
public static function echoEvent( string $event ): string
```

The Echo event name for a broadcast. The engine names its broadcasts with `broadcastAs()`, so Echo needs the leading dot.

| Parameter | Type | Description |
| --- | --- | --- |
| `$event` | `string` | The broadcast name, such as `orderStatusChanged`. |

**Returns:** `string`, such as `.orderStatusChanged`.

**Since:** 1.0.0

### `AdminBroadcasts::fromRequest()`

```php
public static function fromRequest( Request $request ): ?string
```

The broadcast a request was reloaded for, from the `HEADER` header.

| Parameter | Type | Description |
| --- | --- | --- |
| `$request` | `Request` | The request. |

**Returns:** `string|null`, one of `EVENTS`.

**Since:** 1.0.0

### `AdminBroadcasts::props()`

```php
public static function props( ?Authenticatable $user ): array
```

The `ecommerceAdmin.realtime` shared prop (typed as `RealtimeProps` in `-core`).

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array{enabled: bool, channel: string, events: array<string, string>, header: string}`

**Since:** 1.0.0

### `AdminBroadcasts::reload()`

```php
public static function reload( string $event, array $reload, string $announcement ): array
```

A screen's broadcast reload (typed as `BroadcastReload` in `-core`): the event, the props to reload and what to announce.

| Parameter | Type | Description |
| --- | --- | --- |
| `$event` | `string` | The broadcast name. |
| `$reload` | `array<int, string>` | The page props to reload. |
| `$announcement` | `string` | The polite announcement after the reload. |

**Returns:** `array{event: string, only: array<int, string>, announcement: string}`

**Since:** 1.0.0

### `AdminBroadcasts::orderId()`

```php
public static function orderId( mixed $payload ): ?int
```

The order id a broadcast is about. Only used to decide whether to look; screens re-read the order from the database rather than trusting the payload.

| Parameter | Type | Description |
| --- | --- | --- |
| `$payload` | `mixed` | The broadcast payload (`{ data: { <event>: { order: { id } } } }`). |

**Returns:** `int|null`

**Since:** 1.0.0

## ActionGuard

`Support\ActionGuard` issues and checks the one-shot action tokens that make a write run once. A page that offers a one-shot write (a destructive bulk action, a refund, a cancellation) sends a token in its props from `issue()`; the client posts it back with the write, and the controller wraps the write in `run()`. A token is scoped to the user, a context, the action and an optional subject, expires after `ActionTokens::TTL_SECONDS`, and is spent on first use, so a double submit or a replay changes nothing.

### `ActionGuard::issue()`

```php
public static function issue( string $context, string $action, mixed $subject = null ): string
```

Mints a token for an action.

| Parameter | Type | Description |
| --- | --- | --- |
| `$context` | `string` | Where the action is offered, such as `table.tags` or `orders.show`. |
| `$action` | `string` | The action, such as `bulk.delete` or `refund`. |
| `$subject` | `mixed` | The model or key the action is for, if any. |

**Returns:** `string`

**Since:** 1.0.0

### `ActionGuard::run()`

```php
public static function run( string $token, string $context, string $action, callable $write, mixed $subject = null, ?array $releaseOn = null ): mixed
```

Runs a write once for a valid, unspent token. An invalid, expired or spent token queues a warning toast and runs nothing. When the write throws, the token is released (so the user can retry) unless `$releaseOn` is given and the exception is none of its classes; the exception is rethrown.

| Parameter | Type | Description |
| --- | --- | --- |
| `$token` | `string` | The token the client sent. |
| `$context` | `string` | The context it was issued for. |
| `$action` | `string` | The action it was issued for. |
| `$write` | `callable(): mixed` | The write. |
| `$subject` | `mixed` | The subject it was issued for. |
| `$releaseOn` | `array<int, class-string>\|null` | Exceptions that release the token (`null`: any). |

**Returns:** `mixed`, the write's result, or `null` when the token was refused.

**Since:** 1.0.0

```php
use App\Services\LoyaltyService;
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

ActionGuard::run( (string) $request->input( 'token' ), 'loyalty.panel', 'reset', function () use ( $order ): void {
	app( LoyaltyService::class )->resetPoints( $order );
	Toasts::success( __( 'Points reset.' ) );
}, $order );

return back( 303 );
```

### `ActionGuard::scope()`

```php
public static function scope( string $context, string $action, mixed $subject = null ): string
```

The scope a token is signed over.

| Parameter | Type | Description |
| --- | --- | --- |
| `$context` | `string` | The context. |
| `$action` | `string` | The action. |
| `$subject` | `mixed` | The subject. |

**Returns:** `string`

**Since:** 1.0.0

## ActionTokens

`Support\ActionTokens` mints and consumes the tokens behind [`ActionGuard`](#actionguard). Minting is stateless: the token is a nonce and an issue time, signed with the app key over the user, the scope and the nonce. Consuming writes a row to the engine's `idempotency_records` table with `insertOrIgnore`, before the write and outside any transaction, so of two concurrent submissions exactly one wins. Prefer `ActionGuard`, which does both steps.

| Constant | Value | Meaning |
| --- | --- | --- |
| `TTL_SECONDS` | `43200` | How long a minted token stays usable (12 hours) |
| `ENDPOINT_PREFIX` | `ecommerce-admin.` | The `idempotency_records.endpoint_key` prefix for admin tokens |

### `ActionTokens::mint()`

```php
public static function mint( ?Authenticatable $user, string $scope ): string
```

Mints a token for a user and scope.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user who will submit it. |
| `$scope` | `string` | What it authorizes, such as `{context}\|refund\|{order id}`. |

**Returns:** `string`

**Since:** 1.0.0

### `ActionTokens::isValid()`

```php
public static function isValid( ?Authenticatable $user, string $scope, string $token ): bool
```

Whether a token was minted for this user and scope and has not expired. Says nothing about whether it has been used.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |
| `$scope` | `string` | The scope. |
| `$token` | `string` | The submitted token. |

**Returns:** `bool`

**Since:** 1.0.0

### `ActionTokens::consume()`

```php
public static function consume( ?Authenticatable $user, string $action, string $scope, string $token ): bool
```

Marks a token used. Call it before the write, outside any transaction. When the write then fails and the failure left no side effect, call `release()`. Keep the token spent when an external effect may have happened before the write threw (a charge, a bought label), so a retry can't repeat it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user. |
| `$action` | `string` | The action name, recorded for auditing. |
| `$scope` | `string` | The scope. |
| `$token` | `string` | The submitted token. |

**Returns:** `bool`, true when this call spent the token, false when it was already spent.

**Since:** 1.0.0

### `ActionTokens::release()`

```php
public static function release( ?Authenticatable $user, string $action, string $token ): void
```

Frees a consumed token, so the action can be retried after its write failed. Only release when the failure left nothing behind; a write whose side effect may have happened before it threw should keep the token spent.

| Parameter | Type | Description |
| --- | --- | --- |
| `$user` | `Authenticatable\|null` | The user it was consumed for. |
| `$action` | `string` | The action name. |
| `$token` | `string` | The token. |

**Returns:** `void`

**Since:** 1.0.0

## Pickers

`Support\Pickers` builds the options the admin's entity pickers show. Both `field()` and the search route put the selected records first, so a selection keeps its labels whatever the search returns, and leave out the ids the page excludes. Options use the design system's `{ value, label, description }` shape. Guide: [Pickers](../extending/pickers.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `LIMIT` | `20` | The most results a search returns |
| `MAX_SEARCH_LENGTH` | `100` | The longest search term used |

### `Pickers::field()`

```php
public static function field( string $type, array $selected = [], array $excluded = [] ): array
```

A picker's props (typed as `PickerFieldProps` in `-core`): its type, whether a source serves it, the search URL and the first options.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The source type, such as `product`. |
| `$selected` | `array<int, int\|string>` | The ids currently picked. |
| `$excluded` | `array<int, int\|string>` | Ids not to offer. |

**Returns:** `array{type: string, available: bool, searchUrl: string|null, options: array<int, mixed>}`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;

return [
	'planPicker' => Pickers::field( 'plan', [ $subscription->plan_id ] ),
];
```

### `Pickers::options()`

```php
public static function options( string $type, string $search, array $selected, array $excluded, ?Authenticatable $user ): array
```

The options for a search: the selected records, then the matches. A user who may not read the source, or an unknown type, gets none.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The source type. |
| `$search` | `string` | The search term. |
| `$selected` | `array<int, mixed>` | The ids currently picked. |
| `$excluded` | `array<int, mixed>` | Ids not to offer. |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `array<int, mixed>`

**Since:** 1.0.0

### `Pickers::source()`

```php
public static function source( string $type, ?Authenticatable $user ): ?PickerSource
```

The source for a type, when it exists and the user may read it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | The source type. |
| `$user` | `Authenticatable\|null` | The user. |

**Returns:** `PickerSource|null`

**Since:** 1.0.0

## ConfigForms

`Support\ConfigForms` renders and validates the settings of a registry entry from its [`ConfigFormRegistry`](#configformregistry) schema. The screen that edits the entry sends `present()` in its props and passes the request data through `validate()` when the form is saved. Repeater rows are added and removed on the client. Guide: [Config forms](../extending/config-forms.md).

| Constant | Value | Meaning |
| --- | --- | --- |
| `WIDE_TYPES` | `[ 'boolean', 'tag', 'repeater', 'template', 'textarea', 'json', 'product', 'category', 'product-tag' ]` | Field types that span both columns of the field grid |
| `PICKER_TYPES` | `[ 'product' => 'product', 'category' => 'category', 'product-tag' => 'tag' ]` | The picker source behind each picker field type |

### `ConfigForms::present()`

```php
public static function present( string $registry, string $entry, array $config, string $model = 'config' ): array
```

The config form prop (typed as `ConfigFormProps` in `-core`). `mode` is `form` (fields from a schema), `empty` (the entry has no settings) or `json` (no schema: edit the settings as a JSON object).

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `string` | The registry name, such as `promotion-action`. |
| `$entry` | `string` | The entry key, such as `percent-off-cart`. |
| `$config` | `array<string, mixed>` | The current settings. |
| `$model` | `string` | The form field the settings post under (default `config`). |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `ConfigForms::validate()`

```php
public static function validate( array $data, string $registry, string $entry, string $property = 'config' ): array
```

Validates posted settings against the schema's rules and the engine's declared schema, and returns them cast to the types the engine reads.

| Parameter | Type | Description |
| --- | --- | --- |
| `$data` | `array<string, mixed>` | The request data. |
| `$registry` | `string` | The registry name. |
| `$entry` | `string` | The entry key. |
| `$property` | `string` | The key the settings are under in `$data` (default `config`). |

**Returns:** `array<string, mixed>`. Throws `ValidationException` when a field is invalid.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\ConfigForms;

$config = ConfigForms::validate( $request->all(), 'shipping-method', $method->type );
```

### `ConfigForms::weekdays()`

```php
public static function weekdays(): array
```

The days of the week, starting on the locale's first day.

**Returns:** `array<int, array{id: int, name: string, short: string}>`

**Since:** 1.0.0

## ConfigSchemas

`Support\ConfigSchemas` adds cross-field checks the engine's built-in schemas can't express, so the admin catches them before saving.

### `ConfigSchemas::register()`

```php
public static function register( ConfigFormRegistry $registry ): void
```

Registers the refinements on a registry. The service provider calls it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$registry` | `ConfigFormRegistry` | The registry. |

**Returns:** `void`

**Since:** 1.0.0

### `ConfigSchemas::refinements()`

```php
public static function refinements(): array
```

Extra rules per registry entry, keyed by field path.

**Returns:** `array<string, array<string, array<string, array<int, Closure|string>>>>`

**Since:** 1.0.0

### `ConfigSchemas::webhookUrlRule()`

```php
public static function webhookUrlRule(): Closure
```

A validation rule applying the engine's webhook subscription URL rules (allowed schemes, and a host that resolves to a public address), read when it runs so it follows the current config.

**Returns:** `Closure(string, mixed, Closure): void`

**Since:** 1.0.0

## CmsFramework

`Support\CmsFramework` detects whether `artisanpack-ui/cms-framework` is installed.

| Constant | Value | Meaning |
| --- | --- | --- |
| `PROBE` | `ArtisanPackUI\CMSFramework\Modules\Admin\Managers\AdminMenuManager` | The class whose presence means cms-framework is installed |
| `LAYOUT` | `cms::admin.layouts.app` | The cms-framework admin layout |

### `CmsFramework::isInstalled()`

```php
public static function isInstalled(): bool
```

Whether cms-framework is installed.

**Returns:** `bool`

**Since:** 1.0.0

### `CmsFramework::fake()`

```php
public static function fake( ?bool $installed ): void
```

Overrides detection, for tests, or restores it with `null`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$installed` | `bool\|null` | The result to report, or `null` to probe again. |

**Returns:** `void`

**Since:** 1.0.0

## CmsMenu

`Support\CmsMenu` adds the admin navigation to the cms-framework admin menu by hooking its `ap.cmsFramework.admin.menu` filter. The dashboard becomes a top-level "Store" item and every other section becomes a menu section of its own. Entries are filtered for the signed-in user here; an entry the host already has under the same slug wins.

| Constant | Value | Meaning |
| --- | --- | --- |
| `FILTER` | `ap.cmsFramework.admin.menu` | The filter cms-framework applies to its admin menu |
| `SLUG_PREFIX` | `ecommerce-` | The slug prefix for everything this package adds to the menu |
| `BASE_ORDER` | `40` | Where the store sections start in the cms-framework menu order |

### `CmsMenu::subscribe()`

```php
public static function subscribe(): bool
```

Subscribes to the cms-framework menu filter. Does nothing when cms-framework is absent, the admin routes are disabled, or `admin.auto_register_cms_nav` is false. The service provider calls it.

**Returns:** `bool`, whether the filter was added.

**Since:** 1.0.0

### `CmsMenu::injectInto()`

```php
public static function injectInto( array $menu ): array
```

Merges the signed-in user's admin entries into a cms-framework menu, then re-sorts it by `order`.

| Parameter | Type | Description |
| --- | --- | --- |
| `$menu` | `array<string, mixed>` | The cms-framework menu. |

**Returns:** `array<string, mixed>`

**Since:** 1.0.0

### `CmsMenu::entries()`

```php
public static function entries(): array
```

The menu nodes for the signed-in user, keyed by slug.

**Returns:** `array<string, array<string, mixed>>`

**Since:** 1.0.0

## Inertia

Page names, the presenters that build props typed in `-core`, and the admin's middleware.

## Pages

`ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages` holds the stack-neutral names of the admin's Inertia pages. Every name is `EcommerceAdmin/` followed by the screen's path, mirroring the ecommerce-admin-livewire component it ports. The names carry no file extension or stack, so one controller serves both the React and Vue packages, each of which resolves them to its own components. Guide: [Pages](../frontend/pages.md).

| Constant | Value | Screen |
| --- | --- | --- |
| `PREFIX` | `EcommerceAdmin/` | The prefix every admin page name starts with |
| `DASHBOARD` | `EcommerceAdmin/Dashboard` | The dashboard |
| `ORDERS_INDEX` | `EcommerceAdmin/Orders/Index` | The orders list |
| `ORDERS_SHOW` | `EcommerceAdmin/Orders/Show` | An order's detail page |
| `ORDER_STATUSES_INDEX` | `EcommerceAdmin/OrderStatuses/Index` | The order statuses (sub-statuses) manager |
| `PRODUCTS_INDEX` | `EcommerceAdmin/Products/Index` | The products list |
| `PRODUCTS_FORM` | `EcommerceAdmin/Products/Form` | The product create and edit form |
| `PRODUCTS_IMPORT` | `EcommerceAdmin/Products/Import` | The product CSV import |
| `CATEGORIES_INDEX` | `EcommerceAdmin/Categories/Index` | The category tree |
| `TAGS_INDEX` | `EcommerceAdmin/Tags/Index` | The tags list |
| `INVENTORY_INDEX` | `EcommerceAdmin/Inventory/Index` | The inventory list |
| `DIGITAL_FILES_INDEX` | `EcommerceAdmin/DigitalFiles/Index` | The digital files list |
| `LICENSE_KEYS_INDEX` | `EcommerceAdmin/LicenseKeys/Index` | The license keys list |
| `REVIEWS_INDEX` | `EcommerceAdmin/Reviews/Index` | The reviews moderation list |
| `CUSTOMERS_INDEX` | `EcommerceAdmin/Customers/Index` | The customers list |
| `CUSTOMERS_SHOW` | `EcommerceAdmin/Customers/Show` | A customer's detail page |
| `PROMOTIONS_INDEX` | `EcommerceAdmin/Promotions/Index` | The promotions list |
| `PROMOTIONS_FORM` | `EcommerceAdmin/Promotions/Form` | The promotion form, with its coupons, usage and activity tabs |
| `SHIPPING_INDEX` | `EcommerceAdmin/Shipping/Index` | The shipping zones and methods screen |
| `TAX_INDEX` | `EcommerceAdmin/Tax/Index` | The tax classes and rates screen |
| `SETTINGS_SHOW` | `EcommerceAdmin/Settings/Show` | The settings screen |
| `REPORTS_SHOW` | `EcommerceAdmin/Reports/Show` | A report |
| `KANBAN_BOARDS_INDEX` | `EcommerceAdmin/KanbanBoards/Index` | The kanban boards list |
| `KANBAN_BOARDS_EDIT` | `EcommerceAdmin/KanbanBoards/Edit` | A kanban board's page |
| `NOTIFICATIONS_INDEX` | `EcommerceAdmin/Notifications/Index` | The notification templates list |
| `NOTIFICATIONS_EDIT` | `EcommerceAdmin/Notifications/Edit` | The notification template editor |
| `WEBHOOKS_INDEX` | `EcommerceAdmin/Webhooks/Index` | The webhook subscriptions list |
| `WEBHOOKS_SHOW` | `EcommerceAdmin/Webhooks/Show` | A webhook subscription's page, with its deliveries log |

### `Pages::isAdminPage()`

```php
public static function isAdminPage( string $name ): bool
```

Whether a page name belongs to the admin.

| Parameter | Type | Description |
| --- | --- | --- |
| `$name` | `string` | The page name. |

**Returns:** `bool`

**Since:** 1.0.0

## Prop presenters

Three presenters under `Inertia\Presenters\` build props that match `-core` types, so a satellite panel or tab can send money, times and status badges the way the built-in screens do. The package's other presenters build the built-in screens' props and are not meant for apps.

### `MoneyPresenter::present()`

```php
public static function present( ?int $amount, ?string $currency = null, ?string $locale = null, bool $neutral = false ): ?array
```

An amount as props (typed as `MoneyProps` in `-core`): the raw minor units and currency, the formatted string (the engine's `MoneyFormatter`, with U+2212 for a negative amount) and a tone. `MoneyPresenter::MINUS` is that minus sign.

| Parameter | Type | Description |
| --- | --- | --- |
| `$amount` | `int\|null` | The amount in minor units; `null` returns `null`. |
| `$currency` | `string\|null` | The currency; the store's base currency when `null`. |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |
| `$neutral` | `bool` | Never tone a negative amount. |

**Returns:** `array{amount: int, currency: string, formatted: string, tone: string|null}|null`

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Presenters\MoneyPresenter;

$props = [ 'total' => MoneyPresenter::present( $order->total_amount, $order->currency ) ];
```

### `MoneyPresenter::format()`

```php
public static function format( int $amount, string $currency, ?string $locale = null ): string
```

Formats an amount as the admin shows it.

| Parameter | Type | Description |
| --- | --- | --- |
| `$amount` | `int` | The amount in minor units. |
| `$currency` | `string` | The currency. |
| `$locale` | `string\|null` | The locale; the app locale when `null`. |

**Returns:** `string`

**Since:** 1.0.0

### `TimePresenter::present()`

```php
public static function present( ?DateTimeInterface $time ): ?array
```

A moment as props (typed as `TimeProps` in `-core`): the ISO value for `<time datetime>`, a relative time ("3 hours ago") and the full localized date in the store's time zone. `null` for no time.

| Parameter | Type | Description |
| --- | --- | --- |
| `$time` | `DateTimeInterface\|null` | The moment. |

**Returns:** `array{iso: string, relative: string, full: string}|null`

**Since:** 1.0.0

### `StatusBadgePresenter::present()`

```php
public static function present( string $type, ?string $value ): ?array
```

A status as badge props (typed as `StatusBadgeProps` in `-core`). The label and color come from `StatusPresenter` and pass through the `ap.ecommerceAdminInertia.statusBadge` filter; a `#rrggbb` color is sent as `hex` with a neutral badge color. `null` for an empty status. `StatusBadgePresenter::COLORS` lists the design system's badge colors.

| Parameter | Type | Description |
| --- | --- | --- |
| `$type` | `string` | `system`, `payment`, `fulfillment`, `review` or `shipment`. |
| `$value` | `string\|null` | The status value. |

**Returns:** `array{type: string, value: string, label: string, color: string, hex: string|null, typeLabel: string}|null`

**Since:** 1.0.0

### `StatusBadgePresenter::substatus()`

```php
public static function substatus( ?OrderSubstatus $substatus ): ?array
```

A sub-status badge: a neutral badge with the merchant's color as its dot.

| Parameter | Type | Description |
| --- | --- | --- |
| `$substatus` | `OrderSubstatus\|null` | The sub-status. |

**Returns:** `array{type: string, value: string, label: string, color: string, hex: string|null, typeLabel: string}|null`

**Since:** 1.0.0

## Middleware

Every admin route runs `admin.middleware` and then these three middleware. Add them to your own admin routes (a satellite's panel writes, for example) to get the same access check, throttling and Inertia setup. The package registers each under an alias, but its own routes name them by class, because ecommerce-admin-livewire registers the same `ecommerce-admin.*` aliases; do the same. See [Routes](routes.md) for where each runs.

| Class | Alias constant | Alias | What it does |
| --- | --- | --- | --- |
| `Http\Middleware\EnsureAdminAccess` | `ALIAS` | `ecommerce-admin.access` | Lets a user in only when they hold the permission of at least one nav entry ([`AdminNav::canAccess()`](#adminnavcanaccess)), whether or not its route is registered. Each screen still authorizes its own ability. |
| `Http\Middleware\ThrottleAdminMutations` | `ALIAS` | `ecommerce-admin.throttle` | Counts every write (any method but GET, HEAD and OPTIONS) against the engine's `ecommerce.admin.mutate` limiter, except routes with the `ecommerceAdminRead` default (`READ_DEFAULT`); nothing is counted when that limiter isn't defined. Over the limit, an Inertia request goes back with an error toast; other requests get a 429 with `Retry-After` and `{ message, retry_after }`. |
| `Http\Middleware\HandleAdminInertiaRequests` | `ALIAS` | `ecommerce-admin.inertia` | Extends Inertia's middleware: renders admin pages into the admin's root view (`inertia.root_view`) and shares the `ecommerceAdmin` prop. Added last to the group, so it runs after any Inertia middleware the host has. |

Public members besides `handle()`:

| Member | Description |
| --- | --- |
| `ThrottleAdminMutations::LIMITER` | `ecommerce.admin.mutate`, the engine's limiter name. |
| `ThrottleAdminMutations::READ_DEFAULT` | `ecommerceAdminRead`, the route default that marks a write-method route as a read, such as a POST that only builds a CSV export. |
| `ThrottleAdminMutations::__construct( RateLimiter $limiter )` | Creates the middleware. |
| `ThrottleAdminMutations::onlyReads( Request $request ): bool` | Whether a request only reads, and so is not counted. |
| `ThrottleAdminMutations::tooManyRequests( Request $request, int $retryAfter ): Response` | The response for a request over the limit. |
| `ThrottleAdminMutations::message( int $retryAfter ): string` | The message shown when the limit is reached. |
| `HandleAdminInertiaRequests::rootView( Request $request ): string` | The root view admin pages render into. |
| `HandleAdminInertiaRequests::share( Request $request ): array` | The props shared with every admin page: the host's, plus `ecommerceAdmin` from [`SharedProps::resolve()`](#sharedpropsresolve). |

```php
use App\Http\Controllers\Admin\LoyaltyController;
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
	->post( 'loyalty/{order}/reset', [ LoyaltyController::class, 'reset' ] )
	->name( 'loyalty.reset' );
```

## Service provider

`ArtisanPackUI\EcommerceAdminInertia\EcommerceAdminInertiaServiceProvider` registers the package with the engine's `SatelliteRegistry` first. When the satellite has been uninstalled, nothing else is wired: no views, routes, commands or hooks. `register()` merges the config and binds the registries, seeded with the built-ins below; `boot()` registers the publish tags, views, commands, routes and the cms-framework menu.

## Service provider constants

| Constant | Value | Meaning |
| --- | --- | --- |
| `VERSION` | `1.0.0` | The version reported to the engine. The Composer package and the `-core`, `-react` and `-vue` npm packages share it. |
| `PACKAGE_NAME` | `artisanpack-ui/ecommerce-admin-inertia` | The Composer package name |
| `CONFIG_KEY` | `artisanpack.ecommerce-admin-inertia` | The config key (see [Configuration](configuration.md)) |
| `VIEW_NAMESPACE` | `ecommerce-admin-inertia` | The view namespace |
| `LANG_NAMESPACE` | `ecommerce-admin` | The folder under `lang/vendor` a host's translation overrides live in. Shared with ecommerce-admin-livewire, so one set of overrides serves both admins. |
| `ORDER_PANELS` | See below | The built-in order panels, as `key => [ column, position, props provider ]` |
| `CUSTOMER_TABS` | See below | The built-in customer tabs, as `key => [ label, position, props provider, ability ]` |
| `PRODUCT_TYPE_PANELS` | See below | The built-in product type panels, as `type => [ panel class, client component ]` |

Built-in order panels (each panel's client component has the same key):

| Key | Column | Position | Props provider |
| --- | --- | --- | --- |
| `fulfillment` | `main` | 10 | `FulfillmentPanelPresenter::present` |
| `refunds` | `main` | 20 | `RefundsPanelPresenter::present` |
| `edits` | `main` | 30 | `EditPanelPresenter::present` |

Built-in customer tabs (each tab's client component has the same key):

| Key | Label | Position | Props provider | Ability |
| --- | --- | --- | --- | --- |
| `orders` | Orders | 10 | `OrdersTabPresenter::present` | `order.viewAny` |
| `addresses` | Addresses | 20 | `AddressesTabPresenter::present` | None |
| `notifications` | Notification preferences | 30 | `PreferencesTabPresenter::present` | None |
| `notes` | Notes | 40 | `NotesPresenter::present` | None |
| `activity` | Activity | 50 | `CustomerPresenter::timeline` | None |

Built-in product type panels:

| Type | Panel class | Client component |
| --- | --- | --- |
| `simple` | None | None |
| `variable` | `VariablePanel` | `variable` |
| `digital` | `DigitalPanel` | `digital` |
| `grouped` | `ChildrenPanel` | `children` |
| `bundled` | `ChildrenPanel` | `children` |

### `EcommerceAdminInertiaServiceProvider::satelliteDescriptor()`

```php
public static function satelliteDescriptor(): array
```

The descriptor this package registers with the engine's `SatelliteRegistry`. The admin owns no tables, columns, migrations, meta namespaces or product types, so it ships no uninstaller.

**Returns:** `array<string, mixed>`: `package_name`, `version`, `label` ("Admin (Inertia)"), `migration_paths` (empty), `config_keys` (`[ 'artisanpack.ecommerce-admin-inertia' ]`), `meta_namespaces`, `tables`, `columns` and `product_types` (all empty).

**Since:** 1.0.0

## Testing

A helper for your own feature tests and stories.

## DemoStore

`ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore` seeds the same small demo store every time: it runs the engine's `ecommerce:seed-demo` with a fixed size and random seed. The package's feature tests, the React and Vue stories and the cross-stack parity checks all seed it, so a screen shows the same rows in every stack.

| Constant | Value | Meaning |
| --- | --- | --- |
| `OPTIONS` | `[ '--products' => 12, '--orders' => 15, '--seed' => 46, '--force' => true ]` | The `ecommerce:seed-demo` options |

### `DemoStore::seed()`

```php
public static function seed( bool $fresh = false ): void
```

Seeds the demo store into an empty store.

| Parameter | Type | Description |
| --- | --- | --- |
| `$fresh` | `bool` | Empty the engine's tables first. |

**Returns:** `void`. Throws `RuntimeException` when the seeder fails.

**Since:** 1.0.0

```php
use ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore;

beforeEach( function (): void {
	DemoStore::seed( fresh: true );
} );
```

## Screen helpers

These public, final classes hold the logic of particular built-in screens. They are public and stable, but most apps never call them; they're listed so nothing public goes undocumented. Every method is static unless marked, and every entry is **Since:** 1.0.0.

### `AuthorizesEcommerce`

`Http\Controllers\Concerns\AuthorizesEcommerce` is a trait for admin controllers whose checks answer 403 with the admin's message. All its methods are protected.

| Method | Description |
| --- | --- |
| `authorizeEcommerce( string $ability, object\|string $subject ): void` | Authorizes a policy ability (such as `update`) on a model or model class, or answers 403. |
| `authorizeEcommerceAbility( string $ability, mixed $subject = null ): void` | Authorizes an engine ability (`{resource}.{action}`), or answers 403. |
| `canEcommerce( string $ability, object\|string $subject ): bool` | Whether the user may do a policy ability on a subject. |
| `denyEcommerce(): never` | Answers 403. |
| `actorId(): ?int` | The current user's id, or `null`. |

### Money and currencies

| Method | Description |
| --- | --- |
| `MinorUnits::subunit( string $currency ): int` | The currency's number of decimals. |
| `MinorUnits::toDecimal( int $value, int $scale, bool $trimZeros = false ): string` | A scaled integer as a plain decimal string (123456, 2 → `1234.56`). |
| `MinorUnits::fromDecimal( string $input, int $scale ): ?int` | Parses a decimal string into a scaled integer (`1,234.5`, 2 → 123450). |
| `MinorUnits::toMajor( int $minor, string $currency ): string` | Minor units as a major-unit string (1050 USD → `10.50`). |
| `MinorUnits::convertWithRateE8( int $minor, string $from, string $to, int $rateE8 ): int` | Converts an amount with an order's snapshot rate (`fx_rate_to_base_e8`). |
| `MinorUnits::toMinor( string $major, string $currency ): ?int` | Parses a major-unit amount into minor units (`10.5` USD → 1050). |
| `StoreCurrencies::base(): string` | The store's base currency. |
| `StoreCurrencies::enabled( ?Product $product = null ): array` | The currencies the product form offers a price row for. |

`MinorUnits::PERCENT_SCALE` is `7`, the scale percentages are stored at.

### Formatting and options

| Method | Description |
| --- | --- |
| `ControlOptions::from( ?iterable $options ): array` | Maps option arrays onto the design system's `{ value, label, description?, disabled? }` shape. |
| `Countries::name( string $code, ?string $locale = null ): string` | A country's localized name, or the code when unknown. |
| `Countries::options( ?string $locale = null ): array` | Country options sorted by localized name. `Countries::CODES` lists the ISO 3166-1 alpha-2 codes. |
| `ShippingMethods::options( ?string $current = null ): array` | The shipping methods an order screen may pick, as options. |
| `ShippingMethods::label( mixed $key ): string` | A method key's label. |
| `StatusPresenter::present( string $type, string $value ): array` | The label and color for a status value. `StatusPresenter::TYPES` lists the status types. |
| `StatusPresenter::typeLabel( string $type ): string` | The visually hidden prefix that names a status type, such as "Payment status:". |
| `StatusPresenter::statuses( string $type ): array` | The known values for a type, as `value => [ label, color ]`. |
| `UserNames::for( array $ids ): array` | Names by user id; ids without a user or name are left out. |
| `UserNames::label( ?int $id, array $names ): string` | The display name for one user id, or "User #id". |
| `RowKeys::make(): string` | A new row key for an editable list. `RowKeys::KEY` is `_uid`. |
| `RowKeys::tag( array $row ): array` | The row with a key, keeping the one it has. |
| `RowKeys::tagAll( array $rows ): array` | Every row tagged; non-array rows kept as they are. |
| `RowKeys::of( mixed $row, int\|string $index ): string` | The React or Vue key for a row: its key, or its position. |
| `Html::clean( ?string $html ): string` | Cleans rich text with the security package's `kses()`, using `Html::KSES_CONFIG`. |
| `ColorContrast::isAvailable(): bool` | Whether the accessibility package is installed. |
| `ColorContrast::fake( ?bool $available ): void` | Forces detection on or off for tests; `null` restores it. |
| `ColorContrast::badgeTextColor( string $hex ): string` | Black or white, whichever contrasts more with `$hex`. |
| `ColorContrast::warning( mixed $hex ): ?string` | The low-contrast warning for a color, or `null` when it passes. Constants: `MIN_RATIO` (4.5), `NON_TEXT_MIN_RATIO` (3.0), `LIGHT_SURFACE` (`#FAFCFE`), `DARK_SURFACE` (`#191D22`). |
| `ColorContrast::safeHex( mixed $color ): string` | A color safe to print into an attribute. |
| `IconChoices::isAvailable(): bool` | Whether `artisanpack-ui/icons` is installed. `IconChoices::PROBE` is the class it checks. |
| `IconChoices::fake( ?bool $available ): void` | Forces detection on or off for tests; `null` restores it. |
| `IconChoices::options( ?string $current = null ): array` | Icon options, sorted by name, keeping `$current`. |
| `IconChoices::resolvedName( string $name ): string` | The blade-icons name for `$name`. |
| `IconChoices::exists( ?string $name ): bool` | Whether blade-icons can render `$name`. |

### Charts and reports

| Method | Description |
| --- | --- |
| `ChartGeometry::niceNumber( float $value, bool $round ): float` | Heckbert's nice number: 1, 2, 5 or 10 times a power of ten. |
| `ChartGeometry::ticks( int\|float $min, int\|float $max ): array` | The y-axis values. |
| `ChartGeometry::formatValue( int\|float $value, array $options = [] ): string` | A value as the tooltip prints it. |
| `ChartGeometry::formatTicks( array $ticks, array $options = [] ): array` | The y-axis labels. |
| `ChartGeometry::color( int $index ): int` | The series color number, 1 to 6. |
| `ChartGeometry::compute( array $series, array $options = [] ): array` | Everything a line or area chart draws. Constants: `WIDTH` (520), `HEIGHT` (220), `COLORS` (6), `LIMIT`, `MIN_STEP`. |
| `ChartGeometry::toFixed( int\|float $value, int $digits ): string` | A number with fixed decimals, as JavaScript's `toFixed()`. |
| `ReportPresenter::salesMetricLabels(): array` | Labels for the sales metrics (`SALES_METRICS`; `DEDUCTIONS` and `LOWER_IS_BETTER` mark the special ones). |
| `ReportPresenter::table( string $report, array $result ): array` | A report's table: columns, rows and a totals row. |
| `ReportPresenter::tableHook( string $report ): string` | The name of a report's table filter. |
| `ReportPresenter::kpis( string $report, array $result ): array` | Headline numbers with the previous period's value and the change. |
| `ReportPresenter::tone( string $key, ?float $change ): ?string` | Whether a KPI's change is good, bad or flat news. |
| `ReportPresenter::chart( string $report, array $result, string $metric = 'net' ): ?array` | A report's chart. |
| `ReportPresenter::plot( array $chart, string $currency ): array` | The plot of a chart over time. |
| `ReportPresenter::bars( array $chart, string $currency ): array` | The rows of a ranked bar chart. |
| `ReportPresenter::chartText( string $text ): string` | Store data as plain chart text. |
| `ReportPresenter::csv( array $table, string $currency ): array` | The table as CSV rows. |
| `ReportPresenter::plain( mixed $value, string $type, string $currency ): string` | A cell as plain text. |
| `ReportPresenter::periodLabel( string $period, string $interval ): string` | A period key as a short label. |
| `ReportPresenter::intervalLabel( string $interval ): string` | An interval as a word. |

### Rules and settings

| Method | Description |
| --- | --- |
| `RuleBuilder::present( array $lists, array $stored ): array` | The rule builder prop (typed as `RuleBuilderProps` in `-core`). Constants: `MAX_RULES` (20), `MAX_CONFIG_JSON` (20000). |
| `RuleBuilder::summary( array $lists, array $rows ): string` | The plain-language summary of a set of rows. |
| `RuleBuilder::preview( array $lists, mixed $input ): array` | The summary preview for unsaved rows. |
| `RuleBuilder::rows( array $input, array $lists ): array` | The rows of the declared lists, as `{ type, config }`, unvalidated. |
| `RuleBuilder::validate( mixed $input, array $lists, string $prefix = 'rules' ): array` | Validates posted rows and returns the rules to store. |
| `RuleBuilder::typeLabels( string $registry ): array` | A registry's entries, key => label. |
| `RuleSummary::promotion( array $conditions, array $actions ): string` | Summarizes a promotion. Constants: `MAX_NAMES` (3), `MAX_VALUES` (500). |
| `RuleSummary::conditions( array $conditions ): string` | Summarizes a set of conditions on their own. |
| `RuleSummary::describe( string $registry, string $type, array $config ): string` | Describes one row as a lower-case phrase. |
| `RuleSummary::join( array $parts, string $conjunction ): string` | Joins phrases as "a, b and c". |
| `SettingsForm::field( string $key ): string` | The form field name for a setting key (dots become `__`). |
| `SettingsForm::definitions( string $group ): array` | A group's settings that have a form field of their own. |
| `SettingsForm::values( string $group ): array` | A group's current values in form shape. |
| `SettingsForm::formValue( SettingDefinition $definition, mixed $value ): mixed` | One value in form shape. |
| `SettingsForm::submitted( string $group, array $form ): array` | The submitted form in the shape the settings repository stores. |
| `SettingsForm::displayValue( SettingDefinition $definition, mixed $value ): ?string` | A setting value as staff read it. |

### Orders

| Method | Description |
| --- | --- |
| `OrderItems::name( OrderItem $item ): string` | An item's name from its snapshot, or "Item #id". |
| `OrderItems::options( OrderItem $item ): array` | An item's options as "Label: value" lines. |
| `OrderItems::customerName( Order $order ): ?string` | The customer's full name, or `null`. |
| `OrderItems::sameAddress( mixed $billing, mixed $shipping ): bool` | Whether two addresses hold the same non-blank parts. |
| `OrderItems::names( Order $order, array $snapshot = [] ): array` | The order's item names, keyed by item id. |
| `Orders\Fulfillment::unshippableReason( Order $order ): ?string` | Why the order can't ship, or `null`. |
| `Orders\Fulfillment::shipment( Order $order, int $shipmentId ): ?Shipment` | A shipment on the order. |
| `Orders\Fulfillment::labelProviders(): array` | The installed label providers, key => label. |
| `Orders\OrderEdits::blockedReason( Order $order ): ?string` | Why the order can't be edited, or `null`. |
| `Orders\OrderEdits::fulfillmentStarted( Order $order ): bool` | Whether fulfillment has started (only addresses can change then). |
| `Orders\OrderEdits::addressDraft( mixed $address ): array` | An address as an editor draft. |
| `Orders\OrderEdits::draft( Order $order ): array` | The editor's starting draft. |
| `Orders\OrderEdits::validatedEdit( Order $order, array $draft ): array` | Validates a draft and builds the engine's edit. |
| `Orders\OrderEdits::editHash( Order $order, array $edit ): string` | A tamper-evident hash tying an apply to its preview. |
| `Orders\OrderEdits::newLine( Order $order, Product $product, ?ProductVariant $variant, int $quantity ): ?array` | A product to add, priced in the order's currency. |
| `Orders\OrderEdits::resolveNewItem( Order $order, array $chosen ): ?array` | An added item from the draft, priced. |
| `Orders\OrderEdits::presentNewLine( Order $order, ?array $line ): array` | How an added line is shown. |
| `Orders\OrderEdits::variantOptions( Order $order ): array` | The variants of each item's product. |
| `Orders\OrderEdits::productVariantOptions( int $productId ): array` | A product's variants as options. |
| `Orders\OrderEdits::describeDiff( array $diff, array $names, string $currency ): array` | An edit diff as readable lines. |
| `Orders\Refunds::refundable( Order $order ): int` | How much can still be refunded. |
| `Orders\Refunds::refundedAmounts( Collection $items ): array` | The amount refunded on each item. |
| `Orders\Refunds::refundedUnits( Collection $items ): array` | The units refunded on each item. |
| `Orders\Refunds::gateway( Order $order ): ?PaymentGateway` | The order's payment gateway. |
| `Orders\Refunds::supportsPartial( Order $order ): bool` | Whether the gateway can refund part of an order. |
| `Orders\Refunds::gatewayProblem( Order $order, ?PaymentGateway $gateway ): ?string` | Why the order can't be refunded here, or `null`. |
| `Orders\Refunds::failureMessages( Order $order, Collection $refunds ): array` | The gateway's error for each failed refund. |
| `Orders\Refunds::validatedLines( Order $order, PaymentGateway $gateway, array $input ): array` | Validates a requested refund into the engine's lines. |
| `Orders\StatusTransitions::targets( Order $order ): array` | The statuses the order may move to by hand. |
| `Orders\StatusTransitions::options( Order $order ): array` | The target statuses as options. |
| `Orders\StatusTransitions::substatusOptions( Order $order, Collection $substatuses ): array` | The sub-statuses as options. |
| `Orders\StatusTransitions::boardWarnings( Order $order, string $status ): array` | The boards whose column a status would not fit. |
| `Orders\StatusTransitions::substatusMismatch( OrderSubstatus $substatus, Order $order ): string` | Why a sub-status doesn't fit the order's status. |
| `Orders\StatusTransitions::presentCancellation( OrderCancellationSummary $summary ): array` | What a cancel would do, for the confirmation dialog. |
| `Orders\StatusTransitions::label( string $status ): string` | A system status's label. |

### Catalog and inventory

| Method | Description |
| --- | --- |
| `Products\ProductForm::__construct( ?Product $product, array $data )` | Creates the product form for a product (or `null` when creating) and the submitted data. |
| `ProductForm::statuses(): array` | The product statuses. |
| `ProductForm::statusLabel( string $status ): string` | A status's label. |
| `ProductForm::typeLabel( string $type ): ?string` | A product type's label, or `null` when the type isn't installed. |
| `ProductForm::tabLabels( ?string $panelLabel = null ): array` | The tab labels. |
| `ProductForm::tabFor( string $field ): string` | The tab a field is on. |
| `ProductForm::errorTabs( array $fields ): array` | The tabs that have errors, in tab order. |
| `ProductForm::formField( string $field, array $priceRowIndex = [] ): string` | The form field a product service error belongs to. |
| `ProductForm::isReadOnly( Product $product, ?Authenticatable $user ): bool` | Whether a product opens read-only. |
| `ProductForm::values( ?Product $product ): array` | The form's starting values. |
| `ProductForm::stockToken( Product $product, int $quantityLoaded, array $variantStock ): string` | The one-time token a stock-changing save spends. |
| `ProductForm::priceRow( string $currency, ?ProductPrice $row, bool $scheduled ): array` | A price row. |
| `ProductForm::panelState( string $type, ?Product $product ): array` | A type's panel state for a product. |
| `ProductForm::messages(): array` | Custom validation messages. |
| `ProductForm::attributes(): array` | The fields' names in messages. |
| `ProductForm->type(): string` | The type the form saves. |
| `ProductForm->panelClass(): ?string` | The type's panel class. |
| `ProductForm->rules(): array` | The validation rules. |
| `ProductForm->save( array $validated ): ?Product` | Saves the product and its panel in one transaction. |
| `ProductForm->stockChanged(): bool` | Whether a saved product's stock is being changed. |
| `ProductForm->tracksStock(): bool` | Whether the type keeps stock of its own. |
| `ProductForm->canAdjustStock(): bool` | Whether the user may change the product's stock. |
| `ProductCsv::columns(): array` | Every product CSV column, keyed by name, with its label. |
| `ProductCsv::currencies(): array` | The store's enabled currencies. |
| `ProductCsv::guessMapping( array $headers ): array` | Suggests a column for each CSV header. |
| `ProductCsv::exportRows( Builder $products ): Generator` | The export rows for a product query, header first. |
| `ProductCsv::check( array $row, array &$context ): array` | Checks one mapped row without writing. |
| `ProductCsv::preload( array $rows, array &$context ): void` | Loads what a dry run of the rows looks up. |
| `ProductCsv::apply( array $row, ?Authenticatable $user, array &$warnings = [] ): string` | Writes one mapped row through the engine's `ProductService`. |
| `ProductCsv::label( array $row ): string` | A label for a row in reports. |
| `ProductImports::lockKey( string $id ): string` | The cache lock that keeps one worker per import. |
| `ProductImports::create( int\|string $userId, string $path, string $fileName, array $headers, int $total ): array` | Starts an import from an uploaded file. |
| `ProductImports::find( string $id ): ?array` | An import's state. |
| `ProductImports::findFor( string $id, int\|string\|null $userId ): ?array` | An import, when it belongs to the user. |
| `ProductImports::latestUnfinishedFor( int\|string\|null $userId ): ?array` | The user's most recent unfinished import. |
| `ProductImports::prune(): int` | Deletes inactive imports older than `KEEP_DAYS` (7); returns how many. |
| `ProductImports::isStale( array $state ): bool` | Whether an import is inactive and old. |
| `ProductImports::isAbandoned( array $state ): bool` | Whether a queued or running import has stopped. |
| `ProductImports::failIfAbandoned( array $state ): array` | Marks an abandoned import failed. |
| `ProductImports::save( array $state ): array` | Writes an import's state. |
| `ProductImports::withSource( array $state, callable $read ): mixed` | Calls `$read` with a local path to the source file. |
| `ProductImports::hasSource( array $state ): bool` | Whether the source file is still there. |
| `ProductImports::deleteSource( array $state ): void` | Deletes the uploaded file, keeping the state. |
| `ProductImports::delete( array $state ): void` | Deletes an import entirely. |
| `ProductImports::dispatch( array $state ): array` | Queues the rows from the resume point on. |
| `ProductImports::errorsCsv( array $state ): string` | The failed rows as CSV. |
| `ProductImports::mapRow( array $row, array $mapping ): array` | Maps a CSV row through the import's mapping. |
| `ProductImports::disk(): Filesystem` | The imports disk. Other constants: `DIRECTORY`, `ACTIVE`, `ABANDONED_GRACE_SECONDS`. |
| `ProductMedia::libraryInstalled(): bool` | Whether `artisanpack-ui/media-library` is installed. |
| `ProductMedia::fake( ?bool $installed ): void` | Forces detection for tests; `null` restores it. |
| `ProductMedia::mediaUrl( ?int $mediaId, string $size = 'thumbnail' ): ?string` | A media-library item's URL. |
| `ProductMedia::imageUrl( ProductImage $image, string $size = 'thumbnail' ): ?string` | A gallery image's URL. |
| `ProductMedia::featured( Product $product, string $size = 'thumbnail' ): ?array` | The product's featured image (`url`, `alt`). |
| `ProductMedia::featuredMany( iterable $products, string $size = 'thumbnail' ): array` | `featured()` for a page of products, keyed by id. |
| `ProductMedia::mediaUrls( array $ids, string $size = 'thumbnail' ): array` | Media-library URLs for several items. |
| `ProductMedia::safeUrl( mixed $url ): ?string` | An http(s) URL, or `null`. |
| `DigitalDisks::allowed(): array` | The engine's allowed digital disks. |
| `DigitalDisks::default(): string` | The default digital disk. |
| `DigitalDisks::options(): array` | The allowed disks as options. |
| `DigitalDisks::relativePath(): Closure` | A rule: a path inside the disk. |
| `DigitalDisks::fakeMediaDisks( ?array $disks ): void` | Pretends media items live on these disks, for tests. |
| `DigitalDisks::fakeViewableMedia( ?array $ids ): void` | Pretends the user may view only these media ids, for tests. |
| `DigitalDisks::canViewMedia( int $id ): bool` | Whether the user may view a media item. |
| `DigitalDisks::viewableMedia( array $saved = [] ): Closure` | A rule: a media id the user may view. |
| `DigitalDisks::mediaDisk( int $id ): ?string` | The disk a media item is stored on. |
| `DigitalDisks::privateMedia(): Closure` | A rule: a media item stored on an allowed digital disk. |
| `StockLevels::product( InventoryItem $item ): ?Product` | The product that owns a stock row. `StockLevels::MODES` is `[ 'delta', 'set' ]`. |
| `StockLevels::label( InventoryItem $item ): string` | A stock row's label. |
| `StockLevels::sku( InventoryItem $item ): string` | A stock row's SKU. |
| `StockLevels::isReadOnly( InventoryItem $item ): bool` | Whether a stock row may not be changed. |
| `StockLevels::findStockable( string $sku ): Product\|ProductVariant\|null` | The product or variant with a SKU. |
| `StockLevels::canAdjust( ?Authenticatable $user, Product\|ProductVariant\|null $stockable ): bool` | Whether the user may adjust its stock. |
| `StockLevels::typeTracksStock( string $type ): bool` | Whether a product type keeps stock of its own. |
| `StockLevels::preload( array $skus ): array` | Loads the products, variants and stock rows a list of SKUs names. |
| `StockLevels::preloadedStockable( array $lookup, string $sku ): Product\|ProductVariant\|null` | A stockable from `preload()`. |
| `StockLevels::preloadedItem( array $lookup, Product\|ProductVariant $stockable ): ?InventoryItem` | A stock row from `preload()`. |
| `StockLevels::existingItem( Product\|ProductVariant $stockable ): ?InventoryItem` | The existing stock row of a product or variant. |
| `StockLevels::stockableLabel( Product\|ProductVariant $stockable ): string` | A product's or variant's label. |
| `StockLevels::stockableIsReadOnly( Product\|ProductVariant $stockable ): bool` | Whether its stock may not be changed. |
| `StockLevels::adjust( InventoryItem $item, string $mode, int $quantity, string $reason ): array` | Changes the quantity on hand. |
| `StockLevels::updateSettings( InventoryItem $item, array $settings ): void` | Changes a stock row's settings. |
| `Inventory\BulkStockAdjustment::__construct( UploadedFile $file, string $mode, string $reason, ?Authenticatable $user )` | Plans a "Bulk adjust from CSV" for a file. |
| `BulkStockAdjustment::maxRows(): int` | The most rows a file may hold (`imports.max_rows`). |
| `BulkStockAdjustment->tokenSubject(): string` | The subject the apply token is bound to. |
| `BulkStockAdjustment->report(): array` | The check's report (typed as `InventoryBulkReport` in `-core`). |
| `BulkStockAdjustment->apply(): array` | Applies the valid rows. |
| `KanbanBoards::plainText( string $text ): string` | Trims a board or column name and drops control characters. Constants: `KANBAN_PACKAGES`, `BOARD_ROUTE`, `KEY_PATTERN`. |
| `KanbanBoards::makeDefault( KanbanBoard $board ): void` | Makes a board the only default board. |
| `KanbanBoards::ensureDefault(): ?KanbanBoard` | Leaves exactly one default board when any exists. |
| `KanbanBoards::successor( KanbanBoard $board ): ?KanbanBoard` | The board that becomes the default when one is deleted. |
| `KanbanBoards::deleteLeavesNoActiveDefault( KanbanBoard $board ): bool` | Whether deleting a board would leave no active default. |
| `KanbanBoards::writePositions( string $model, array $ids ): void` | Writes ids as positions in one transaction. |
| `KanbanBoards::swap( array $ids, int $id, int $offset ): ?array` | Swaps an id with its neighbour. |
| `KanbanBoards::flattenConditions( mixed $tree ): ?array` | Reads a condition tree as a flat list. |
| `KanbanBoards::complexJson( mixed $tree ): ?string` | A condition tree the rule builder can't show, as JSON. |
| `KanbanBoards::widgetLabels(): array` | Registered card widgets, key => label. |
| `KanbanBoards::triggerLabels(): array` | Registered automation triggers, key => label. |
| `KanbanBoards::substatusOptions(): array` | Sub-status options grouped by system status. |
| `KanbanBoards::boardUrl( KanbanBoard $board, array $query = [] ): ?string` | A board's URL, or `null` without a kanban satellite. |
| `KanbanBoards::kanbanInstalled(): bool` | Whether a kanban board satellite is installed and active. |

### Tax, webhooks, notifications and files

| Method | Description |
| --- | --- |
| `TaxRateCsv::check( array $row, array $classKeys ): array` | Checks one tax rate CSV row. Constants: `COLUMNS`, `REQUIRED_COLUMNS`, `MAX_PRIORITY`. |
| `TaxRateCsv::matchKey( array\|TaxRate $rate ): string` | The key a row and an existing rate are matched on. |
| `TaxRateCsv::existing( array $countries ): array` | Existing rates in the given countries, by match key. |
| `TaxRateCsv::export( Builder $query, ?int $limit = null ): string` | The CSV for a query's rates. |
| `TaxRateCsv::sample(): string` | A sample file. |
| `TaxRateCsv::ubps( string $percent ): ?int` | A percent as `rate_ubps`. |
| `TaxRateImport::maxRows(): int` | The most rows an import may have. Constants: `MAX_UPLOAD_KB` (2048), `REPORT_ROWS` (100), `FIELD` (`rates_csv`). |
| `TaxRateImport::subject( UploadedFile $file ): string` | The subject an import's action token is bound to (the file's hash). |
| `TaxRateImport::plan( UploadedFile $file, ?Authenticatable $user ): array` | The checked, matched rows of an uploaded CSV. |
| `TaxRateImport::report( array $plan ): array` | The dry-run report of a plan. |
| `TaxRateImport::apply( array $plan ): array` | Writes a plan's valid rows in one transaction. |
| `Webhooks::eventOptions( array $current = [] ): array` | The events a subscription may listen to. `Webhooks::STATUSES` lists the delivery statuses. |
| `Webhooks::eventLabel( string $event ): string` | How an event is shown. |
| `Webhooks::newSecret(): string` | A new signing secret in the engine's `whsec_` format. |
| `Webhooks::disableAfter(): int` | The consecutive failures after which the engine disables a subscription. |
| `Webhooks::disabledByEngine( WebhookSubscription $subscription ): bool` | Whether the engine switched the subscription off. |
| `Webhooks::parkedCount( WebhookSubscription $subscription ): int` | How many deliveries are parked. |
| `Webhooks::status( WebhookDelivery $delivery ): string` | A delivery's status. |
| `Webhooks::statusOptions(): array` | Status filter options. |
| `Webhooks::statusLabel( string $status ): string` | A status's label. |
| `Webhooks::statusColor( string $status ): string` | A status's badge color. |
| `Webhooks::whereStatus( Builder $query, string $status ): void` | Limits a deliveries query to one status. |
| `Webhooks::dateTime( ?DateTimeInterface $date ): string` | A date and time for the webhook screens. |
| `NotificationTemplates::syncOnce(): bool` | Syncs the notification template catalog unless done for this deploy. `CACHE_PREFIX` is its cache prefix. |
| `NotificationTemplates::sync(): void` | Syncs the catalog now. |
| `Notifications\TemplateEditor::preview( NotificationTemplate $template, string $subject, string $body, string $previewJson, int\|string\|null $userId ): array` | Renders a preview of unsaved sources, or the problems that stop it. |
| `TemplateEditor::limitError( string $subject, string $body, string $previewJson ): ?array` | The first size limit the sources or preview data break. |
| `TemplateEditor::previewData( string $previewJson ): ?array` | The preview data, or `null` when it isn't a JSON object. |
| `TemplateEditor::notAnObject(): array` | The "not a JSON object" error. |
| `TemplateEditor::errorsFrom( NotificationTemplateException $exception ): array` | An engine template error list as editor errors. |
| `TemplateEditor::messagesByField( array $errors ): array` | The errors grouped by field. |
| `TemplateEditor::errorLine( string $message ): ?int` | The line a template error points at. |
| `TemplateEditor::diagnosticsFor( array $errors, string $field ): array` | Code editor diagnostics for one field. |
| `TemplateEditor::smsSegments( string $text ): array` | How an SMS splits into messages. |
| `TemplateEditor::variableSnippets( array $paths ): array` | Each declared variable with the Twig to insert for it. |
| `TemplateEditor::hasSubject( NotificationTemplate $template ): bool` | Whether the template's channel carries a subject line. |
| `TemplateEditor::availableLocales( NotificationTemplate $template ): array` | Locales the template isn't translated into yet. |
| `Csv::headers( string $path ): array` | The headers of a CSV file. `Csv::MIMES` is `[ 'csv', 'txt' ]`. |
| `Csv::read( string $path, int $limit = PHP_INT_MAX, int $offset = 0 ): array` | Reads a CSV file into header-keyed rows. |
| `Csv::rows( string $path, int $offset = 0 ): Generator` | Streams a CSV file's data rows. |
| `Csv::uncell( string $value ): string` | Undoes `cell()`'s formula guard. |
| `Csv::withLocalUpload( UploadedFile $file, callable $read ): mixed` | Calls `$read` with a local path to an upload. |
| `Csv::build( array $headers, iterable $rows ): string` | Builds CSV text. |
| `Csv::cell( mixed $value ): string` | Makes a value safe for a CSV cell (guards against formula injection). |
| `Subjects::typeOf( Model $subject ): ?string` | The short subject type (`order`, `customer`, `product`, `promotion`) of a model. Constants: `TYPES`, `PATTERN`. |
| `Subjects::find( string $type, int\|string $id, array $allowed ): Model` | Finds a subject by type and id, or fails with a 404. |
