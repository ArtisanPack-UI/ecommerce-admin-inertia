# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html). The Composer package and `@artisanpack-ui/ecommerce-admin-core` share one version and one changelog.

## [Unreleased]

### Added

- The package scaffold: service provider, config (`artisanpack.ecommerce-admin-inertia`), admin routes and middleware, the Inertia root view, the install command, the satellite descriptor and the demo-store fixture seeder.
- `@artisanpack-ui/ecommerce-admin-core`: page names and resolver, translations, money helpers, client hook names, registry contracts, prop types and the admin stylesheet.
- The admin shell, navigation, dashboard and command palette (#3): navigation with badges, the store, palette and real-time settings in the shared props, the `EcommerceAdmin/Dashboard` page (key figures, sales sparkline, lowest stock, recent orders, filterable widgets), the `spotlight` and `nav` JSON routes, the cms-framework menu entries, and their `-core` types.
- The shared building blocks (#4): the resource table contract (`ResourceTable`, `TableState`, `HandlesResourceTable`, `ResourceTableRoutes`) with search, filters, sorting, paging, capped selection, bulk actions with one-shot action tokens and CSV export; the entity pickers and their `pickers.search` JSON route; notes (`notes.store`, `notes.destroy`) and the activity timeline (`timeline.index`); config forms; address, time and product-type-warning presenters; and their `-core` types and table helpers.
