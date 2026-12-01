---
title: Localization
menu_order: 65
meta_description: The admin's nine languages, how translations reach the React and Vue pages, overriding strings, plural forms and right-to-left layouts.
---

# Localization

Every user-facing string in the admin is translatable, on the server with Laravel's `__()` and `trans_choice()` and in the browser with the functions of the same names from `@artisanpack-ui/ecommerce-admin-core`. The package ships JSON catalogs for nine languages.

## Shipped languages

| Language | Locale | File |
|---|---|---|
| English | `en` | `lang/en.json` |
| Spanish | `es` | `lang/es.json` |
| French | `fr` | `lang/fr.json` |
| German | `de` | `lang/de.json` |
| Brazilian Portuguese | `pt_BR` | `lang/pt_BR.json` |
| Japanese | `ja` | `lang/ja.json` |
| Simplified Chinese | `zh_CN` | `lang/zh_CN.json` |
| Italian | `it` | `lang/it.json` |
| Arabic | `ar` | `lang/ar.json` |

> **Note:** The Brazilian Portuguese, Japanese, Simplified Chinese, Italian and Arabic catalogs are machine-translated and waiting for review by native speakers. Corrections are welcome as issues or pull requests.

The strings are keyed by their English text and are the same strings as ecommerce-admin-livewire's, so one translation serves both admins. The admin follows the application locale (`app()->getLocale()`).

The catalogs load in the service provider's `register()`, so they're read even when another package calls `__()` while booting.

## How translations reach the browser

The React and Vue pages don't call the server for strings. Instead:

1. The root view embeds the current locale's catalog as JSON in `<script type="application/json" id="ecommerce-admin-translations">`, built by `Translations::json()`.
2. `loadTranslations()` from `-core` reads that element once, and takes the locale from `<html lang>` (`pt-BR` becomes `pt_BR`).
3. `__()` and `trans_choice()` look strings up in it. A key with no translation falls back to itself, so English needs no catalog in the browser.

```ts
import { __, loadTranslations, trans_choice } from '@artisanpack-ui/ecommerce-admin-core';

loadTranslations();

__('Orders');
__('Order #:number', { number: 1001 });
trans_choice(':count order|:count orders', count);
```

Call `loadTranslations()` once in your entry, before the first page renders. Calling it again only reloads the same catalog. Replacements (`:name`, `:Name`, `:NAME`) and plural selection follow Laravel's rules, so a string reads the same in PHP and JavaScript. `setTranslations()` sets a catalog directly, for tests and stories.

What the catalog holds:

- **Only the admin's keys.** `Translations::catalogue()` takes its keys from the package's `lang/en.json` and looks each one up through Laravel's translator. A key that isn't in the package's English catalog never reaches the browser.
- **Only real translations.** A key whose value is the key itself is left out, so the English catalog is empty and the client falls back to the keys.
- **Your overrides.** Values come from the translator, so overrides in `lang/vendor/ecommerce-admin/{locale}.json` and in your app's `lang/{locale}.json` apply.

The catalog is sent with the first page only; Inertia visits between admin pages don't resend it. Each PHP process builds a locale's catalog once and keeps it; `Translations::flush()` forgets them (see [Advanced](advanced.md#performance)).

## Changing the locale

The admin reads the locale on each request, so set it the usual way, for example in a middleware added to `admin.middleware`:

```php
// app/Http/Middleware/SetAdminLocale.php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetAdminLocale
{
	public function handle( Request $request, Closure $next ): Response
	{
		app()->setLocale( $request->user()?->locale ?? config( 'app.locale' ) );

		return $next( $request );
	}
}
```

Because the catalog only arrives with a full page load, switching the locale needs one. After the user changes their language, send them on with `Inertia::location()` (or a plain link) rather than an Inertia visit, so the root view embeds the new catalog and sets the new `lang` and `dir`.

## Overriding strings

Publish the catalogs:

```bash
php artisan vendor:publish --tag=ecommerce-admin-inertia-lang
```

They are copied to `lang/vendor/ecommerce-admin/`, the same folder ecommerce-admin-livewire reads, so one set of overrides serves both admins. The package loads that folder after its own, so a string there wins. Edit only the strings you want to change; the keys are the English text, as with any JSON catalog.

```json
{
    "Orders": "Sales orders"
}
```

An override in `lang/vendor/ecommerce-admin/en.json` changes the English wording too.

## Adding a language

Copy `lang/en.json` to `lang/vendor/ecommerce-admin/{locale}.json` in your application and translate the values. Keep placeholders (`:count`), `|` plural segments and interval prefixes (`{0}`, `[2,*]`) intact. Consider contributing it back.

`<html dir>` is set for you when the language is written right to left. The browser's plural rules are matched by exact locale, as Laravel's are, so a locale Laravel doesn't list (and `-core` doesn't either) always uses the first segment.

### Plural forms

A plural segment is picked by the locale's plural rule, the same rule on the server and in the browser, so a catalog needs as many segments as its language has forms:

- **Arabic** has six forms (zero, one, two, 3–10, 11–99, other). Each plain `singular|plural` key has six segments in `ar.json`, and an override must have six too. With only two, Arabic shows the plural for one.
- **Japanese and Chinese** have one form, and the first segment always shows. Their catalogs give each plain `singular|plural` key a single segment that carries `:count`, written for any number. Interval keys such as `{0} …|[2,*] …` keep their segments, because the interval picks one before the plural rule runs.

## Notification templates

Notification templates are translated per template on the Notifications screen, not in the JSON catalogs. The locales offered are `en`, `es`, `fr` and `de` plus the store's default locale, less the ones the template is already translated into. Change the list with the `ap.ecommerceAdminInertia.notifications.locales` filter (see [Hooks](reference/hooks.md)):

```php
addFilter( 'ap.ecommerceAdminInertia.notifications.locales', function ( array $locales ): array {
	$locales[] = 'pt_BR';

	return $locales;
} );
```

## Formats that follow the engine

The server formats with the engine's helpers, so the admin and the storefront agree:

| What | Helper |
|---|---|
| Money | `MoneyFormatter` (server), `formatMoney()` from `-core` (browser) |
| Dates | `LocalizedDate` |
| The tax line label ("Tax", "IVA", "TVA", "USt.") | `TaxLabel` |

The tax label follows the locale, and a store can override it per locale in `artisanpack.ecommerce.localization.tax_labels` or on the Settings → Tax tab. Order totals, the order edit diff and the tax report use it.

## Right-to-left languages

The root view sets `<html dir="rtl">` when the locale's primary language is written right to left: `ar`, `ckb`, `dv`, `fa`, `he`, `ps`, `sd`, `ug`, `ur` or `yi` (`Translations::RTL_LANGUAGES`), regional forms such as `ar_EG` included. Pages also get the direction in `ecommerceAdmin.direction`. The admin's styles use logical properties, so the shell, cards, tables and icons flip with it, while keys, SKUs, URLs, money amounts, code and payloads stay left to right.

The admin always renders into its own root view, so right-to-left support works the same with or without cms-framework. A root view of your own must set `dir` itself; see [Root View](frontend/root-view.md#using-a-root-view-of-your-own).

## Translation lint

CI fails when a user-facing string in `src/` or `resources/` isn't wrapped in a translation function, or when a key is missing from any catalog. Run the same check locally from the package:

```bash
vendor/bin/testbench ecommerce:lint:translations --no-engine --path=src --path=resources --lang=lang
```

When you add a string, add it to all nine catalogs. Strings used only by the React and Vue pages must be in the package's `lang/en.json` too, or `Translations::catalogue()` won't send them.
