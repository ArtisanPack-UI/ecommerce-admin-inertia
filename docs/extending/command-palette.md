---
title: Command Palette Providers
menu_order: 30
meta_description: Add, replace or remove result sources in the Inertia ecommerce admin's command palette with SpotlightProvider classes.
---

# Command Palette Providers

Each source of command palette results is a provider implementing `ArtisanPackUI\EcommerceAdminInertia\Spotlight\SpotlightProvider`. Add or replace providers with the `ap.ecommerceAdminInertia.spotlight.providers` filter. Providers run on the server; the React and Vue palettes draw whatever groups the search route returns, so there's nothing to register on the client. For what users see, read [Command palette](../usage/command-palette.md).

## The interface

```php
namespace ArtisanPackUI\EcommerceAdminInertia\Spotlight;

use Illuminate\Contracts\Auth\Authenticatable;

interface SpotlightProvider
{
	/** The ability the user needs before the provider runs (`order.viewAny`), or null for none. */
	public function ability(): ?string;

	/**
	 * @return array<int, array{name: string, description?: string|null, link: string, icon?: string|null}>
	 */
	public function search( string $search, Authenticatable $user, int $limit ): array;
}
```

A provider may also define `label(): string`, the heading of its group in the palette ("Subscriptions"). It isn't part of the interface. Without it, the group is labeled with the provider's key in headline case (`loyalty-cards` becomes "Loyalty Cards"). The core providers' labels are fixed.

- `$search` is trimmed, capped at `ResourceQuery::MAX_SEARCH_LENGTH` (200) characters and never empty.
- Return at most `$limit` results (the `spotlight.limit` config, 5 by default, at most `AdminSpotlight::MAX_LIMIT` = 20) and run at most one query. The admin keeps only the first `$limit × 3` results a provider returns (`AdminSpotlight::RESULTS_PER_LIMIT`), which leaves room for contextual actions after a match.
- `icon` is a design-system (Lucide) icon name (`refresh-cw`), or a Heroicon name in `AdminSpotlight::HEROICON_ICONS` (`o-cube`), which the admin maps to its Lucide counterpart. Any other Heroicon name, and anything that isn't a plain lowercase name (markup included), gets no icon.
- `link` must be a relative path (not `//host`) or an `http`/`https` URL on the app's own host. Other links (`javascript:`, other hosts) are dropped.
- Results without `name` or `link` are dropped.
- Check record-level access yourself: the palette only checks `ability()`.

## The filter

```php
applyFilters( 'ap.ecommerceAdminInertia.spotlight.providers', array $providers, ?Authenticatable $user ): array
```

`$providers` is keyed by name. Values are provider instances or class names (resolved from the container). Anything that isn't a `SpotlightProvider` is dropped. The core keys, in order, are `orders`, `products`, `customers`, `promotions`, `coupons` and `actions`. Each provider with results gets its own group, in provider order, with the key as the group's `id` (`SpotlightGroup` in `-core`). The constant `AdminSpotlight::PROVIDERS_FILTER` holds the name.

## Example

```php
use ArtisanPackUI\EcommerceAdminInertia\Queries\ResourceQuery;
use ArtisanPackUI\EcommerceAdminInertia\Spotlight\SpotlightProvider;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;

class SubscriptionsProvider implements SpotlightProvider
{
	public function ability(): ?string
	{
		return 'order.viewAny';
	}

	public function label(): string
	{
		return __( 'Subscriptions' );
	}

	public function search( string $search, Authenticatable $user, int $limit ): array
	{
		return Subscription::query()
			->where( fn ( Builder $where ) => ResourceQuery::orWhereContains( $where, 'reference', $search ) )
			->visibleTo( $user )
			->limit( $limit )
			->get()
			->map( fn ( Subscription $subscription ): array => [
				'name'        => __( 'Subscription :reference', [ 'reference' => $subscription->reference ] ),
				'description' => $subscription->customer_email,
				'link'        => route( 'subscriptions.admin.show', $subscription ),
				'icon'        => 'refresh-cw',
			] )
			->values()
			->all();
	}
}
```

```php
addFilter( 'ap.ecommerceAdminInertia.spotlight.providers', function ( array $providers ): array {
	$providers['subscriptions'] = SubscriptionsProvider::class;

	return $providers;
} );
```

Apply record visibility in the query, before `limit()`. Here `visibleTo()` stands for a scope on your model that applies the same rules as its `view` policy. Filtering after the limit would drop denied rows from the few fetched, so a provider whose first matches are all hidden would show nothing even when later matches are visible.

`ResourceQuery::orWhereContains()` matches case-insensitively and treats `%`, `_` and `\` in the search text literally, as the core providers do.

To remove a core provider, `unset( $providers['coupons'] )`. To replace one, set the same key.

## The actions provider

The core `actions` provider (`ActionsProvider`) lists "New product", "New promotion" and a "Go to" action for every navigation entry the user may see. The palette shows these before the user types: they're sent in the `ecommerceAdmin.spotlight.actions` shared prop and filtered in the browser, so the search route leaves the provider out.

If you replace `actions` with your own class, or a subclass of `ActionsProvider`, it's searched like any other provider instead, and the palette has no always-on actions group. To add an action to the "Go to" list, add a [navigation entry](navigation.md).

## What the palette handles for you

- Users who can't open any admin screen get no results, and no `spotlight` shared prop.
- Each user is limited to `AdminSpotlight::SEARCHES_PER_MINUTE` (120) searches a minute.
- The search route runs the full admin middleware stack.
- `spotlight.enabled` set to `false` turns off the palette and every provider.
