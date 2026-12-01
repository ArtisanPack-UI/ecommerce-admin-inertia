/**
 * @artisanpack-ui/ecommerce-admin-core
 *
 * Shared code for the React and Vue ecommerce admins: prop types, page
 * names and the resolver convention, translations, money helpers, client
 * hook names and the client registry contracts. The admin's stylesheet is
 * `@artisanpack-ui/ecommerce-admin-core/admin.css`.
 *
 * @since 1.0.0
 */

export {
  ECOMMERCE_ADMIN_PAGE_PREFIX,
  EcommerceAdminPageNotFoundError,
  createPageResolver,
  isEcommerceAdminPage,
} from './pages';
export type { PageLoader, PageResolverOptions } from './pages';

export {
  TRANSLATIONS_ELEMENT_ID,
  __,
  choose,
  getLocale,
  loadTranslations,
  makeReplacements,
  pluralIndex,
  setTranslations,
  trans_choice,
} from './i18n';
export type { Replacements } from './i18n';

export {
  InvalidAmountError,
  MINUS,
  PERCENT_SCALE,
  formatMoney,
  fromDecimal,
  subunit,
  toDecimal,
  toMajor,
  toMinor,
} from './money';

export { CLIENT_HOOK_PREFIX, HOOKS } from './hooks';
export type { EcommerceAdminHookName } from './hooks';

export {
  RegistryError,
  createClientRegistry,
  createOrderPanelRegistry,
  createRegistries,
} from './registry';
export type {
  ClientRegistry,
  EcommerceAdminRegistries,
  OrderPanelColumn,
  OrderPanelEntry,
  OrderPanelOptions,
  OrderPanelRegistry,
  RegisterOptions,
  RegistryEntry,
} from './registry';

export {
  EXPORT_LIMIT_HEADER,
  ariaSort,
  bulkActionBody,
  exportLimit,
  isEmptyFilterValue,
  localityLabelsFor,
  offersSelectAll,
  pageSelectionState,
  sortIcon,
  tableQuery,
  togglePageSelection,
  toggleSort,
} from './table';
export type { PageSelectionState } from './table';

export type * from './types';

export {
  bulkSubstatusOptions,
  colorContrastWarning,
  contrastRatio,
  refundLineAmount,
} from './orders';

export {
  PRODUCT_FORM_TABS,
  missingVariantCombinations,
  newVariantRow,
  productFormErrorTabs,
  productFormTabFor,
  unsavedChangesMessage,
  variantMatrixSize,
  variantSkuClashes,
} from './products';
export type { VariantCombination } from './products';

export { newSettingMapRow, pendingBaseCurrency, settingFieldName } from './settings';
