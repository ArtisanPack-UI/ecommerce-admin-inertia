---
title: Command Palette
menu_order: 30
meta_description: How the Cmd+K command palette searches orders, products, customers, promotions and coupons, its actions, limits, and search route.
---

# Command Palette

The command palette finds records and jumps to screens from anywhere in the admin.

## Opening it

- Press **Cmd+K** on Apple platforms or **Ctrl+K** elsewhere. The shortcut is the `spotlight.shortcut` config key, `meta.k` by default.
- Or select the **Search** field in the admin's top bar.

The shortcut is written in the dotted form (`meta.k`, `ctrl.slash`). The layout receives it three ways in the shared `ecommerceAdmin.spotlight` prop: as configured (`shortcut`), in the palette's spelling with `meta` turned into `mod` so it means ⌘ on Apple platforms and Ctrl elsewhere (`paletteShortcut`, `mod+k`), and for `aria-keyshortcuts` (`ariaShortcut`, `Meta+K`). An invalid value falls back to `meta.k`.

With an empty query, the palette lists the **Actions** group (below) and filters it as you type.

## What it searches

Type at least one character. Results are grouped by source, in the order below. Each source is asked for up to `spotlight.limit` results (5 by default, at most 20). A source that returns more is cut off at three times the limit, which leaves room for the contextual order actions. A search with no results returns no groups.

| Source | Matches | Opens | Needs |
| --- | --- | --- | --- |
| Orders | Order number (a leading `#` is ignored) or email. An exact number match is listed first. | Order detail | `order.viewAny`, and `view` on each order |
| Products | Name or SKU | Product form | `product.viewAny`, and `view` on each product |
| Customers | Email, or first and last name (every word must match) | Customer detail | `customer.viewAny`, and `view` on each customer |
| Promotions | Name or key | Promotion form | `promotion.viewAny`, and `view` on each promotion |
| Coupons | Code | The coupon's promotion, on its Coupons tab | `promotion.viewAny`, and `view` on the coupon's promotion |
| Actions | Action labels and keywords | See below | Per action |

Results are checked per ability and per record. A user never sees a result for a record they can't open. A result whose link isn't a relative path or a URL on the app's own host is dropped.

## Actions

The Actions group comes with every page, in the `ecommerceAdmin.spotlight.actions` prop, so it shows before you type and is filtered in the browser. Searching doesn't fetch it again.

| Action | Shown when |
| --- | --- |
| New product | The user holds `product.create` |
| New promotion | The user holds `promotion.create` |
| Go to {screen} | One per navigation entry the user can open |

An action matches when every word you type appears in its label or keywords. For example, "add" finds "New product".

## Contextual order actions

When the search is exactly an order number (`#1042` or `1042`), up to two more results follow that order:

| Result | Opens | Needs |
| --- | --- | --- |
| Refund order #1042 | The order with `?action=refund`, which opens the refund dialog | `refund` on the order |
| Add note to #1042 | The order at `#order-notes`, the notes panel | `update` on the order |

## Limits

- Each user can run 120 searches a minute (`AdminSpotlight::SEARCHES_PER_MINUTE`). Over that, the search returns no results until the minute passes. Searches don't count toward the admin's write limiter.
- A user who can't open any admin screen gets no results, and no `spotlight` prop.
- Search text is trimmed and capped in length before it reaches a query.

## Turning it off

Set `spotlight.enabled` to `false`. The `ecommerceAdmin.spotlight` prop is then `null`, the layout shows no Search field, and the search route answers `[]`.

```php
// config/artisanpack/ecommerce-admin-inertia.php
'spotlight' => [
	'enabled'  => false,
	'shortcut' => 'meta.k',
	'limit'    => 5,
],
```

## The search route

The palette searches through the admin's own route, `GET {admin prefix}/spotlight?search=…` (route `artisanpack.ecommerce.admin.spotlight`), so the full admin middleware (2FA, `verified`, …) runs on every search. The prop's `url` holds its relative URL. It answers an array of groups, one per source with results, labeled with what it finds:

```json
[
    { "id": "orders", "label": "Orders", "items": [ { "name": "Order #1042", "description": "jo@example.com · $54.00", "link": "/ecommerce-admin/orders/1042", "icon": "shopping-bag" } ] },
    { "id": "products", "label": "Products", "items": [ … ] }
]
```

Each item's `icon` is a design-system (Lucide) icon name; providers that return Heroicon names (`o-user`) are mapped to their Lucide counterparts, and a Heroicon with no counterpart gets no icon. The core Actions group is left out of the route's answer, because the palette already has it. A replaced or subclassed actions provider is searched like any other source.

Unlike ecommerce-admin-livewire, this palette doesn't merge in results from a host spotlight; it searches only the admin's providers.

To add your own result sources, see [Command palette providers](../extending/command-palette.md).
