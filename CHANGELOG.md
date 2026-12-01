# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). The Composer package and `@artisanpack-ui/ecommerce-admin-core` share one version and one changelog.

## [Unreleased]

## [1.0.0] - 2026-11-30

The first release: the server side of every `ecommerce-admin-livewire` screen, ported to Inertia, with `@artisanpack-ui/ecommerce-admin-core` 1.0.0. Matches `ecommerce-admin-livewire` 2.0.0 design.

### Added

- The package scaffold: service provider, config (`artisanpack.ecommerce-admin-inertia`), admin routes and middleware, the Inertia root view, the install command, the satellite descriptor and the demo-store fixture seeder.
- `@artisanpack-ui/ecommerce-admin-core`: page names and resolver, translations, money helpers, client hook names, registry contracts, prop types and the admin stylesheet.
- The admin shell, navigation, dashboard and command palette (#3): navigation with badges, the store, palette and real-time settings in the shared props, the `EcommerceAdmin/Dashboard` page (key figures, sales sparkline, lowest stock, recent orders, filterable widgets), the `spotlight` and `nav` JSON routes, the cms-framework menu entries, and their `-core` types.
- The shared building blocks (#4): the resource table contract (`ResourceTable`, `TableState`, `HandlesResourceTable`, `ResourceTableRoutes`) with search, filters, sorting, paging, capped selection, bulk actions with one-shot action tokens and CSV export; the entity pickers and their `pickers.search` JSON route; notes (`notes.store`, `notes.destroy`) and the activity timeline (`timeline.index`); config forms; address, time and product-type-warning presenters; and their `-core` types and table helpers.
- The order screens and order panels (#5): the orders list (`EcommerceAdmin/Orders/Index`) with Livewire's columns, filters, the bulk sub-status change, export and the new-orders notice; an order's page (`EcommerceAdmin/Orders/Show`) with items, totals (and the `ap.ecommerceAdminInertia.order.taxBreakdown` filter), digital deliveries, boards, notes and timeline; the status, fulfillment, refunds and edit panels and their write routes; the order statuses manager (`EcommerceAdmin/OrderStatuses/Index`); `OrderPanelRegistry` with props providers for satellites' client panels; and their `-core` types and helpers.
- The customer screens and customer tabs (#6): the customers list (`EcommerceAdmin/Customers/Index`) and a customer's page (`EcommerceAdmin/Customers/Show`) with the profile, lifetime stats, edit and delete, and tabs from `CustomerTabRegistry`, which satellites can extend.
- The product screens (#7): the products list (`EcommerceAdmin/Products/Index`), the product form (`EcommerceAdmin/Products/Form`) with the media gallery and `ProductTypePanelRegistry` panels, and the product CSV import (`EcommerceAdmin/Products/Import`) and export.
- The catalog screens (#8): categories, tags, inventory, digital files, license keys and reviews (`EcommerceAdmin/Categories/Index`, `Tags/Index`, `Inventory/Index`, `DigitalFiles/Index`, `LicenseKeys/Index`, `Reviews/Index`).
- Promotions, coupons and the rule builder (#9): the promotions list and form (`EcommerceAdmin/Promotions/Index`, `Promotions/Form`) with server-side validation of the rule rows, the rule summary preview (and the `ap.ecommerceAdminInertia.ruleBuilder.describe` filter), the coupon code routes (add, rename, delete, generate, export) and the usage and activity tabs as lazy props.
- The shipping and tax screens (#10): shipping zones and methods (`EcommerceAdmin/Shipping/Index`) and tax rates with CSV import and export (`EcommerceAdmin/Tax/Index`).
- The notification templates and webhooks screens (#11): templates per locale (`EcommerceAdmin/Notifications/Index`, `Notifications/Edit`, and the `ap.ecommerceAdminInertia.notifications.locales` filter) and webhook endpoints with their deliveries (`EcommerceAdmin/Webhooks/Index`, `Webhooks/Show`).
- The settings screens (#12): settings tabs at `settings/{group}` (`EcommerceAdmin/Settings/Show`) saved through the engine's settings repository, the base-currency change confirmation, reset to default, credential status, the satellites list, and `SettingsTabRegistry` for custom tabs.
- The kanban board setup screens (#13): the boards list (`EcommerceAdmin/KanbanBoards/Index`) and a board's routing rules, columns and automations (`EcommerceAdmin/KanbanBoards/Edit`), with the `ap.ecommerceAdminInertia.kanban.boardUrl` filter. A config-form text field named `secret` is now a password input.
- The reports screens (#14): `EcommerceAdmin/Reports/Show` with presets, custom ranges, intervals, comparison, KPIs, the chart and the table, CSV export, and the `ap.ecommerceAdminInertia.reports.{report}.table` filter.
- The documentation (#15), written to the org docs standard: installation for React and Vue, usage, the front end, extending, authorization, localization, accessibility, and a full reference of configuration, hooks, commands, routes, the PHP API and the `-core` exports.
