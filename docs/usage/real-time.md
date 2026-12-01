---
title: Real-Time Updates
menu_order: 50
meta_description: Live dashboard and order updates over Laravel Echo, what they need, and how each screen reloads its props on a broadcast.
---

# Real-Time Updates

With real-time updates on, the dashboard and order screens react to changes made elsewhere: a new paid order, a status change, a stock adjustment, a new review. They're off by default. Without them every screen works the same, but only shows changes on reload.

## Requirements

All of these must be true for a user's screens to subscribe:

1. `realtime.enabled` is `true` in this package's config.
2. The engine broadcasts admin events: `artisanpack.ecommerce.graphql.subscriptions` is `true`. The engine then re-broadcasts order, payment, stock, and review events on the private channel `ecommerce.admin` and registers its authorization.
3. `rebing/graphql-laravel` is installed. The engine's GraphQL support (and with it the admin broadcasts) is optional, so install it yourself: `composer require rebing/graphql-laravel`. Without it the engine doesn't register the channel, so the admin doesn't subscribe.
4. Laravel broadcasting is configured with a broadcaster, for example [Reverb](https://laravel.com/docs/reverb), and Laravel Echo is set up in your front end.
5. The user passes the channel's check: they hold `order.viewAny`, `product.viewAny`, **and** `webhookSubscription.viewAny`.

The server checks 1, 2, 3 and 5. If any of them fails, the shared `ecommerceAdmin.realtime.enabled` prop is `false`, every screen's `broadcasts` prop is empty, and no listener is registered. The page behaves as if Echo were absent. Nothing errors.

The server can't see 4. With a missing broadcaster, or Echo that isn't set up or can't connect, `enabled` can still be `true` while no updates arrive. Check the browser console and your broadcaster's logs for that case.

## Setup

```bash
php artisan install:broadcasting
composer require rebing/graphql-laravel
```

```php
// config/artisanpack/ecommerce-admin-inertia.php
'realtime' => [
	'enabled' => true,
],
```

Then turn on the engine's subscriptions flag (`artisanpack.ecommerce.graphql.subscriptions`) in the engine's config and rebuild your assets.

## How it works

Every admin page shares the real-time settings in `ecommerceAdmin.realtime`:

```json
{
    "enabled": true,
    "channel": "ecommerce.admin",
    "events": {
        "orderStatusChanged": ".orderStatusChanged",
        "paymentSucceeded": ".paymentSucceeded",
        "stockChanged": ".stockChanged",
        "reviewSubmitted": ".reviewSubmitted"
    },
    "header": "X-Ecommerce-Admin-Broadcast"
}
```

The layout subscribes to the private channel with Laravel Echo. The engine names its events with `broadcastAs()`, so the Echo event names carry a leading dot.

Each screen that reacts lists what to do in its own `broadcasts` prop, one entry per event (the `BroadcastReload` type in `@artisanpack-ui/ecommerce-admin-core`):

```json
[
    { "event": "orderStatusChanged", "only": [ "widgets", "ecommerceAdmin" ], "announcement": "Orders changed. The dashboard has been updated." }
]
```

On the event, the page reloads the props in `only` with an Inertia partial reload, sending the event's name in the `X-Ecommerce-Admin-Broadcast` header, then announces `announcement` in a polite live region, so screen-reader users hear it without losing their place.

The server never trusts the broadcast payload. A reload re-reads everything from the database, and the header only tells it which event caused the reload (an order event drops the dashboard's cached sales report, for example).

## What updates

| Screen | Listens for | Reloads | What happens |
| --- | --- | --- | --- |
| Dashboard | `orderStatusChanged` and `paymentSucceeded` (when a visible widget shows orders or sales), `stockChanged`, `reviewSubmitted` | `widgets`, `ecommerceAdmin` | Re-renders the widgets and the navigation badges, and announces what changed. |
| Orders index | `orderStatusChanged`, `paymentSucceeded` | `newOrders` | Counts the orders placed since the page loaded that match the search and filters, and shows "N new orders since you opened this page". **Show new orders** reloads the list with those rows marked new. |
| Order detail | `orderStatusChanged`, `paymentSucceeded` | `version` | When the order's `version` changed, shows "This order was changed elsewhere" with a **Reload order** button. The page doesn't replace what you're looking at until you reload. |

## Troubleshooting

If nothing updates:

- Check both config flags. The admin's flag alone does nothing.
- Check `rebing/graphql-laravel` is installed. Without it the screens never subscribe, even with both flags on.
- Check `ecommerceAdmin.realtime.enabled` in the page props (the Inertia page object in your browser's dev tools). If it's `false`, one of the requirements above isn't met.
- Check the user holds all three abilities above. A user without `webhookSubscription.viewAny` never subscribes.
- Check that Echo is set up on admin pages and connects.
- Check the broadcaster is running (`php artisan reverb:start`) and the queue worker is processing broadcast jobs.
