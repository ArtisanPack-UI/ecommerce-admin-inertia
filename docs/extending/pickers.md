---
title: Pickers
menu_order: 90
meta_description: Make your own records pickable in the Inertia ecommerce admin, and send the core product, variant, customer, category and tag pickers to your panels.
---

# Pickers

Pickers are searchable selects for records: products, variants, customers, categories and tags. Each picker type has a source in `ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry`. Add a source to make your own records pickable, or send a core picker's props to your own panel or tab.

## Core picker types

| Type | Source | Ability to search |
| --- | --- | --- |
| `product` | `ProductPickerSource` | `product.viewAny` |
| `variant` | `VariantPickerSource` | `product.viewAny` |
| `customer` | `CustomerPickerSource` | `customer.viewAny` |
| `category` | `CategoryPickerSource` | `product.viewAny` |
| `tag` | `TagPickerSource` | `product.viewAny` |

The sources live under `ArtisanPackUI\EcommerceAdminInertia\Pickers\`.

## How a picker works

A picker is two pieces:

1. **Its props, built on the server.** `Support\Pickers::field( $type, $selected, $excluded )` returns a `PickerFieldProps`: the type, whether a source serves it (`available`), the URL to search (`searchUrl`) and the first options. Put it in your page's or panel's props.
2. **Searches as the user types.** The client calls `GET searchUrl` with `search`, `selected[]` and `exclude[]`. The admin's `pickers.search` route (`pickers/{type}`) answers `{ options }` (`PickerSearchResponse`).

Both put the selected records first, so a selection keeps its labels whatever the search returns, then up to `Pickers::LIMIT` (20) matches, leaving out the excluded ids. Options use the design system's shape, `{ value, label, description }` (`ControlOption` in `-core`).

## Using a picker in your panel

In your props provider, send the picker with the ids currently picked:

```php
use ArtisanPackUI\Ecommerce\Models\Order;
use ArtisanPackUI\EcommerceAdminInertia\Registries\OrderPanelRegistry;
use ArtisanPackUI\EcommerceAdminInertia\Support\Pickers;
use Illuminate\Contracts\Auth\Authenticatable;

app( OrderPanelRegistry::class )->register(
	'gift-products',
	'gift-products',
	'side',
	40,
	fn ( Order $order, ?Authenticatable $user ): array => [
		'orderId'  => $order->getKey(),
		'products' => Pickers::field( 'product', GiftLines::productIdsFor( $order ) ),
	],
);
```

Your React or Vue component draws `products` as a searchable select: it shows `options`, and as the user types it fetches `searchUrl` with the term and the current selection and swaps in the returned options. When `available` is `false`, show a notice instead: no source is registered for the type.

The rules the server applies:

- A user who may not search the source gets no options from `field()`, so the panel still renders, and a 403 from the search route.
- An unknown type also answers 403.
- The search term is cut to `Pickers::MAX_SEARCH_LENGTH` (100) characters.
- The selected ids come from the client, so only the first `PickerSource::MAX_IDS` (200) are looked up for their labels.

The picked ids your component posts back come from the browser too. Validate and authorize them in the route that saves them.

## The source interface

```php
namespace ArtisanPackUI\EcommerceAdminInertia\Pickers;

interface PickerSource
{
	/** The most ids find() is asked to label at once. */
	public const MAX_IDS = 200;

	/** The `{resource}.{action}` ability needed to search this source. */
	public function ability(): string;

	/** @return array<int, array{id: int|string, name: string, description: string|null}> */
	public function search( string $term, int $limit ): array;

	/** Options for the selected ids, so selected values keep their labels. Cap the list at MAX_IDS. */
	public function find( array $ids ): array;
}
```

An empty `$term` returns the first options. A source returns `{ id, name, description }` arrays; the admin converts them to the `{ value, label, description }` shape.

## Add a source

For an Eloquent model, extend `EloquentPickerSource`. It implements `search()` and `find()` for you; you supply the query, the search clause and the option shape. Use `whereLike()` so wildcards in the term match literally (it escapes with `EloquentPickerSource::LIKE_ESCAPE`, `!`):

```php
use ArtisanPackUI\EcommerceAdminInertia\Pickers\EloquentPickerSource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPlanPickerSource extends EloquentPickerSource
{
	public function ability(): string
	{
		return 'product.viewAny';
	}

	protected function query(): Builder
	{
		return SubscriptionPlan::query()->orderBy( 'name' );
	}

	protected function applySearch( Builder $query, string $like ): void
	{
		$this->whereLike( $query, 'name', $like );
		$this->whereLike( $query, 'code', $like, 'or' );
	}

	protected function toOption( Model $model ): array
	{
		return [
			'id'          => $model->getKey(),
			'name'        => (string) $model->getAttribute( 'name' ),
			'description' => (string) $model->getAttribute( 'code' ),
		];
	}
}
```

Register it in your service provider's `boot()`:

```php
use ArtisanPackUI\EcommerceAdminInertia\Registries\PickerSourceRegistry;

app( PickerSourceRegistry::class )->register( 'subscription-plan', new SubscriptionPlanPickerSource() );
```

Registering an existing type replaces its source. A type is a string of letters, digits, `_` and `-`, because it's part of the search route's path. Once registered, `Pickers::field( 'subscription-plan', … )` and the search route serve it like a core type.

## The registry

| Method | Returns | What it does |
| --- | --- | --- |
| `register( string $type, PickerSource $source )` | `void` | Registers or replaces a source |
| `has( string $type )` | `bool` | Whether a type is registered |
| `get( string $type )` | `?PickerSource` | The source for a type |
| `all()` | `array<string, PickerSource>` | Every source, keyed by type |

`Pickers::source( $type, $user )` returns the source only when it exists and the user holds its ability, and `Pickers::options( $type, $search, $selected, $excluded, $user )` builds the option list the search route returns. Use them when you answer searches from a route of your own.
