---
title: TypeScript
menu_order: 60
meta_description: Every export of @artisanpack-ui/ecommerce-admin-core, the shared prop types, translations, money, hook, registry and table helpers.
---

# TypeScript

`@artisanpack-ui/ecommerce-admin-core` is the npm package the React and Vue admins share. It is built from this repository and versioned with the Composer package. It holds the prop types of every admin page, the page-name convention, translations, money helpers, the client hook names, the client registries, table and screen helpers, and the admin's stylesheet. It has no runtime dependencies and works with either stack.

```bash
npm install @artisanpack-ui/ecommerce-admin-core
```

Every function, constant and class below is **Since:** 1.0.0. The PHP side of each prop type is in [PHP API](php-api.md).

## Entry points

The package's `exports` map:

| Specifier | File | What it is |
| --- | --- | --- |
| `@artisanpack-ui/ecommerce-admin-core` | `dist/index.mjs` (`import`), `dist/index.cjs` (`require`), with `dist/index.d.ts` and `dist/index.d.cts` types | Every function, constant, class and type on this page |
| `@artisanpack-ui/ecommerce-admin-core/admin.css` | `css/admin.css` | The admin's stylesheet |
| `@artisanpack-ui/ecommerce-admin-core/package.json` | `package.json` | The package manifest |

The package is ESM (`"type": "module"`) with a CommonJS build, declares Node 20 or newer in `engines`, and marks only `*.css` as having side effects, so bundlers can tree-shake the rest.

## Stylesheet

`admin.css` holds the few styles the design system has no component for, shared by the React and Vue admins: the admin shell and layout classes (`.ecommerce-admin`, `.ecommerce-admin__shell`, …). It uses design-system tokens (`--apui-*`) only, logical properties throughout so the admin mirrors in right-to-left layouts, and no Tailwind or DaisyUI. Its rules sit in the `apui.components` cascade layer. It is a copy of ecommerce-admin-livewire's `resources/css/admin.css`, so the three admins render the same classes the same way.

Import it once from the admin's entry:

```ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
```

See [Using your own Inertia entry](../installation/own-inertia-entry.md).

## Pages

Stack-neutral page names and the page-resolver convention (`pages.ts`). Every admin page name is `EcommerceAdmin/` followed by the screen's path (`EcommerceAdmin/Orders/Index`), the names the controllers render (see [`Pages`](php-api.md#pages)). The React and Vue packages each build their `resolveEcommerceAdminPage()` with `createPageResolver()`. Guide: [Pages](../frontend/pages.md).

### `ECOMMERCE_ADMIN_PAGE_PREFIX`

```ts
const ECOMMERCE_ADMIN_PAGE_PREFIX = 'EcommerceAdmin/';
```

The prefix every admin page name starts with.

**Since:** 1.0.0

### `isEcommerceAdminPage()`

```ts
function isEcommerceAdminPage(name: string): boolean;
```

Whether an Inertia page name belongs to the admin: it starts with `EcommerceAdmin/` and has something after it.

| Parameter | Type | Description |
| --- | --- | --- |
| `name` | `string` | The page name Inertia asks for. |

**Returns:** `boolean`

**Since:** 1.0.0

```ts
import { isEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-core';
import { resolveEcommerceAdminPage } from '@artisanpack-ui/ecommerce-admin-react';

const appPages = import.meta.glob('./Pages/**/*.tsx');

const resolve = (name: string) =>
  isEcommerceAdminPage(name) ? resolveEcommerceAdminPage(name) : appPages[`./Pages/${name}.tsx`]();
```

### `createPageResolver()`

```ts
function createPageResolver<TPage>(
  pages: Record<string, PageLoader<TPage>>,
  options?: PageResolverOptions,
): (name: string) => Promise<TPage>;
```

Builds a resolver from a map of page keys to loaders. Keys are page paths, with or without the `EcommerceAdmin/` prefix and with or without a `.js`, `.jsx`, `.ts`, `.tsx` (or `.cjs`/`.mjs`/`.cts`/`.mts` variant) or `.vue` extension, so an `import.meta.glob()` result works as it is, given its folder as `base`: `./pages/Orders/Index.tsx` serves `EcommerceAdmin/Orders/Index`. The resolver unwraps a module's default export.

| Parameter | Type | Description |
| --- | --- | --- |
| `pages` | `Record<string, PageLoader<TPage>>` | Page keys mapped to loaders. |
| `options` | `PageResolverOptions` | `{ base?: string }`, a prefix to strip from the keys, such as `./pages/`. |

**Returns:** `(name: string) => Promise<TPage>`, rejecting with `EcommerceAdminPageNotFoundError` for an unknown name.

**Since:** 1.0.0

```ts
import { createPageResolver } from '@artisanpack-ui/ecommerce-admin-core';

export const resolvePage = createPageResolver(import.meta.glob('./pages/**/*.tsx'), {
  base: './pages/',
});
```

### `EcommerceAdminPageNotFoundError`

```ts
class EcommerceAdminPageNotFoundError extends Error {
  readonly pageName: string;
  constructor(pageName: string);
}
```

Thrown (as a rejection) when no page is registered under a requested name. `name` is `EcommerceAdminPageNotFoundError` and `pageName` is the name that was asked for.

**Since:** 1.0.0

### Page types

| Type | Description |
| --- | --- |
| `PageLoader<TPage>` | `() => Promise<TPage \| { default: TPage }>`, a page module loader as `import.meta.glob()` returns them. |
| `PageResolverOptions` | `{ base?: string }`, the options of `createPageResolver()`. |

## Translations

`__()` and `trans_choice()` for the admin's pages (`i18n.ts`). The strings are the admin's English keys, as in ecommerce-admin-livewire. The root view embeds the current locale's translations in `<script type="application/json" id="ecommerce-admin-translations">`, `loadTranslations()` reads them, and a key with no translation falls back to itself. Replacements and pluralization follow Laravel's rules. Guide: [Localization](../localization.md).

### `TRANSLATIONS_ELEMENT_ID`

```ts
const TRANSLATIONS_ELEMENT_ID = 'ecommerce-admin-translations';
```

The id of the element holding the embedded translations.

**Since:** 1.0.0

### `loadTranslations()`

```ts
function loadTranslations(root?: Document, locale?: string): boolean;
```

Reads the translations the root view embedded. Does nothing outside a browser, or when the element is missing or holds invalid JSON. Non-string values are skipped.

| Parameter | Type | Description |
| --- | --- | --- |
| `root` | `Document` | The document to read from; the global `document` when omitted. |
| `locale` | `string` | The locale for plural rules; the `lang` attribute of `<html>` (with `-` turned into `_`) when omitted. |

**Returns:** `boolean`, true when translations were found.

**Since:** 1.0.0

```ts
import { loadTranslations } from '@artisanpack-ui/ecommerce-admin-core';

loadTranslations();
```

### `setTranslations()`

```ts
function setTranslations(translations: Record<string, string>, locale?: string): void;
```

Sets the translations and, when given, the locale. For tests, stories and server rendering.

| Parameter | Type | Description |
| --- | --- | --- |
| `translations` | `Record<string, string>` | Key to translated string. |
| `locale` | `string` | The locale, used for plural rules. |

**Returns:** `void`

**Since:** 1.0.0

### `getLocale()`

```ts
function getLocale(): string;
```

The locale plural rules follow. `en` until translations are loaded or set with a locale.

**Returns:** `string`

**Since:** 1.0.0

### `__()`

```ts
function __(key: string, replace?: Replacements): string;
```

Translates a string.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `string` | The English string. |
| `replace` | `Replacements` | `:placeholder` replacements. |

**Returns:** `string`, the translated string, or the key when it has no translation, with its placeholders replaced.

**Since:** 1.0.0

```ts
import { __ } from '@artisanpack-ui/ecommerce-admin-core';

const title = __('Order :number', { number: order.number });
```

### `trans_choice()`

```ts
function trans_choice(key: string, count: number, replace?: Replacements): string;
```

Translates a string with plural forms (`one|many`, `{0} none|[1,*] some`). `:count` is replaced with the number unless given.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `string` | The English string with its plural forms. |
| `count` | `number` | The number the form is chosen for. |
| `replace` | `Replacements` | `:placeholder` replacements. |

**Returns:** `string`

**Since:** 1.0.0

```ts
import { trans_choice } from '@artisanpack-ui/ecommerce-admin-core';

const label = trans_choice(':count item|:count items', items.length);
```

### `choose()`

```ts
function choose(line: string, count: number, locale: string): string;
```

Picks the plural form of a line for a number, as Laravel's `MessageSelector::choose()`. A segment with a condition (`{0}`, `{1,3}`, `[2,*]`, `[*,5]`) wins when the number meets it; otherwise the locale's plural rule picks a segment.

| Parameter | Type | Description |
| --- | --- | --- |
| `line` | `string` | Forms separated by `\|`. |
| `count` | `number` | The number. |
| `locale` | `string` | The locale whose plural rule applies. |

**Returns:** `string`, the chosen form, trimmed when it came from a condition.

**Since:** 1.0.0

### `pluralIndex()`

```ts
function pluralIndex(locale: string, count: number): number;
```

The plural form index for a locale, as Laravel's `MessageSelector::getPluralIndex()`. `0` for a locale with no rule.

| Parameter | Type | Description |
| --- | --- | --- |
| `locale` | `string` | The locale, such as `pt_BR`. |
| `count` | `number` | The number. |

**Returns:** `number`

**Since:** 1.0.0

### `makeReplacements()`

```ts
function makeReplacements(line: string, replace?: Replacements): string;
```

Replaces `:name`, `:Name` and `:NAME` placeholders, as Laravel does. Longer names are replaced first, so `:count` never eats `:counter`.

| Parameter | Type | Description |
| --- | --- | --- |
| `line` | `string` | The string. |
| `replace` | `Replacements` | The replacements. |

**Returns:** `string`

**Since:** 1.0.0

### `Replacements`

```ts
type Replacements = Record<string, string | number>;
```

Values for `:placeholder` replacements.

## Money

Money and minor-unit helpers (`money.ts`), ported from ecommerce-admin-livewire's `Support\MinorUnits` and `Money` component. Amounts travel as integers in the currency's minor unit (cents for USD, yen for JPY), as the engine stores them. Prices in tables and details arrive formatted from the server (see `MoneyProps`); these helpers serve inputs and live previews.

### `PERCENT_SCALE`

```ts
const PERCENT_SCALE = 7;
```

The scale percentages are stored at: 7 decimal places, so `8.25%` is `82500000`.

**Since:** 1.0.0

### `MINUS`

```ts
const MINUS = '−';
```

The minus sign (U+2212) negative amounts are shown with.

**Since:** 1.0.0

### `InvalidAmountError`

```ts
class InvalidAmountError extends Error {
  constructor(message: string);
}
```

Thrown when text can't be read as a number at the requested scale. `name` is `InvalidAmountError`.

**Since:** 1.0.0

### `subunit()`

```ts
function subunit(currency: string): number;
```

The number of minor-unit digits of an ISO 4217 currency, from `Intl.NumberFormat`. `2` when the currency is unknown.

| Parameter | Type | Description |
| --- | --- | --- |
| `currency` | `string` | The currency code, such as `USD` or `JPY`. |

**Returns:** `number`

**Since:** 1.0.0

### `toDecimal()`

```ts
function toDecimal(value: number, scale: number, trimZeros?: boolean): string;
```

Writes an integer at a scale as a decimal string (`1050`, 2 → `10.50`), with `.` as the separator.

| Parameter | Type | Description |
| --- | --- | --- |
| `value` | `number` | The scaled integer. |
| `scale` | `number` | The number of decimal places it holds. |
| `trimZeros` | `boolean` | Drop trailing zeros from the fraction (default `false`). |

**Returns:** `string`

**Since:** 1.0.0

### `fromDecimal()`

```ts
function fromDecimal(input: string, scale: number): number | null;
```

Reads typed text as an integer at a scale (`10.50`, 2 → `1050`). Accepts `.` or `,` as the decimal separator and the other one, spaces or apostrophes as grouping, the way people type amounts in any locale.

| Parameter | Type | Description |
| --- | --- | --- |
| `input` | `string` | The typed text. |
| `scale` | `number` | The number of decimal places to store. |

**Returns:** `number | null`, `null` for empty text. Throws `InvalidAmountError` when the text isn't a number, has too many decimals, or is too large (more than 15 digits).

**Since:** 1.0.0

### `toMajor()`

```ts
function toMajor(minor: number, currency: string): string;
```

Writes an amount in minor units as a major-unit decimal string, such as `10.50`.

| Parameter | Type | Description |
| --- | --- | --- |
| `minor` | `number` | The amount in minor units. |
| `currency` | `string` | The currency code. |

**Returns:** `string`

**Since:** 1.0.0

### `toMinor()`

```ts
function toMinor(major: string, currency: string): number | null;
```

Reads a typed major-unit amount as minor units.

| Parameter | Type | Description |
| --- | --- | --- |
| `major` | `string` | The typed amount. |
| `currency` | `string` | The currency code. |

**Returns:** `number | null`, `null` for empty text. Throws `InvalidAmountError` when the text isn't a valid amount.

**Since:** 1.0.0

```ts
import { __, InvalidAmountError, toMinor } from '@artisanpack-ui/ecommerce-admin-core';

try {
  form.amount = toMinor(input, 'USD');
} catch (error) {
  if (error instanceof InvalidAmountError) {
    errors.amount = __('Enter an amount.');
  }
}
```

### `formatMoney()`

```ts
function formatMoney(minor: number, currency: string, locale?: string): string;
```

Formats an amount in minor units for display with `Intl.NumberFormat`, with U+2212 for negatives.

| Parameter | Type | Description |
| --- | --- | --- |
| `minor` | `number` | The amount in minor units. |
| `currency` | `string` | The currency code. |
| `locale` | `string` | The locale, such as `pt-BR` or `pt_BR` (default `en`). |

**Returns:** `string`

**Since:** 1.0.0

## Client hooks

Client hook names for `@artisanpack-ui/hooks-js` (`hooks.ts`). The React and Vue admins fire these with hooks-js's `doAction()` and `applyFilters()`, so satellites and hosts can extend the admin from JavaScript the way the `ap.ecommerceAdminInertia.*` server hooks extend it from PHP. Guide: [Client hooks](../extending/client-hooks.md).

### `CLIENT_HOOK_PREFIX`

```ts
const CLIENT_HOOK_PREFIX = 'ap.ecommerceAdmin.';
```

The prefix of every client hook name.

**Since:** 1.0.0

### `HOOKS`

```ts
const HOOKS = {
  register: 'ap.ecommerceAdmin.register',
  pageProps: 'ap.ecommerceAdmin.pageProps',
  toast: 'ap.ecommerceAdmin.toast',
} as const;
```

The admin's client hooks.

| Key | Name | Kind | Arguments |
| --- | --- | --- | --- |
| `register` | `ap.ecommerceAdmin.register` | Action | The `EcommerceAdminRegistries`. Fired once before the first admin page renders; register client-side panels, tabs, widgets and cells here. |
| `pageProps` | `ap.ecommerceAdmin.pageProps` | Filter | `(props, pageName) => props`, applied to every admin page's props before it renders. |
| `toast` | `ap.ecommerceAdmin.toast` | Filter | `(toast) => toast \| null`, applied to each toast before it is shown; return `null` to drop it. |

**Since:** 1.0.0

```tsx
import { addAction } from '@artisanpack-ui/hooks-js';
import { HOOKS, type EcommerceAdminRegistries } from '@artisanpack-ui/ecommerce-admin-core';
import type { ComponentType } from 'react';
import LoyaltyPanel from './LoyaltyPanel';

addAction(HOOKS.register, (registries: EcommerceAdminRegistries<ComponentType<any>>) => {
  registries.orderPanels.register('loyalty', LoyaltyPanel, { column: 'side', position: 30 });
});
```

### `EcommerceAdminHookName`

```ts
type EcommerceAdminHookName = (typeof HOOKS)[keyof typeof HOOKS];
```

A client hook name.

## Client registries

Client registry contracts (`registry.ts`). A satellite registers its React or Vue component under the same key its PHP side uses, and the server's props say which keys apply to the page. The registries hold any component type, so one contract serves both stacks. Entries sort by position, then key, as the PHP registries do. Guide: [Client hooks](../extending/client-hooks.md).

### `createClientRegistry()`

```ts
function createClientRegistry<TComponent>(): ClientRegistry<TComponent>;
```

Creates an empty registry. `register()` throws `RegistryError` for a blank key or a missing component; the default position is `100`.

**Returns:** `ClientRegistry<TComponent>`

**Since:** 1.0.0

### `createOrderPanelRegistry()`

```ts
function createOrderPanelRegistry<TComponent>(): OrderPanelRegistry<TComponent>;
```

Creates an empty order panel registry. `register()` also throws `RegistryError` for a column other than `main` or `side`; the default column is `main`.

**Returns:** `OrderPanelRegistry<TComponent>`

**Since:** 1.0.0

### `createRegistries()`

```ts
function createRegistries<TComponent>(): EcommerceAdminRegistries<TComponent>;
```

Creates the empty set of registries the admin hands to the `ap.ecommerceAdmin.register` action.

**Returns:** `EcommerceAdminRegistries<TComponent>`

**Since:** 1.0.0

### `RegistryError`

```ts
class RegistryError extends Error {
  constructor(message: string);
}
```

Thrown for a registration a registry can't accept. `name` is `RegistryError`.

**Since:** 1.0.0

### Registry types

```ts
interface RegistryEntry<TComponent> {
  key: string;
  component: TComponent;
  position: number;
}

interface RegisterOptions {
  position?: number;
}

interface ClientRegistry<
  TComponent,
  TEntry extends RegistryEntry<TComponent> = RegistryEntry<TComponent>,
  TOptions extends RegisterOptions = RegisterOptions,
> {
  register(key: string, component: TComponent, options?: TOptions): void;
  unregister(key: string): void;
  has(key: string): boolean;
  get(key: string): TEntry | undefined;
  all(): TEntry[];
}

interface OrderPanelRegistry<TComponent>
  extends ClientRegistry<TComponent, OrderPanelEntry<TComponent>, OrderPanelOptions> {
  forColumn(column: OrderPanelColumn): OrderPanelEntry<TComponent>[];
}

interface EcommerceAdminRegistries<TComponent> {
  orderPanels: OrderPanelRegistry<TComponent>;
  customerTabs: ClientRegistry<TComponent>;
  productTypePanels: ClientRegistry<TComponent>;
  settingsTabs: ClientRegistry<TComponent>;
  dashboardWidgets: ClientRegistry<TComponent>;
  tableCells: ClientRegistry<TComponent>;
}
```

| Type | Description |
| --- | --- |
| `RegistryEntry<TComponent>` | One registered entry: its key, component and position (lower first; built-ins use 10, 20, 30…, the default is 100). |
| `RegisterOptions` | The options an entry is registered with: `position`. |
| `ClientRegistry<TComponent, TEntry, TOptions>` | A keyed, ordered set of components. `register()` replaces an entry with the same key; `all()` returns entries by position, then key. |
| `OrderPanelColumn` | `'main' \| 'side'`, the columns of the order detail page. |
| `OrderPanelEntry<TComponent>` | An order panel entry: a `RegistryEntry` plus its `column`. |
| `OrderPanelOptions` | `RegisterOptions` plus `column` (default `main`). |
| `OrderPanelRegistry<TComponent>` | The order panel registry, with `forColumn()`. |
| `EcommerceAdminRegistries<TComponent>` | The registries handed to `ap.ecommerceAdmin.register`: `orderPanels`, `customerTabs`, `productTypePanels` (keyed by the `component` the server names, such as `children`), `settingsTabs`, `dashboardWidgets` (keyed by a widget's `component`) and `tableCells` (keyed by a column's `component`). |

## Tables

Client helpers for resource tables (`table.ts`). The server owns the rows, sorting, filters and paging; the client keeps the selection and sends the table state back with bulk actions and exports, under the query-string names ecommerce-admin-livewire uses (`q`, `filters`, `sort`, `dir`, `per_page`). Guide: [Resource tables](../extending/resource-tables.md).

### `EXPORT_LIMIT_HEADER`

```ts
const EXPORT_LIMIT_HEADER = 'X-Ecommerce-Admin-Export-Limit';
```

The response header an export carries when it was cut short, holding its row count.

**Since:** 1.0.0

### `tableQuery()`

```ts
function tableQuery(state: TableState): Record<string, unknown>;
```

The table state as query parameters, leaving out empty values.

| Parameter | Type | Description |
| --- | --- | --- |
| `state` | `TableState` | The state. |

**Returns:** `{ q?, filters?, sort, dir, per_page }`

**Since:** 1.0.0

```ts
import { router } from '@inertiajs/react';
import { tableQuery } from '@artisanpack-ui/ecommerce-admin-core';

router.get(window.location.pathname, tableQuery({ ...table.state, search }), { preserveState: true });
```

### `isEmptyFilterValue()`

```ts
function isEmptyFilterValue(value: TableFilterValue | null | undefined): boolean;
```

Whether a filter value counts as "not set", as the server's `ResourceQuery::isEmptyValue()` decides: `null`, `undefined`, blank strings, empty lists and ranges with no ends.

| Parameter | Type | Description |
| --- | --- | --- |
| `value` | `TableFilterValue \| null \| undefined` | The value. |

**Returns:** `boolean`

**Since:** 1.0.0

### `toggleSort()`

```ts
function toggleSort(state: TableState, column: string): TableState;
```

The state after clicking a column's sort button: ascending first, then descending on a second click.

| Parameter | Type | Description |
| --- | --- | --- |
| `state` | `TableState` | The current state. |
| `column` | `string` | The column key. |

**Returns:** `TableState`

**Since:** 1.0.0

### `ariaSort()`

```ts
function ariaSort(state: TableState, column: string): 'ascending' | 'descending' | 'none';
```

The `aria-sort` value of a column.

| Parameter | Type | Description |
| --- | --- | --- |
| `state` | `TableState` | The state. |
| `column` | `string` | The column key. |

**Returns:** `'ascending' | 'descending' | 'none'`

**Since:** 1.0.0

### `sortIcon()`

```ts
function sortIcon(state: TableState, column: string): 'chevrons-up-down' | 'arrow-up' | 'arrow-down';
```

The design-system icon name for a column's sort button.

| Parameter | Type | Description |
| --- | --- | --- |
| `state` | `TableState` | The state. |
| `column` | `string` | The column key. |

**Returns:** `'chevrons-up-down' | 'arrow-up' | 'arrow-down'`

**Since:** 1.0.0

### `pageSelectionState()`

```ts
function pageSelectionState(pageKeys: string[], selected: Array<string | number>): PageSelectionState;
```

The state of the page's "select all" checkbox.

| Parameter | Type | Description |
| --- | --- | --- |
| `pageKeys` | `string[]` | The keys of the rows on the page. |
| `selected` | `Array<string \| number>` | The selected keys. |

**Returns:** `PageSelectionState`

**Since:** 1.0.0

### `togglePageSelection()`

```ts
function togglePageSelection(pageKeys: string[], selected: string[], checked: boolean, max?: number): string[];
```

The selection after toggling the page's "select all" checkbox: every row on the page added (up to `max`), or every row on the page removed.

| Parameter | Type | Description |
| --- | --- | --- |
| `pageKeys` | `string[]` | The keys of the rows on the page. |
| `selected` | `string[]` | The selected keys. |
| `checked` | `boolean` | Whether the checkbox is now checked. |
| `max` | `number` | The most rows that can be selected one by one (default unlimited); pass `table.selection.max`. |

**Returns:** `string[]`

**Since:** 1.0.0

### `offersSelectAll()`

```ts
function offersSelectAll(count: number, pageCount: number, total: number, allMatching: boolean): boolean;
```

Whether to offer "Select all :count matching rows": the whole page is selected and more rows match.

| Parameter | Type | Description |
| --- | --- | --- |
| `count` | `number` | How many rows are selected. |
| `pageCount` | `number` | How many rows the page shows. |
| `total` | `number` | How many rows match. |
| `allMatching` | `boolean` | Whether every matching row is already selected. |

**Returns:** `boolean`

**Since:** 1.0.0

### `bulkActionBody()`

```ts
function bulkActionBody(
  table: Pick<ResourceTableProps, 'state' | 'bulkActions'>,
  action: string,
  selected: string[],
  allMatching: boolean,
): Record<string, unknown>;
```

The body of a bulk action request: the table query plus `action`, `selected` (empty when `allMatching`), `all_matching` and the action's `token` when it has one.

| Parameter | Type | Description |
| --- | --- | --- |
| `table` | `Pick<ResourceTableProps, 'state' \| 'bulkActions'>` | The table. |
| `action` | `string` | The action key. |
| `selected` | `string[]` | The selected keys. |
| `allMatching` | `boolean` | Whether every matching row is selected. |

**Returns:** `Record<string, unknown>`, the body to `POST` to `table.urls.bulk`.

**Since:** 1.0.0

```ts
import { router } from '@inertiajs/react';
import { bulkActionBody } from '@artisanpack-ui/ecommerce-admin-core';

if (null !== table.urls.bulk) {
  router.post(table.urls.bulk, bulkActionBody(table, 'delete', selected, allMatching));
}
```

### `exportLimit()`

```ts
function exportLimit(headers: { get(name: string): string | null }): number | null;
```

The row count of an export that was cut short, read from `EXPORT_LIMIT_HEADER`.

| Parameter | Type | Description |
| --- | --- | --- |
| `headers` | `{ get(name: string): string \| null }` | The export response's headers, such as a `fetch()` response's `headers`. |

**Returns:** `number | null`, `null` for a full export.

**Since:** 1.0.0

### `localityLabelsFor()`

```ts
function localityLabelsFor(
  labels: Record<string, { region: string; postal_code: string }>,
  country: string | null | undefined,
): { region: string; postal_code: string };
```

The region and postal-code labels of an address form for a country, falling back to the `*` entry.

| Parameter | Type | Description |
| --- | --- | --- |
| `labels` | `Record<string, { region: string; postal_code: string }>` | The form's `localityLabels` (see `AddressFormProps`). |
| `country` | `string \| null \| undefined` | The chosen country code. |

**Returns:** `{ region: string; postal_code: string }`

**Since:** 1.0.0

### `PageSelectionState`

```ts
type PageSelectionState = 'checked' | 'unchecked' | 'indeterminate';
```

The state of a "select every row on this page" checkbox.

## Orders

Client logic for the order screens (`orders.ts`).

### `refundLineAmount()`

```ts
function refundLineAmount(
  item: Pick<OrderRefundItem, 'quantity' | 'totalAmount' | 'remainingAmount'>,
  quantity: number,
): number;
```

The amount to pre-fill for refunding units of an item: the item's total shared out per unit, capped at what is left to refund on it.

| Parameter | Type | Description |
| --- | --- | --- |
| `item` | `Pick<OrderRefundItem, 'quantity' \| 'totalAmount' \| 'remainingAmount'>` | The item, from the refunds panel's `items`. |
| `quantity` | `number` | The units being refunded. |

**Returns:** `number`, in minor units.

**Since:** 1.0.0

### `bulkSubstatusOptions()`

```ts
function bulkSubstatusOptions(statuses: readonly string[], options: Record<string, ControlOption[]>): ControlOption[];
```

The sub-statuses the "Change sub-status" bulk action can offer for a selection: those of the one status every selected order shares, or none when the statuses differ.

| Parameter | Type | Description |
| --- | --- | --- |
| `statuses` | `readonly string[]` | The selected orders' statuses (or `matchingStatuses` for "all matching"). |
| `options` | `Record<string, ControlOption[]>` | `bulkSubstatus.options`. |

**Returns:** `ControlOption[]`

**Since:** 1.0.0

### `colorContrastWarning()`

```ts
function colorContrastWarning(hex: string): { surface: 'light' | 'dark'; ratio: string } | null;
```

The surface a status color is too faint on, as the order statuses page warns. A sub-status color draws a dot and an icon, so it needs WCAG's 3:1 non-text contrast against both the light (`#FAFCFE`) and dark (`#191D22`) page surfaces.

| Parameter | Type | Description |
| --- | --- | --- |
| `hex` | `string` | The color, `#rrggbb`. |

**Returns:** `{ surface, ratio }` (the ratio to two decimals), or `null` when it passes or isn't a hex color.

**Since:** 1.0.0

### `contrastRatio()`

```ts
function contrastRatio(first: string, second: string): number;
```

The WCAG contrast ratio of two `#rrggbb` colors.

| Parameter | Type | Description |
| --- | --- | --- |
| `first` | `string` | One color. |
| `second` | `string` | The other color. |

**Returns:** `number`, from 1 to 21.

**Since:** 1.0.0

## Products

Client logic for the product screens (`products.ts`): the form's tabs, the variable panel's variant generator and the unsaved-changes warning.

### `PRODUCT_FORM_TABS`

```ts
const PRODUCT_FORM_TABS: readonly ProductFormTab[] = [
  'general',
  'pricing',
  'inventory',
  'shipping',
  'tax',
  'organization',
  'linked',
  'media',
  'panel',
  'activity',
];
```

The product form's tabs, in order.

**Since:** 1.0.0

### `productFormTabFor()`

```ts
function productFormTabFor(field: string): ProductFormTab;
```

The tab a form field is on, as the server's `ProductForm::tabFor()`. Unknown fields are on `general`.

| Parameter | Type | Description |
| --- | --- | --- |
| `field` | `string` | An error key, such as `prices.0.price_amount`. |

**Returns:** `ProductFormTab`

**Since:** 1.0.0

### `productFormErrorTabs()`

```ts
function productFormErrorTabs(errors: Record<string, unknown>): ProductFormTab[];
```

The tabs with errors, in tab order: name them in the error alert, mark them, and switch to the first.

| Parameter | Type | Description |
| --- | --- | --- |
| `errors` | `Record<string, unknown>` | The page's `errors`. |

**Returns:** `ProductFormTab[]`

**Since:** 1.0.0

### `unsavedChangesMessage()`

```ts
function unsavedChangesMessage(): string;
```

The translated browser prompt when leaving a form with unsaved changes: "You have unsaved changes. Leave without saving?".

**Returns:** `string`

**Since:** 1.0.0

### `missingVariantCombinations()`

```ts
function missingVariantCombinations(
  attributes: readonly VariableAttribute[],
  variants: readonly Pick<VariableVariant, 'options'>[],
  max: number,
): VariantCombination[] | null;
```

The combinations of the variation attributes' values that no variant has yet, the first attribute varying slowest. Stops growing past four times `max`, so a huge matrix can't lock the page.

| Parameter | Type | Description |
| --- | --- | --- |
| `attributes` | `readonly VariableAttribute[]` | The panel's attributes. |
| `variants` | `readonly Pick<VariableVariant, 'options'>[]` | The panel's variants. |
| `max` | `number` | The panel's `maxVariants`. |

**Returns:** `VariantCombination[] | null`, `null` when there is no variation attribute or one has no labelled value.

**Since:** 1.0.0

### `newVariantRow()`

```ts
function newVariantRow(
  combination: VariantCombination,
  attributes: readonly VariableAttribute[],
  currencies: readonly string[],
): VariableVariant;
```

A new variant row for a combination, named from its values ("S / Red"), with an empty price per currency and no stock.

| Parameter | Type | Description |
| --- | --- | --- |
| `combination` | `VariantCombination` | Attribute uid → value uid. |
| `attributes` | `readonly VariableAttribute[]` | The panel's attributes. |
| `currencies` | `readonly string[]` | The panel's `currencies`. |

**Returns:** `VariableVariant`

**Since:** 1.0.0

### `variantMatrixSize()`

```ts
function variantMatrixSize(attributes: readonly VariableAttribute[], max: number): number;
```

How many variants the variation attributes make, capped at four times `max`, for "This makes N variants".

| Parameter | Type | Description |
| --- | --- | --- |
| `attributes` | `readonly VariableAttribute[]` | The panel's attributes. |
| `max` | `number` | The panel's `maxVariants`. |

**Returns:** `number`

**Since:** 1.0.0

### `variantSkuClashes()`

```ts
function variantSkuClashes(variants: readonly Pick<VariableVariant, 'name' | 'sku'>[]): Record<number, string>;
```

The rows whose SKU an earlier row already uses (ignoring case and surrounding spaces), mapped to that earlier row's name, for "Already used by …".

| Parameter | Type | Description |
| --- | --- | --- |
| `variants` | `readonly Pick<VariableVariant, 'name' \| 'sku'>[]` | The panel's variants. |

**Returns:** `Record<number, string>`, row index → the earlier row's name.

**Since:** 1.0.0

### `VariantCombination`

```ts
type VariantCombination = Record<string, string>;
```

A variant combination: attribute uid → value uid.

## Settings

Client logic for the settings screen (`settings.ts`).

### `settingFieldName()`

```ts
function settingFieldName(key: string): string;
```

A setting's key in the page's `form` and in validation errors: the setting key with `__` for dots, so the key doesn't nest. The server's `SettingsForm::field()` does the same.

| Parameter | Type | Description |
| --- | --- | --- |
| `key` | `string` | The setting key, such as `checkout.reservation_ttl_minutes`. |

**Returns:** `string`, such as `checkout__reservation_ttl_minutes`.

**Since:** 1.0.0

### `newSettingMapRow()`

```ts
function newSettingMapRow(): SettingMapRow;
```

An empty row for a `map` (key/value) setting, with a fresh `_uid`.

**Returns:** `SettingMapRow`

**Since:** 1.0.0

### `pendingBaseCurrency()`

```ts
function pendingBaseCurrency(form: Record<string, unknown> | null, baseCurrency: string): string | null;
```

The new base currency a save would set, when it differs from the current one, so the page asks before saving.

| Parameter | Type | Description |
| --- | --- | --- |
| `form` | `Record<string, unknown> \| null` | The page's `form`. |
| `baseCurrency` | `string` | The page's `baseCurrency`. |

**Returns:** `string | null`, the upper-cased new code, or `null`.

**Since:** 1.0.0

## Prop types

Every page's props are typed, by area, under `types/` and exported from the package root as types only (`import type`). A page's props are `AdminPageProps<TProps>`: its own props plus the shared `ecommerceAdmin` prop and Inertia's `errors`. Prop shapes are what the server sends; the types carry no runtime code.

```ts
import type { OrderShowPageProps } from '@artisanpack-ui/ecommerce-admin-core';
```

### Shared props

The `ecommerceAdmin` prop every admin page receives, built by `Support\SharedProps`. Guide: [Shared props](../frontend/shared-props.md).

```ts
interface EcommerceAdminSharedProps {
  locale: string;
  direction: 'ltr' | 'rtl';
  routes: { namePrefix: string; base: string };
  toasts: AdminToast[];
  store: AdminStoreProps;
  nav: AdminNavProps;
  spotlight: SpotlightProps | null;
  realtime: RealtimeProps;
  [key: string]: unknown;
}

type AdminPageProps<TProps extends object = Record<string, never>> = TProps & {
  ecommerceAdmin: EcommerceAdminSharedProps;
  errors: Record<string, string>;
};

interface AdminToast {
  title: string;
  description: string | null;
  color: 'success' | 'warning' | 'error' | 'info';
}
```

`routes.namePrefix` is the route-name prefix (such as `artisanpack.ecommerce.admin.`) and `routes.base` the dashboard URL. The index signature holds keys added by the `ap.ecommerceAdminInertia.sharedProps` filter.

### Common value props

```ts
interface MoneyProps {
  amount: number;
  currency: string;
  formatted: string;
  tone: 'negative' | null;
}

interface TimeProps {
  iso: string;
  relative: string;
  full: string;
}

interface StatusBadgeProps {
  type: string;
  value: string;
  label: string;
  color: 'primary' | 'secondary' | 'accent' | 'neutral' | 'success' | 'warning' | 'error' | 'info';
  hex: string | null;
  typeLabel: string;
}

interface BroadcastReload {
  event: string;
  only: string[];
  announcement: string;
}
```

`MoneyProps.amount` is in minor units and `formatted` is the string to show. `StatusBadgeProps.type` is `system`, `payment`, `fulfillment`, `review`, `shipment` or `substatus`, `hex` is a dot color drawn instead of the badge color's dot, and `typeLabel` is the visually hidden prefix, such as "Order status:". On the broadcast named by `BroadcastReload.event`, reload the `only` props with `router.reload()`, sending the event in the `realtime.header` header, then announce `announcement` politely.

### Resource table props

```ts
interface ResourceTableProps<TCells extends Record<string, unknown> = Record<string, unknown>> {
  screen: string;
  caption: string;
  columns: TableColumn[];
  rows: TableRow<TCells>[];
  filters: TableFilter[];
  bulkActions: TableBulkAction[];
  state: TableState;
  perPageValues: number[];
  filtersActive: boolean;
  filterCount: number;
  pagination: TablePagination;
  selection: { selectable: boolean; max: number };
  urls: { bulk: string | null; export: string | null };
}

interface TableColumn {
  key: string;
  label: string;
  sortable: boolean;
  class: string;
  numeric: boolean;
  component: string | null;
  labelHidden: boolean;
}

interface TableRow<TCells extends Record<string, unknown> = Record<string, unknown>> {
  key: string;
  label: string;
  cells: TCells;
  [extra: string]: unknown;
}

interface TableBulkAction {
  key: string;
  label: string;
  icon: string;
  confirm: string | null;
  download: boolean;
  token: string | null;
}

interface TableState {
  search: string;
  filters: Record<string, TableFilterValue>;
  sort: string;
  direction: 'asc' | 'desc';
  perPage: number;
}
```

A column's `component` is the `tableCells` client registry key that draws its cell (`null` for text), and `numeric` aligns it to the inline end. A bulk action with `confirm` is destructive and needs its `token`; one with `download` answers with a file, so post it outside Inertia. `selection.selectable` is false when the user may run no bulk action, and `selection.max` caps how many rows can be ticked one by one.

### Extension point props

The shapes a satellite's server half produces and its client component receives.

```ts
interface OrderPanel<TProps = Record<string, unknown>> {
  key: string;
  component: string;
  props: TProps;
}

interface CustomerTab {
  key: string;
  label: string;
  component: string;
}

interface CustomerTabContent<TProps = Record<string, unknown>> {
  key: string;
  component: string;
  props: TProps | null;
}

interface SettingsTabContent<TProps = Record<string, unknown>> {
  key: string;
  component: string;
  props: TProps | null;
}

interface ProductTypePanelProps<
  TState extends Record<string, unknown> = Record<string, unknown>,
  TProps extends Record<string, unknown> = Record<string, unknown>,
> {
  type: string;
  component: string;
  label: string;
  state: TState;
  props: TProps;
}
```

The order page sends its panels as `panels: { main: OrderPanel[]; side: OrderPanel[] }`. A tab's `props` is `null` when its provider sent nothing or failed; show the tab empty. A product type panel edits `form.panelState`, which starts as `state`, and its errors arrive under `panelState.*`. A dashboard widget is a `DashboardWidget`: `{ key, label, width: 'full' | 'half', component, props }`, where the core widgets (`kpis`, `sales`, `low-stock`, `recent-orders`) have typed props and any other `component` has `Record<string, unknown>`.

### Form control props

```ts
interface PickerFieldProps {
  type: string;
  available: boolean;
  searchUrl: string | null;
  options: ControlOption[];
}

interface ControlOption {
  value: string | number;
  label: string;
  description?: string | null;
  disabled?: boolean;
}

interface ConfigFormProps {
  registry: string;
  entry: string;
  model: string;
  mode: 'form' | 'empty' | 'json';
  fields: ConfigFormField[];
  values: Record<string, unknown> | string;
  weekdays?: Weekday[];
  maxRows?: number;
}
```

A picker without a source (`available` false) shows the unavailable notice; otherwise `GET searchUrl` with `search`, `selected[]` and `exclude[]` answers `{ options }` (`PickerSearchResponse`). A config form's `values` is an object, or JSON text in `json` mode; its settings post under `model`.

## Types by module

Every exported type, with the module it is declared in.

### Common

`types/common.ts`: Value props many pages share.

| Type | Description |
| --- | --- |
| `MoneyProps` | An amount, as `Inertia\Presenters\MoneyPresenter` sends it. |
| `StatusBadgeProps` | A status badge, as `Inertia\Presenters\StatusBadgePresenter` sends it. |
| `BroadcastReload` | A screen's reload for one admin broadcast. |

### Shared

`types/shared.ts`: The shared `ecommerceAdmin` prop.

| Type | Description |
| --- | --- |
| `AdminToast` | A toast queued on the server (`Support\Toasts`). |
| `EcommerceAdminSharedProps` | The `ecommerceAdmin` prop shared with every admin page. |
| `AdminPageProps` | The props of an admin page: its own props plus the shared ones. |

### Layout

`types/layout.ts`: The sidebar, command palette and real-time props inside the shared prop.

| Type | Description |
| --- | --- |
| `AdminNavBadgeTone` | The badge tone of a navigation entry. |
| `AdminNavItem` | One sidebar entry. |
| `AdminNavSection` | One sidebar section; the top section has no label. |
| `AdminNavProps` | The sidebar navigation. |
| `AdminStoreProps` | The store shown in the sidebar. |
| `SpotlightItem` | A command palette result. |
| `SpotlightGroup` | A group of command palette results. |
| `SpotlightProps` | The command palette, or null when it is off. |
| `RealtimeProps` | The real-time settings: subscribe with Laravel Echo when enabled. |

### Table

`types/table.ts`: Resource tables.

| Type | Description |
| --- | --- |
| `ControlOption` | An option in the design system's shape (`Support\ControlOptions`). |
| `TableColumn` | A table column. |
| `TableRow` | A table row: its key, the name its checkbox reads ("Select :row"), its cells by column key, and any extra data the screen adds (such as `url`). |
| `TableFilterType` | A filter's type. |
| `TableFilter` | A table filter. |
| `TableFilterValue` | A filter's value: a string (`select`, `boolean`, `text`), a list (`multiselect`), or a range (`date-range`, `number-range`). |
| `TableBulkAction` | A bulk action. |
| `TableState` | What the table shows, as the server understood the request. |
| `TablePagination` | The table's paging. |
| `ResourceTableProps` | A resource table. |

### Forms

`types/forms.ts`: Pickers, addresses and config forms.

| Type | Description |
| --- | --- |
| `PickerFieldProps` | An entity picker (`Support\Pickers::field()`). |
| `PickerSearchResponse` | The picker search response. |
| `AddressProps` | An address for display (`AddressPresenter::present()`). |
| `AddressFormField` | A field of an address form. |
| `AddressFormProps` | An address form (`AddressPresenter::form()`). |
| `ConfigFieldType` | A config form field type. |
| `ConfigFormField` | A config form field. |
| `Weekday` | A weekday chip. |
| `ConfigFormProps` | A config form (`Support\ConfigForms::present()`). |
| `ProductTypeWarningProps` | The read-only warning for a product whose type is not installed. |

### Activity

`types/activity.ts`: Times, notes and timelines.

| Type | Description |
| --- | --- |
| `TimeProps` | A moment (`TimePresenter`): ISO for `<time datetime>`, a relative time and the full localized date. |
| `ActivitySubject` | The subject of notes or a timeline. |
| `NoteProps` | A note. |
| `NotesProps` | The notes of an order or customer (`NotesPresenter`). |
| `TimelineEntry` | A timeline entry. |
| `TimelineFilter` | A timeline filter. |
| `TimelineProps` | A timeline (`TimelinePresenter`); the JSON route answers the same shape. |

### Dashboard

`types/dashboard.ts`: The dashboard and its widgets.

| Type | Description |
| --- | --- |
| `DashboardKpi` | One key figure. |
| `SparklineChart` | The sales sparkline's geometry, on a `width`×`height` viewBox. |
| `DashboardSalesProps` | The 30-day sales widget. |
| `DashboardLowStockRow` | One low-stock row. |
| `DashboardLowStockProps` | The lowest-stock widget. |
| `DashboardRecentOrder` | One recent order. |
| `DashboardRecentOrdersProps` | The recent-orders widget. |
| `DashboardWidget` | One dashboard widget. |
| `DashboardLinkSection` | A section of links, for a role that sees no widget. |
| `DashboardProps` | The dashboard's own props. |
| `DashboardPageProps` | The dashboard page's props. |

### Orders

`types/orders.ts`: The orders list, order page, its panels and the order statuses page.

| Type | Description |
| --- | --- |
| `OrderDate` | A localized date, with its ISO form for `<time datetime>`. |
| `OrdersTableCells` | The orders list's cells (keys are the column keys). |
| `OrdersBulkSubstatusProps` | The "Change sub-status" bulk action's choices. |
| `OrdersNewOrdersProps` | The "new orders" notice. |
| `OrdersIndexPageProps` | The orders list's props. |
| `OrderBadges` | An order's four status badges. |
| `OrderItemRow` | One item row on the order page. |
| `OrderTotalLine` | One totals line. |
| `OrderDetailProps` | The order's own details. |
| `OrderBoardAssignment` | One board the order is on. |
| `OrderBoardsProps` | The Boards card. |
| `OrderStatusPanelProps` | The status panel. |
| `OrderShipment` | One shipment in the fulfillment panel. |
| `OrderFulfillmentPanelProps` | The fulfillment panel (`fulfillment`). |
| `OrderRefundItem` | One item in the refund dialog. |
| `OrderRefundsPanelProps` | The refunds panel (`refunds`). |
| `OrderEditDraft` | An order edit draft, as the editor keeps it and sends it. |
| `OrderEditNewLine` | An added line, as the server prices it. |
| `OrderEditPreviewResponse` | The preview route's answer. |
| `OrderEditProductResponse` | The product route's answer. |
| `OrderEditPanelProps` | The edit panel (`edits`). |
| `OrderPanel` | One panel on the order page. |
| `OrderShowPageProps` | An order's page props. |
| `OrderSubstatusRow` | One sub-status row on the order statuses page. |
| `OrderStatusesPageProps` | The order statuses page's props. |
| `OrderSubstatusDeletion` | The delete confirmation's answer. |

### Products

`types/products.ts`: The products list, product form, type panels and product import.

| Type | Description |
| --- | --- |
| `ProductsTableCells` | The products list's cells (keys are the column keys). |
| `ProductsBulkOptions` | The category and tag choices of the inline bulk actions. |
| `ProductsIndexPageProps` | The products list's props. |
| `ProductPriceRow` | A price row of the product form. |
| `ProductGalleryRow` | A gallery image: a media-library item or a URL. |
| `ProductRelationType` | The linked-products relation types. |
| `ProductFormValues` | The product form's fields, under the names validation errors use. |
| `ProductFormTab` | A product form tab. |
| `ProductTypePanelProps` | A type panel (`ProductTypePanelRegistry::present()`). |
| `ProductRelationList` | A linked-products list. |
| `ProductFormPageProps` | The product form's props. |
| `VariableAttributeValue` | A variable product's attribute value. |
| `VariableAttribute` | A variable product's attribute. |
| `VariableVariant` | A variable product's variant row. |
| `VariablePanelState` | The `variable` panel's state. |
| `VariablePanelProps` | The `variable` panel's props. |
| `DigitalPanelFile` | A `digital` panel file row. |
| `DigitalPanelState` | The `digital` panel's state. |
| `DigitalPanelProps` | The `digital` panel's props. |
| `ChildrenPanelRow` | A `children` panel row (grouped and bundled products). |
| `ChildrenPanelState` | The `children` panel's state. |
| `ChildrenPanelProps` | The `children` panel's props. |
| `ProductVariantsResponse` | The `products.variants` JSON response. |
| `ProductImportStep` | A product import's step. |
| `ProductImportReportRow` | A dry-run row. |
| `ProductImportPageProps` | The product import screen's props. |
| `ProductImportProgress` | The polled `products.import.progress` response. |

### Catalog

`types/catalog.ts`: Categories, tags, inventory, digital files, license keys and reviews.

| Type | Description |
| --- | --- |
| `CategoryTreeRow` | A row of the category tree, in display order. |
| `CategoryFormValues` | The category form's fields. |
| `CategoriesPageProps` | The category tree's props. |
| `CategoryForm` | A category's edit form (`GET categories/{category}/edit`). |
| `CategoryDeletion` | A category's delete confirmation (`GET categories/{category}/delete`). |
| `TagsTableCells` | The tags list's cells. |
| `TagsPageProps` | The tags list's props. |
| `TagMergeConfirmation` | The merge confirmation for a target tag. |
| `InventoryTableCells` | The inventory list's cells. |
| `InventoryPageProps` | The inventory list's props. |
| `InventoryAdjustment` | The Adjust dialog (`GET inventory/{item}/adjust`). |
| `InventoryBulkReportRow` | A row of a checked bulk adjustment. |
| `InventoryBulkReport` | A checked bulk adjustment. |
| `DigitalFilesTableCells` | The digital files list's cells. |
| `DigitalFileFormValues` | The digital file form's fields. |
| `DigitalFilesPageProps` | The digital files list's props. |
| `DigitalFileForm` | A file's drawer form (`GET digital-files/{file}/edit`). |
| `LicenseKeyUsage` | A key's activation usage. |
| `LicenseKeyStatus` | A key's status badge. |
| `LicenseKeyRevocation` | The revoke confirmation of a key. |
| `LicenseKeysTableCells` | The license keys list's cells. |
| `LicenseKeysPageProps` | The license keys list's props. |
| `LicenseKeyMachine` | A machine a key is active on. |
| `LicenseKeyActivationsDrawer` | The activations drawer (`GET license-keys/{key}/activations`). |
| `ReviewRating` | A rating, with its accessible name ("4 out of 5"). |
| `ReviewModerationAction` | A moderation button: each but the review's own status. |
| `ReviewsTableCells` | The reviews list's cells. |
| `ReviewsPageProps` | The reviews list's props. |
| `ReviewDetail` | The review drawer (`GET reviews/{review}`). |

### Customers

`types/customers.ts`: The customers list, customer page and its tabs.

| Type | Description |
| --- | --- |
| `CustomersTableCells` | The customers list's cells (keys are the column keys). |
| `CustomersIndexPageProps` | The customers list's props. |
| `CustomerDetails` | The customer's details, for the header and the Contact card. |
| `CustomerStats` | The header stats. |
| `CustomerDeletion` | The delete-and-anonymize dialog. |
| `CustomerTab` | A tab on the customer page. |
| `CustomerTabContent` | The open tab with its props. |
| `CustomerShowPageProps` | A customer's page props. |
| `CustomerOrderRow` | One order on the Orders tab. |
| `CustomerOrdersTabProps` | The Orders tab (`orders`). |
| `CustomerAddressValues` | The address form's values (`label`, the default flags and the address fields). |
| `CustomerSavedAddress` | A saved address. |
| `CustomerAddressesTabProps` | The Addresses tab (`addresses`). |
| `CustomerPreferencesTabProps` | The Notification preferences tab (`notifications`). |
| `CustomerTabPropsMap` | The built-in tabs' props by tab key: `notes` is `NotesProps` and `activity` is `TimelineProps` (keep its filter and length in the URL as `timeline_filter` and `timeline_limit`). |

### Promotions

`types/promotions.ts`: The promotions list, promotion form and rule builder.

| Type | Description |
| --- | --- |
| `PromotionState` | A promotion state. |
| `PromotionStateBadge` | A promotion's state badge (`PromotionPresenter::stateBadge()`). |
| `PromotionSourceBadge` | A promotion's source badge (`PromotionPresenter::sourceBadge()`). |
| `PromotionsTableCells` | The promotions list's cells (keys are the column keys). |
| `PromotionsIndexPageProps` | The promotions list's props. |
| `RuleBuilderOption` | A rule type the builder offers. |
| `RuleBuilderRow` | One rule row. |
| `RuleBuilderList` | One list of rules (`conditions` or `actions`). |
| `RuleBuilderProps` | The rule builder (`Support\RuleBuilder::present()`). |
| `RuleSummaryResponse` | The rule summary preview's response (`POST` `{ rules }` to `urls.summary`). |
| `PromotionFormValues` | The promotion form's fields. |
| `PromotionFormTab` | A promotion form tab. |
| `PromotionCouponRow` | A coupon code row. |
| `PromotionCouponsProps` | The coupons tab (`CouponsPresenter::present()`). |
| `PromotionUsageProps` | The usage tab (`UsagePresenter::present()`). |
| `PromotionFormPageProps` | The promotion form's props. |

### Shipping

`types/shipping.ts`: The shipping zones and methods page.

| Type | Description |
| --- | --- |
| `ShippingZoneForm` | The values a zone's drawer posts (and starts from when editing). |
| `ShippingMethodForm` | The values a method's drawer posts, besides `config` (the settings, from the type's `ConfigFormProps`: an object, or JSON text in `json` mode). |
| `ShippingMethodRow` | A shipping method in its zone. |
| `ShippingZoneRow` | A shipping zone row. |
| `ShippingCoverageCountry` | A country in the coverage warning. |
| `ShippingCoverage` | Which countries no active zone covers. |
| `ShippingPageProps` | The shipping page's props. |
| `ShippingMethodConfig` | A method type's settings form, loaded when the drawer opens or the type changes. |
| `ShippingDeletion` | The delete confirmation of a zone (with its methods) or a method. |

### Tax

`types/tax.ts`: The tax classes and rates page.

| Type | Description |
| --- | --- |
| `TaxProviderProps` | The active tax provider. |
| `TaxClassUsage` | What uses a tax class. |
| `TaxClassRow` | A tax class row. |
| `TaxRateForm` | The values a rate's form or row posts. |
| `TaxRatesTableCells` | The rates table's cells (keys are the column keys). |
| `TaxRateRow` | A rates table row: the values the row's edit controls start from, the update URL and its action names. |
| `TaxPageProps` | The tax page's props. |
| `TaxClassDeletion` | A tax class's delete confirmation. |
| `TaxImportReport` | The dry run of a rates CSV. |

### Settings

`types/settings.ts`: The settings page.

| Type | Description |
| --- | --- |
| `SettingsTabKind` | What a settings tab shows: a form built from an engine settings group, a custom tab's component (from the `settingsTabs` client registry), or the read-only satellites list. |
| `SettingsNavTab` | A link in the settings section nav. |
| `SettingsOpenTab` | The open tab. |
| `SettingType` | A setting's control type, from its engine definition (`string` draws as a text input). |
| `SettingMapRow` | One row of a `map` (key/value) setting. |
| `SettingFormValue` | A form value: a bool for `boolean`, a list of option values for `multiselect`, rows for `map`, and a string for every other type (`list` holds one entry per line). |
| `SettingReset` | The reset button and confirmation of a setting changed from its configured default. |
| `SettingField` | One setting row. |
| `SettingSecretStatus` | A gateway credential's status. |
| `SettingsGateways` | The payments tab's registered gateways. |
| `SatelliteRow` | A row of the satellites tab. |
| `SettingsTabContent` | A custom tab with its props: draw `component` from the `settingsTabs` client registry. |
| `BaseCurrencyChange` | A base-currency change waiting to be confirmed. |
| `SettingsShowPageProps` | The settings page's props. |

### Reports

`types/reports.ts`: The reports page.

| Type | Description |
| --- | --- |
| `ReportPreset` | A date preset. |
| `ReportInterval` | A bucket size. |
| `ReportOptions` | The report's range and options, normalized by the server. |
| `ReportQuery` | A report's query string, without the defaults: what the screen sends to `reports.show` (and `reports.export`). |
| `ReportTab` | A link tab to a report. |
| `ReportControls` | The report's select options. |
| `ReportInvalid` | Why the report could not run: shown as a warning alert in place of the results, with Export disabled. |
| `ReportNotice` | A currency-conversion notice above the results. |
| `ReportEmpty` | Nothing to report: the empty state, with a longer range to try. |
| `ReportKpi` | A key figure. |
| `ReportPlot` | The plot of a chart over time: the design system's chart geometry, the same the Livewire admin draws. |
| `ReportBar` | One bar of a ranked list. |
| `ReportChart` | The chart: a plot over time, or a ranked bar list. |
| `ReportColumn` | A table column. |
| `ReportRow` | A table row: one formatted cell per column. |
| `ReportTable` | The report's table, the chart's data equivalent. |
| `ReportProps` | The props of one report. |
| `ReportPageProps` | The page props of `EcommerceAdmin/Reports/Show`. |

### Kanban

`types/kanban.ts`: The kanban boards pages.

| Type | Description |
| --- | --- |
| `KanbanBoardCreateForm` | The values the new-board dialog posts (and starts from). |
| `KanbanBoardRow` | A board on the boards list, in routing order. |
| `KanbanBoardsPageProps` | The boards list's props. |
| `KanbanBoardDeletion` | A board's delete confirmation. |
| `KanbanBoardForm` | The values a board's page posts, besides `rules` (the routing rules from `RuleBuilderProps`) and `replace_complex_rules`. |
| `KanbanColumnForm` | The values a column's drawer posts (and starts from when editing). |
| `KanbanColumnWidget` | A card widget on a column. |
| `KanbanColumnRow` | A column on a board, left to right. |
| `KanbanColumnsProps` | The columns section of a board's page. |
| `KanbanColumnDeletion` | A column's delete confirmation. |
| `KanbanAutomationForm` | The values an automation's drawer posts, besides `config` (the trigger's settings from its `ConfigFormProps`: an object, or JSON text in `json` mode), `rules` (the conditions from `RuleBuilderProps`), `clear_secret` and `replace_complex_conditions`. |
| `KanbanAutomationRow` | An automation on a board, with what its edit drawer starts from. |
| `KanbanAutomationsProps` | The automations section of a board's page. |
| `KanbanTriggerConfig` | A trigger's settings form, loaded when the trigger changes. |
| `KanbanAutomationDeletion` | An automation's delete confirmation. |
| `KanbanBoardPageProps` | A board's page props. |

### Notifications

`types/notifications.ts`: The notification templates pages.

| Type | Description |
| --- | --- |
| `NotificationLastEdited` | When a template row was last edited. |
| `NotificationTemplateRow` | One channel and locale of a template, in the list. |
| `NotificationTemplateGroup` | The templates of one key (one card), by label. |
| `NotificationTemplatesPageProps` | The notification templates list's props. |
| `NotificationTemplateError` | A template source or preview problem. |
| `NotificationDiagnostic` | A code editor diagnostic. |
| `NotificationSmsSegments` | How an SMS splits: "`characters` / `limit` characters · `messages` messages". |
| `NotificationPreview` | A rendered preview, as the edit page's `preview` prop and the preview route's JSON. |
| `NotificationTemplateForm` | The values the editor posts. |
| `NotificationTemplateEditPageProps` | The notification template editor's props. |

### Webhooks

`types/webhooks.ts`: The webhook subscriptions and deliveries pages.

| Type | Description |
| --- | --- |
| `WebhookSubscriptionForm` | The values a subscription's drawer posts. |
| `WebhookConfirmation` | A confirmed one-time write (rotate secret, delete): show `title` in an alert dialog, then send `token` to `url`. |
| `WebhookEvents` | A subscription's events: one "All events" badge, or each event. |
| `WebhookState` | A subscription's state badge. |
| `WebhookSubscriptionsTableCells` | The subscriptions table's cells (keys are the column keys). |
| `WebhookSubscriptionRow` | A subscriptions table row, with the edit drawer's values (null when the user may not edit it). |
| `WebhooksPageProps` | The subscriptions list's props. |
| `WebhookDeliveryStatus` | A delivery's status badge, with the endpoint's HTTP code ("HTTP 502"). |
| `WebhookDeliveriesTableCells` | The deliveries table's cells (keys are the column keys). |
| `WebhookDeliveryDrawer` | A delivery's drawer (JSON). |
| `WebhookDisabledNotice` | Why a subscription is off. |
| `WebhookShowPageProps` | A subscription's page props. |
