---
title: Reference
menu_order: 85
meta_description: Configuration keys, hooks, commands, routes, middleware, PHP classes and TypeScript exports of the Inertia ecommerce admin.
---

# Reference

## Configuration

`config/artisanpack/ecommerce-admin-inertia.php`, read under `artisanpack.ecommerce-admin-inertia`.

| Key | Default | What it does |
|---|---|---|
| `admin.route_prefix` | `ecommerce-admin` | The path every admin route sits under. |
| `admin.route_name_prefix` | `artisanpack.ecommerce.admin.` | The prefix of every route name. Change it only to run beside the Livewire admin. |
| `admin.middleware` | `[ 'web', 'auth' ]` | Middleware on every admin route, JSON routes included. Add 2FA or `verified` here. |
| `admin.routes_enabled` | `true` | Set to false to register the routes yourself. |
| `admin.auto_register_cms_nav` | `true` | Adds the admin's navigation to the cms-framework admin menu when it is installed. |
| `inertia.stack` | `react` | The front end the pages are written in: `react` or `vue`. |
| `inertia.root_view` | `ecommerce-admin-inertia::app` | The Blade view admin pages render into. |
| `inertia.entry` | `resources/js/ecommerce-admin.tsx` | The Vite entry the root view loads. |
| `tables.per_page` | `25` | Rows per page on list screens. |
| `tables.per_page_values` | `[ 10, 25, 50, 100 ]` | The page sizes a user can pick. |
| `tables.export_max_rows` | `10000` | The most rows one CSV export holds. |
| `tables.max_selection` | `0` | How many rows can be ticked one by one (0: the largest page size times 50). |
| `spotlight.enabled` | `true` | Turns the command palette on. |
| `spotlight.shortcut` | `meta.k` | The palette's keyboard shortcut. |
| `spotlight.limit` | `5` | Results per entity type. |
| `realtime.enabled` | `false` | Subscribes index screens to `private-ecommerce.admin` when Laravel Echo is present. |
| `imports.disk` | `local` | The disk product imports are stored on. |
| `imports.max_rows` | `5000` | The most rows one import may hold. |
| `imports.queue` | `null` | The queue imports run on (null: the default queue). |

## Hooks

### Server hooks

Filters fired with `applyFilters()` from `artisanpack-ui/hooks`. They keep the Livewire admin's names, with the `ap.ecommerceAdminInertia.` prefix.

| Hook | Arguments | Returns | When |
|---|---|---|---|
| `ap.ecommerceAdminInertia.nav.sections` | `array $sections` | `array` | Builds the navigation sections: `key => [ label, position ]`. |
| `ap.ecommerceAdminInertia.nav.items` | `array $items` | `array` | Builds the navigation entries: `{ key, section, label, icon, route, position, permission, badge? }`. |
| `ap.ecommerceAdminInertia.sharedProps` | `array $props`, `Request $request` | `array` | Builds the `ecommerceAdmin` prop every page receives. |

### Client hooks

Fired with `@artisanpack-ui/hooks-js` by the React and Vue admins. The names are in `HOOKS` from `@artisanpack-ui/ecommerce-admin-core`.

| Constant | Hook | Kind | Arguments |
|---|---|---|---|
| `HOOKS.register` | `ap.ecommerceAdmin.register` | Action | `registries: EcommerceAdminRegistries` |
| `HOOKS.pageProps` | `ap.ecommerceAdmin.pageProps` | Filter | `props`, `pageName` |
| `HOOKS.toast` | `ap.ecommerceAdmin.toast` | Filter | `toast: AdminToast`; return null to drop it |

## Artisan commands

| Command | Options | What it does |
|---|---|---|
| `ecommerce-admin-inertia:install` | `--stack=react\|vue`, `--force` | Publishes the config and root view for a stack and prints the front-end setup. |

## Routes

Every route sits under `admin.route_prefix`, is named under `admin.route_name_prefix` and runs `admin.middleware`, then `EnsureAdminAccess`, `ThrottleAdminMutations` and `HandleAdminInertiaRequests`.

| Method | Path | Name | Page |
|---|---|---|---|
| GET | `/ecommerce-admin` | `artisanpack.ecommerce.admin.dashboard` | `EcommerceAdmin/Dashboard` |

## Middleware

| Class | Alias | What it does |
|---|---|---|
| `Http\Middleware\EnsureAdminAccess` | `ecommerce-admin.access` | Refuses (403) a user who can reach no admin screen. |
| `Http\Middleware\ThrottleAdminMutations` | `ecommerce-admin.throttle` | Counts writes against the engine's `ecommerce.admin.mutate` limiter. A route with the `ecommerceAdminRead` default set to true is not counted. |
| `Http\Middleware\HandleAdminInertiaRequests` | `ecommerce-admin.inertia` | Renders into `inertia.root_view` and shares the `ecommerceAdmin` prop. |

The routes name the middleware by class; the aliases are there for hosts that register the routes themselves. The Livewire admin registers the first two aliases too.

## Publish tags

| Tag | Publishes to |
|---|---|
| `ecommerce-admin-inertia-config` | `config/artisanpack/ecommerce-admin-inertia.php` |
| `ecommerce-admin-inertia-views` | `resources/views/vendor/ecommerce-admin-inertia` |
| `ecommerce-admin-inertia-lang` | `lang/vendor/ecommerce-admin` |

## PHP classes

All under `ArtisanPackUI\EcommerceAdminInertia`.

| Class | Use |
|---|---|
| `EcommerceAdminInertiaServiceProvider` | `VERSION`, `PACKAGE_NAME`, `CONFIG_KEY`, `VIEW_NAMESPACE`, `LANG_NAMESPACE`, `satelliteDescriptor()` |
| `Inertia\Pages` | Page name constants (`PREFIX`, `DASHBOARD`) and `isAdminPage( $name )` |
| `Support\AdminRoutes` | `prefix()`, `name( $name )`, `has( $name )`, `url( $name, $parameters, $absolute )`, `pathPrefix()` |
| `Support\AdminNav` | The navigation: `sections()`, `items()`, `visibleItems( $user )`, `grouped( $user )`, `canAccess( $user )`, `url( $item )`, `isActive( $item )`, `flush()` |
| `Support\Authorization` | `allows( $user, $ability, $subject )`, `split( $ability )` |
| `Support\SharedProps` | `KEY`, `FILTER`, `resolve( $request )` |
| `Support\Toasts` | `success()`, `warning()`, `error()`, `push( $color, $title, $description )`, `pull()` |
| `Support\Translations` | `catalogue( $locale )`, `json( $locale )`, `direction( $locale )`, `htmlLang( $locale )`, `flush()` |
| `Support\CmsFramework` | `isInstalled()`, `fake( $installed )` |
| `Testing\DemoStore` | `OPTIONS`, `seed( $fresh )`: the fixed demo store shared by tests, stories and the parity gates |

## TypeScript exports

From `@artisanpack-ui/ecommerce-admin-core`.

### Pages

| Export | Kind | What it is |
|---|---|---|
| `ECOMMERCE_ADMIN_PAGE_PREFIX` | Constant | `'EcommerceAdmin/'` |
| `isEcommerceAdminPage(name)` | Function | Whether a page name is the admin's |
| `createPageResolver(pages, options?)` | Function | Builds `(name) => Promise<page>` from loaders; `options.base` strips a folder from the keys |
| `EcommerceAdminPageNotFoundError` | Class | Thrown for an unknown page; has `pageName` |
| `PageLoader<TPage>` | Type | A page module loader |
| `PageResolverOptions` | Type | `{ base?: string }` |

### Translations

| Export | Kind | What it is |
|---|---|---|
| `__(key, replace?)` | Function | Translates a string |
| `trans_choice(key, count, replace?)` | Function | Translates a string with plural forms |
| `loadTranslations(root?, locale?)` | Function | Reads the translations the root view embedded |
| `setTranslations(translations, locale?)` | Function | Sets the translations (tests, stories, server rendering) |
| `getLocale()` | Function | The locale plural rules follow |
| `makeReplacements(line, replace?)` | Function | Replaces `:name`, `:Name` and `:NAME` |
| `choose(line, count, locale)` | Function | Picks a plural form, as Laravel's `MessageSelector` |
| `pluralIndex(locale, count)` | Function | The plural form index for a locale |
| `TRANSLATIONS_ELEMENT_ID` | Constant | `'ecommerce-admin-translations'` |
| `Replacements` | Type | Placeholder values |

### Money

| Export | Kind | What it is |
|---|---|---|
| `subunit(currency)` | Function | Minor-unit digits of a currency |
| `toDecimal(value, scale, trimZeros?)` | Function | Scaled integer to a decimal string |
| `fromDecimal(input, scale)` | Function | Typed text to a scaled integer |
| `toMajor(minor, currency)` | Function | Minor units to a major-unit string |
| `toMinor(major, currency)` | Function | Typed major units to minor units |
| `formatMoney(minor, currency, locale?)` | Function | Formats an amount, with U+2212 for negatives |
| `PERCENT_SCALE` | Constant | `7` |
| `MINUS` | Constant | `'−'` |
| `InvalidAmountError` | Class | Thrown for text that isn't a valid amount |

### Hooks and registries

| Export | Kind | What it is |
|---|---|---|
| `HOOKS` | Constant | The client hook names |
| `CLIENT_HOOK_PREFIX` | Constant | `'ap.ecommerceAdmin.'` |
| `createRegistries()` | Function | The registries handed to `HOOKS.register` |
| `createClientRegistry()` | Function | A keyed, ordered registry |
| `createOrderPanelRegistry()` | Function | The order panel registry, with `forColumn()` |
| `RegistryError` | Class | Thrown for an invalid registration |
| `ClientRegistry`, `OrderPanelRegistry`, `EcommerceAdminRegistries`, `RegistryEntry`, `OrderPanelEntry`, `OrderPanelColumn`, `RegisterOptions`, `OrderPanelOptions` | Types | The registry contracts |
| `EcommerceAdminHookName` | Type | A client hook name |

### Prop types

| Export | What it is |
|---|---|
| `EcommerceAdminSharedProps` | The `ecommerceAdmin` prop |
| `AdminPageProps<TProps>` | A page's props plus the shared ones |
| `AdminToast` | A queued toast |
| `DashboardPageProps` | The dashboard's props |

### Stylesheet

`@artisanpack-ui/ecommerce-admin-core/admin.css`: the admin's styles, the same as ecommerce-admin-livewire's.
