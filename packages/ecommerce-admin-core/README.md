# @artisanpack-ui/ecommerce-admin-core

Shared code for the ArtisanPack UI ecommerce admin's React and Vue front ends:

- **Page names and the resolver convention:** `isEcommerceAdminPage()`, `createPageResolver()`
- **Translations:** `__()`, `trans_choice()` and `loadTranslations()`, using the admin's own strings
- **Money helpers:** minor units, `fromDecimal()` / `toDecimal()` for inputs, `formatMoney()`
- **Client hook names** for `@artisanpack-ui/hooks-js` (`HOOKS`)
- **Client registry contracts** for order panels, customer tabs, product-type panels and settings tabs
- **Prop types** for every admin page
- **The admin stylesheet:** `@artisanpack-ui/ecommerce-admin-core/admin.css`

It is published from the [`artisanpack-ui/ecommerce-admin-inertia`](https://github.com/ArtisanPack-UI/ecommerce-admin-inertia) repo and shares its version number with the Composer package and with `@artisanpack-ui/ecommerce-admin-react` and `@artisanpack-ui/ecommerce-admin-vue`. You normally install it alongside one of those.

Matches `ecommerce-admin-livewire` 2.0.0 design.

## Installation

```bash
npm install @artisanpack-ui/ecommerce-admin-core
```

## Usage

```ts
import '@artisanpack-ui/ecommerce-admin-core/admin.css';
import { __, loadTranslations, trans_choice } from '@artisanpack-ui/ecommerce-admin-core';

loadTranslations();

__('Orders');
trans_choice(':count order|:count orders', 3);
```

See the [documentation](https://github.com/ArtisanPack-UI/ecommerce-admin-inertia/tree/main/docs) for the page names, the resolver convention and the full reference.

## License

MIT
