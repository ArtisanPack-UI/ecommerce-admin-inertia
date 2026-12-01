---
title: Dashboard
menu_order: 20
meta_description: The dashboard's key figures and widgets, the abilities that show each one, the first-run state, and live updates.
---

# Dashboard

The dashboard (`/`, route `artisanpack.ecommerce.admin.dashboard`, page `EcommerceAdmin/Dashboard`) shows what needs attention. Any user who can enter the admin can open it. Its numbers come from the engine's report queries, so they match the Reports screen.

## Key figures

Each figure links to the screen that explains it, and is hidden unless the user holds that screen's ability.

| Figure | Counts | Links to | Ability |
| --- | --- | --- | --- |
| Sales today | Sales placed today, in the base currency, with the order count | Sales report, preset "today" | `report.view` |
| Sales, last 30 days | Sales over the last 30 days, in the base currency, with the order count | Sales report | `report.view` |
| Awaiting fulfillment | Processing orders that are unfulfilled or partly fulfilled. Emphasized while any wait. | Orders, filtered to orders awaiting fulfillment | `order.viewAny` |
| Low stock | Tracked items at or below their low-stock threshold | Inventory, filtered to items to reorder | `inventory.viewAny` |
| Reviews to moderate | Reviews with status pending | Reviews, filtered to pending | `review.viewAny` |

Each figure is one link with an accessible name made of its value and what it means ("Awaiting fulfillment: 12. 12 orders to ship").

## Widgets

| Widget | Shows | Width | Ability |
| --- | --- | --- | --- |
| Key figures (`kpis`) | The figures above | Full | Per figure |
| Sales, last 30 days (`sales`) | The total, and a daily sales sparkline marking the best day, with the first and last dates under it. A text summary carries the same data. | Half | `report.view` |
| Lowest stock (`low-stock`) | The five tracked items with the least stock available, each with an out-of-stock flag and how much of its threshold is left | Half | `inventory.viewAny` |
| Recent orders (`recent-orders`) | The ten most recently placed orders | Full | `order.viewAny` |

Only the data for widgets the user can see is queried, and the `widgets` prop is lazy, so a partial reload can ask for it alone. The 30-day sales report runs once per request and is cached for a minute.

The server builds the sparkline's geometry (`chart.line`, `chart.area`, and the best-day marker on a 600×120 view box), so the page needs no chart library to draw it.

Other packages add, replace, remove, or reorder widgets with the `ap.ecommerceAdminInertia.dashboard.widgets` filter, and register the component that draws each one in the `dashboardWidgets` client registry. See [Dashboard widgets](../extending/dashboard-widgets.md).

## First run

A store with no products and no orders gets a first-run state in place of the core widgets (`firstRun` is `true`). Users with `product.create` get links to **Add your first product** and **Import products** (`createUrl` and `importUrl`). Widgets added by other packages still show.

To fill a development store, run `php artisan ecommerce:seed-demo`.

## Nothing to show

A user who can open the admin but sees none of the widgets gets a list of the screens they can open instead (the `sections` prop).

## Live updates

With [real-time updates](real-time.md) on, the dashboard reloads its `widgets` (and the shared `ecommerceAdmin` props, for fresh navigation badges) when an order changes status, a payment succeeds, stock changes, or a review is submitted, and announces what changed to screen readers. Order events are only listened for when a visible widget or figure shows orders or sales, and an order event drops the cached sales report first.
