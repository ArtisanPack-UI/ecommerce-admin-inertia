---
title: Usage
menu_order: 30
---

# Usage

The admin lives at `/ecommerce-admin` (the `admin.route_prefix` config key). Every screen checks the engine ability it needs, so staff see only what they may use.

## Opening the admin

Visit `/ecommerce-admin`, or link to it by route name:

```php
route( 'artisanpack.ecommerce.admin.dashboard' );
```

Behind the scenes each screen is a controller action that renders an Inertia page, such as `EcommerceAdmin/Dashboard`, which the React or Vue package draws.

## Who can use it

A user gets in when they hold the `ecommerce.admin` gate or at least one engine ability a navigation entry needs (`order.viewAny`, `product.viewAny`, …). Anyone else gets a 403. Guests are sent to log in by the `auth` middleware in `admin.middleware`.

Add the host's own checks, such as two-factor authentication or `verified`, to `admin.middleware`:

```php
// config/artisanpack/ecommerce-admin-inertia.php
'middleware' => [ 'web', 'auth', 'verified', 'two-factor' ],
```

## Rate limits

Every admin request that changes data (anything but GET, HEAD and OPTIONS) counts toward the engine's `ecommerce.admin.mutate` limiter, 120 a minute per user by default. Page loads and the screens' searches are not counted. Over the limit, the user is sent back to the page with an error toast that says when to try again; requests that aren't Inertia visits get a 429 JSON response with `Retry-After`.

## Showing a toast after an action

Controller actions queue toasts for the next page with `Toasts`:

```php
use ArtisanPackUI\EcommerceAdminInertia\Support\Toasts;

Toasts::success( __( 'Order updated' ) );

return back();
```

The next page receives them in the `ecommerceAdmin.toasts` prop and shows each one once.
