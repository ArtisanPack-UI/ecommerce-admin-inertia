---
title: Product Type Panels
menu_order: 50
meta_description: Give your product type its own panel on the product form, with server-side state, rules and save, and a React or Vue component.
---

# Product Type Panels

The product form has one tab for type-specific fields. `ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry` maps a product type key to the panel behind that tab. A panel has two halves:

- **The server half** is a subclass of `ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel`. It builds the panel's starting state, validates it and saves it.
- **The client half** is a React or Vue component, registered under the panel's component key in the `productTypePanels` client registry from `@artisanpack-ui/ecommerce-admin-core`, through the `HOOKS.register` action. It edits the state inside the product form.

## Server registry

```php
public function register( string $typeKey, ?string $panelClass, ?string $component = null ): void
public function forget( string $typeKey ): void
public function has( string $typeKey ): bool
public function panelClass( string $typeKey ): ?string
public function component( string $typeKey ): ?string
public function all(): array
public function present( string $typeKey, ?Product $product, ?Authenticatable $user ): ?array
```

- `$panelClass` must extend `ProductTypePanel`. Anything else, or an empty type key, throws `InvalidArgumentException`.
- `$component` is the client component key. It defaults to the type key. Types that share a panel share a key.
- Register `null` as the class to say the type needs no panel. The form shows no type tab.
- A type that isn't registered at all gets a notice on the form saying it has no settings panel here.
- `all()` returns `type => [ 'class' => …, 'component' => … ]`. `present()` builds the panel's entry in the form's props: `{ type, component, label, state, props }`, or `null` for a type with no panel.

## Built-in panels

| Type | Panel class | Component | What it edits |
| --- | --- | --- | --- |
| `simple` | None (`null`) | None | |
| `variable` | `VariablePanel` | `variable` | Attributes, values, variant generation and variants |
| `digital` | `DigitalPanel` | `digital` | Files, download limit and expiry, license keys |
| `grouped` | `ChildrenPanel` | `children` | Child products and quantities |
| `bundled` | `ChildrenPanel` | `children` | Child products and quantities |

The classes live in `ArtisanPackUI\EcommerceAdminInertia\Products\Panels`. The list is also `EcommerceAdminInertiaServiceProvider::PRODUCT_TYPE_PANELS`. Their state and props are typed in `-core` as `VariablePanelState`, `VariablePanelProps`, `DigitalPanelState`, `DigitalPanelProps`, `ChildrenPanelState` and `ChildrenPanelProps`.

## How a panel works

The panel's state lives on the client, inside the product form, and one Save button covers every tab:

1. The page sends the panel in the form's `panels` prop, keyed by type, as `ProductTypePanelProps`: `{ type, component, label, state, props }`. On the new-product form it sends every type that has a panel, so the form can switch panels when the type changes. When editing, it sends the product's own type.
2. The form starts `form.panelState` from the panel's `state`, and the client component edits it. Adding a row or generating variants only changes `panelState`. Nothing is stored until Save.
3. On Save the form posts `panelState` with the rest of the product. The request validates it with the panel's `rules()`, using its `validationAttributes()` for field names. Errors come back under `panelState.*`, so `panelState.variants.0.sku`, and the form opens the panel's tab.
4. The product is saved, then the panel's `save()` runs **in the same database transaction**. A `ProductWriteException` thrown from `save()` rolls the whole product back and reports its fields under `panelState.*`. Any other exception also rolls the save back.
5. After saving, the form redirects and the page sends fresh props, so the panel shows the saved ids.

## What you implement

```php
abstract public static function initialState( ?Product $product ): array;
abstract public static function rules( array $state, ?Product $product ): array;
abstract public static function save( Product $product, array $state ): void;

public static function validationAttributes(): array;                                     // optional: readable field names keyed by state path
public static function label(): string;                                                   // optional: the tab label (default "Type settings")
public static function props( ?Product $product, ?Authenticatable $user, array $state ): array; // optional: extra props for the client
public static function loadedStock( array $state ): array;                                // optional: for panels that keep stock
public static function changesStock( array $state ): bool;                                // optional: for panels that keep stock
```

| Method | Use |
| --- | --- |
| `initialState()` | The starting state for a product, or for a new product (`null`). Keep it to the values the client edits. |
| `rules()` | Laravel rules keyed relative to the state (`interval`, `variants.*.sku`). `$product` is `null` while creating. |
| `save()` | Writes the validated state after the product is saved, inside its transaction. |
| `validationAttributes()` | Field names for validation messages. |
| `label()` | The tab label. |
| `props()` | Whatever else the client needs to draw the panel: options, previews, limits, URLs. It gets the state the page sends. |
| `loadedStock()` | Each saved row's stock as the page opened it, `id => quantity`, for a panel that keeps stock of its own, as the variants do. The product form signs its stock token over these, so a client can't choose the quantity a stock change is measured from. |
| `changesStock()` | Whether the submitted state changes stock the panel keeps. A save that does spends the product form's stock token. |

All methods are static. A panel is never instantiated, and there is no `mount()`. The product routes have already authorized `product.view` or `product.create` to show the form, and `product.update` or `product.create` to save it. Check any extra abilities your panel needs in `props()` and `save()`.

## Example

```php
use ArtisanPackUI\Ecommerce\Models\Product;
use ArtisanPackUI\EcommerceAdminInertia\Products\Panels\ProductTypePanel;
use Illuminate\Contracts\Auth\Authenticatable;

class SubscriptionPanel extends ProductTypePanel
{
	public static function label(): string
	{
		return __( 'Subscription' );
	}

	public static function initialState( ?Product $product ): array
	{
		$plan = null === $product ? null : SubscriptionPlan::query()->where( 'product_id', $product->id )->first();

		return [
			'interval'       => $plan?->interval ?? 'month',
			'interval_count' => $plan?->interval_count ?? 1,
		];
	}

	public static function rules( array $state, ?Product $product ): array
	{
		return [
			'interval'       => [ 'required', 'in:week,month,year' ],
			'interval_count' => [ 'required', 'integer', 'min:1', 'max:24' ],
		];
	}

	public static function validationAttributes(): array
	{
		return [
			'interval'       => __( 'billing interval' ),
			'interval_count' => __( 'interval count' ),
		];
	}

	public static function save( Product $product, array $state ): void
	{
		app( SubscriptionPlanService::class )->syncFor( $product, $state );
	}

	public static function props( ?Product $product, ?Authenticatable $user, array $state ): array
	{
		return [
			'intervals' => [
				[ 'value' => 'week', 'label' => __( 'Weekly' ) ],
				[ 'value' => 'month', 'label' => __( 'Monthly' ) ],
				[ 'value' => 'year', 'label' => __( 'Yearly' ) ],
			],
		];
	}
}
```

Register it in your service provider's `boot()`:

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\ProductTypePanelRegistry;

app( ProductTypePanelRegistry::class )->register( 'subscription', SubscriptionPanel::class );
```

Then register the client component under the same key (`subscription`, the type key, since no component key was given):

```tsx
import type { ComponentType } from 'react';
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import { SubscriptionPanel } from './SubscriptionPanel';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.productTypePanels.register('subscription', SubscriptionPanel);
});
```

The component edits `form.panelState` (it starts as the panel's `state`), reads the panel's `props`, and shows errors from the page's `errors` under `panelState.*`. When the form is read-only (`readOnly` in the page props), disable every field.

The product type itself (`subscription`) is registered with the engine's `ProductTypeRegistry`. When the satellite that provides a type is uninstalled, products of that type open read-only with a warning (`typeWarning` in the page props).

## Related

- [Client hooks](client-hooks.md): `HOOKS.register` and the other client registries.
- [Pickers](pickers.md): product and category pickers for your panel.
- [PHP API reference](../reference/php-api.md)
