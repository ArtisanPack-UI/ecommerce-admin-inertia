---
title: Toasts
menu_order: 40
meta_description: Queue toasts from a controller with Toasts, how the next admin page shows them once, and how to change them in the browser.
---

# Toasts

A controller action that changes data tells the user how it went with a toast. It queues the toast and redirects; the page that loads next receives it in the `ecommerceAdmin.toasts` shared prop, and the React or Vue layout shows it. This is the Inertia counterpart of the Livewire admin's `SendsToasts`.

## Queuing a toast

`ArtisanPackUI\EcommerceAdminInertia\Support\Toasts` has one method per color, each taking a title and an optional description:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;
use Illuminate\Http\RedirectResponse;

public function update(): RedirectResponse
{
	// ... the write ...

	Toasts::success( __( 'Order updated' ) );

	return back( 303 );
}
```

| Method | Color |
|---|---|
| `Toasts::success( string $title, ?string $description = null )` | `success` |
| `Toasts::warning( string $title, ?string $description = null )` | `warning` |
| `Toasts::error( string $title, ?string $description = null )` | `error` |
| `Toasts::push( string $color, string $title, ?string $description = null )` | Any of `success`, `warning`, `error` or `info` |

There is no `info()` shortcut; use `push( 'info', … )`. Translate the title and description with `__()` before passing them: the client shows them as they are.

```php
Toasts::warning( __( 'Low stock' ), __( ':count items are below their threshold.', [ 'count' => 3 ] ) );
Toasts::push( 'info', __( 'The export is being prepared.' ) );
```

The admin's own controllers answer a write with `back( 303 )`, so Inertia follows the redirect with a `GET`. Do the same in your own admin routes.

## How toasts reach the page

- Toasts are flashed to the session under `Toasts::SESSION_KEY` (`ecommerce-admin-inertia.toasts`), in the order they were queued. Several toasts in one request all show.
- When the next admin response builds `ecommerceAdmin`, `Toasts::pull()` removes them from the session and puts them in `toasts`. Each toast is shown once, on one page.
- A toast queued during a request that renders a page directly, without a redirect, shows on that same page.
- Without a session (a console command, a queued job), queuing does nothing.

Malformed session entries (anything without a `title` and a `color`) are dropped when the toasts are pulled.

## Toasts and validation errors

Validation errors don't need a toast. Throw a `ValidationException` (or let a form request fail) and Inertia puts the messages in the page's `errors` prop, where the form shows them beside each field and in its error summary. The admin's controllers turn the engine's domain exceptions into field errors the same way:

```php
use Illuminate\Validation\ValidationException;

throw ValidationException::withMessages( [
	'reason' => __( 'This order can no longer be canceled.' ),
] );
```

Keep toasts for the outcome of an action that worked, partly worked or was refused as a whole.

## Toasts the admin queues for you

Some toasts come from the admin's own middleware and helpers, and show on your routes too when they run the admin's middleware:

| When | Toast |
|---|---|
| A write goes over the `ecommerce.admin.mutate` limit during an Inertia visit | An error toast, "Too many changes in a short time. Try again in :count seconds.", and a `303` redirect back with `Retry-After`. Requests that aren't Inertia visits get a `429` JSON response instead. |
| `ActionGuard::run()` gets an expired or invalid action token | A warning, "This action has expired.", with "Reload the page and try again." |
| `ActionGuard::run()` gets a token that was already spent | A warning, "That action was already submitted.", with "Nothing was changed the second time." |

Action tokens are described in [Advanced](../advanced.md#one-time-actions).

## Partial reloads

The toasts are pulled only when a response includes `ecommerceAdmin`. A partial reload whose `only` list leaves it out doesn't read them, and the flash expires at the end of that request, so the toast is lost. Inertia carries a visit's `only` list over to the redirect that follows a write, so when you post with `only`, include `ecommerceAdmin`:

```ts
import { router } from '@inertiajs/react';

router.post(url, data, { only: ['order', 'ecommerceAdmin'] });
```

Use `@inertiajs/vue3` for Vue.

## Changing toasts in the browser

The layout passes each toast through the `HOOKS.toast` filter (`ap.ecommerceAdmin.toast`) before showing it. Return the toast, a changed copy, or `null` to drop it:

```ts
import { addFilter } from '@artisanpack-ui/hooks-js';
import { HOOKS, type AdminToast } from '@artisanpack-ui/ecommerce-admin-core';

addFilter(HOOKS.toast, (toast: AdminToast): AdminToast | null => {
  if ('success' === toast.color && null === toast.description) {
    return null;
  }

  return toast;
});
```

The filter and the other client hooks are listed in [Client Hooks](../extending/client-hooks.md).
