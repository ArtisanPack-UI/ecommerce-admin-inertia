---
title: Advanced
menu_order: 80
meta_description: How an admin request flows, its middleware, one-time actions, registering the routes yourself, testing your app with the admin, and performance.
---

# Advanced

How the admin works inside, and what to know when you test or tune an app that runs it. The Artisan commands are in [Commands](reference/commands.md). Running the package's own test suites is covered in `CONTRIBUTING.md`.

## How a request flows

```text
GET  Route → Controller action (engine policy check)
              → presenter / query class          (reads)
              → Inertia::render( Pages::… , props )
                  → root view + ecommerceAdmin shared prop
                      → React or Vue page

POST Route → Form request (authorize + validate)
              → engine service                    (writes)
              → Toasts::success( … )
              → back( 303 )  → the GET above, with the toast
```

- **Every screen is a controller action** that renders one Inertia page by name. There are no closures in the routes, so `php artisan route:cache` works.
- **Reads go through presenters and query classes.** Presenters in `src/Inertia/Presenters/` shape a screen's props; the list screens' query classes in `src/Queries/` hold the filters, sorting and eager loading, so they are tested without rendering.
- **Writes go through form requests and engine services.** A form request checks the ability and validates; the controller calls the engine service, which owns any multi-table write, then queues a toast and redirects. Domain errors from the engine become field errors, so they arrive in the page's `errors` prop.
- **Parts of a page load on demand.** Pickers, the command palette, navigation counts, timelines, import progress and deletion confirmations are JSON routes the page calls. Real-time updates reload only the props a screen names.

Every route, with its ability, is listed in [Routes](reference/routes.md).

## Middleware

Every admin route runs `admin.middleware` (`web` and `auth` by default) and then, in this order:

| Class | Alias | Does |
|---|---|---|
| `EnsureAdminAccess` | `ecommerce-admin.access` | Lets a user in only when they hold the permission of at least one navigation entry (`AdminNav::canAccess()`); the entry's route doesn't have to be registered, so the entry needn't be visible. Anyone else gets a 403 "You do not have access to the store admin." |
| `ThrottleAdminMutations` | `ecommerce-admin.throttle` | Counts every write (anything but `GET`, `HEAD` and `OPTIONS`) toward the engine's `ecommerce.admin.mutate` limiter, 120 a minute per user by default, except routes with the `ecommerceAdminRead` default (below). |
| `HandleAdminInertiaRequests` | `ecommerce-admin.inertia` | Sets the admin's root view and shares `ecommerceAdmin`. |

Over the limit, an Inertia visit is sent back (`303`, with `Retry-After`) to the page it came from with an error toast that says when to try again; any other request gets a `429` JSON response with `message`, `retry_after` and `Retry-After`. Change the limit by redefining the engine's `ecommerce.admin.mutate` rate limiter. When it isn't defined at all, nothing is throttled.

A few `POST` routes only read (the order edit preview, rule summaries, the notification preview). They carry the route default `ThrottleAdminMutations::READ_DEFAULT` (`ecommerceAdminRead`) set to `true`, so they aren't counted. Do the same for any read-only `POST` route of your own under the admin.

The package's routes reference the middleware by class, not by alias, because ecommerce-admin-livewire registers the same `ecommerce-admin.access` and `ecommerce-admin.throttle` aliases for its own classes. Use the classes in your routes too when both admins are installed.

## One-time actions

Refunds, cancellations, shipments, order edits and confirmed bulk actions carry a one-time action token, so a double click or a replayed request runs once. `ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard` is the Inertia counterpart of the Livewire admin's `WithActionToken`:

1. The presenter mints a token for the page with `ActionGuard::issue( $context, $action, $subject )`. The token is scoped to the user, a context (the screen, such as `orders.show`), the action and an optional subject (a model or a key).
2. The client posts it back with the write.
3. The controller wraps the write in `ActionGuard::run()`.

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\ActionGuard;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

$result = ActionGuard::run(
	(string) $request->validated( 'token' ),
	'orders.show',
	'cancel',
	fn () => $cancellations->cancel( $order, $reason ),
	$order,
);

if ( null === $result ) {
	return back( 303 );
}

Toasts::success( __( 'Order canceled.' ) );
```

`run()` returns the write's result, or `null` without running anything when the token is invalid, expired (after 12 hours) or already spent; it queues a warning toast in those cases. When the write throws, the token is released so the user can retry, unless you pass a list of exception classes as `$releaseOn` and the exception isn't one of them. The exception is rethrown either way. Spent tokens are recorded in the engine's `idempotency_records` table.

> **Warning:** The token stops a double submit or a replayed request from running the write twice. It doesn't make a retry after a failed write safe. When a write completes an external effect (a gateway refund, a bought label) and then throws, `run()` releases the token by default and a retry can repeat the effect. Make such writes atomic or idempotent at the provider, or pass `$releaseOn` with only the exceptions that are known to leave nothing behind.

## Registering routes yourself

Set `admin.routes_enabled` to `false` and register the routes in your own route file. `routes/admin.php` in the package is the reference. Keep:

- the route names under `admin.route_name_prefix` (the navigation, links, palette and shared props look them up with `AdminRoutes`);
- `EnsureAdminAccess`, `ThrottleAdminMutations` and `HandleAdminInertiaRequests`, in that order, after your own middleware;
- the package's controller actions, so pages get their props and page names.

The middleware aliases are still registered when `admin.routes_enabled` is `false`. When the routes are cached, the package doesn't register them again.

## Testing your app with the admin

Admin pages are ordinary Inertia responses, so test them with Laravel's HTTP tests and Inertia's `assertInertia()`. Three things are needed in the test environment:

- the engine's tables (use `RefreshDatabase`);
- access for the signed-in user: the `ecommerce.admin` gate, or the engine abilities the screen needs;
- no Vite build: call `$this->withoutVite()`, because the root view loads the admin's entry. Since the page components live in `node_modules`, pass `false` as `component()`'s second argument (or set `inertia.testing.ensure_pages_exist` to `false`) so Inertia doesn't look for the page file.

```php
// tests/Feature/StoreAdminTest.php
use App\Models\User;
use ArtisanPackUI\EcommerceAdminInertia\Inertia\Pages;
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

uses( RefreshDatabase::class );

beforeEach( function (): void {
	$this->withoutVite();

	Gate::define( 'ecommerce.admin', fn ( User $user ): bool => true );
} );

it( 'shows the orders list to staff', function (): void {
	DemoStore::seed();

	$this->actingAs( User::factory()->create() )
		->get( route( 'artisanpack.ecommerce.admin.orders.index' ) )
		->assertOk()
		->assertInertia( fn ( Assert $page ) => $page
			->component( Pages::ORDERS_INDEX, false )
			->has( 'ecommerceAdmin.nav.sections' )
			->where( 'ecommerceAdmin.locale', 'en' ) );
} );

it( 'keeps everyone else out', function (): void {
	Gate::define( 'ecommerce.admin', fn ( User $user ): bool => false );

	$this->actingAs( User::factory()->create() )
		->get( route( 'artisanpack.ecommerce.admin.dashboard' ) )
		->assertForbidden();
} );
```

To check the toast a write queued, assert on the session before it is pulled: `->assertSessionHas( Toasts::SESSION_KEY )`. After a redirect has been followed, the toasts are in the page's `ecommerceAdmin.toasts` prop instead.

When your tests define the engine's rate limiter, many writes in one test can hit the `ecommerce.admin.mutate` limit; clear it with `RateLimiter::clear()` or raise it in the test environment.

## The demo store

`ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore::seed()` runs the engine's `ecommerce:seed-demo` with a fixed size and seed (12 products, 15 orders, seed 46), so every run produces the same rows. It is the store ecommerce-admin-livewire's browser suite uses, and the package's feature tests, the React and Vue stories and the cross-stack parity checks seed it too, so a screen shows the same data in every stack.

```php
use ArtisanPackUI\EcommerceAdminInertia\Testing\DemoStore;

DemoStore::seed();              // into an empty store
DemoStore::seed( fresh: true ); // empty the engine's tables first
```

It throws a `RuntimeException` with the seeder's output when the seeder fails. The options it passes are in `DemoStore::OPTIONS`, and they include `--force`, so only call it against a development or test database. To try the admin by hand with more data, run the engine's seeder yourself:

```bash
php artisan ecommerce:seed-demo
```

## Performance

- **Shared props are built lazily.** `ecommerceAdmin` is a closure, built only when a response includes it. Keep `ap.ecommerceAdminInertia.sharedProps` callbacks cheap, because they run on almost every admin response.
- **Navigation counts are cached** for 60 seconds per badge, so the sidebar doesn't count orders, reviews and low-stock items on every page. Actions that change a count clear the cache; call `NavBadges::flush()` after your own writes that do. The `nav` JSON route serves fresh sections without reloading the page.
- **Translations are built once per process.** `Translations::catalogue()` keeps each locale's catalog in memory for the life of the PHP process. Under Octane or another long-running worker, call `Translations::flush()` after changing translation files, or restart the workers.
- **Real-time updates are partial reloads.** A broadcast reloads only the props the screen names, not the whole page.
- **Tables are paged on the server** (`tables.per_page`, `tables.per_page_values`). CSV exports stop at `tables.export_max_rows` rows (10,000 by default) and say so; ticking rows one by one stops at `tables.max_selection`, and bigger sets use "select all matching".
- **The command palette is capped** at `spotlight.limit` results per type and 120 searches a minute per user.
- **Product imports run on the queue** (`imports.queue`), one worker per import, for up to an hour. Set the queue connection's `retry_after` above 3600 seconds. Schedule the prune command so old imports and their files don't pile up:

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command( 'ecommerce-admin-inertia:prune-imports' )->daily();
```

- **Cache your routes and config** in production as usual. The admin's routes are all controller actions.
