/**
 * Client logic for the product screens: the form's tabs, the variable
 * panel's variant generator, and the unsaved-changes warning.
 *
 * @since 1.0.0
 */

import { __ } from './i18n';
import type { ProductFormTab, VariableAttribute, VariableVariant } from './types/products';

/**
 * The product form's tabs, in order.
 *
 * @since 1.0.0
 */
export const PRODUCT_FORM_TABS: readonly ProductFormTab[] = [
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

const TAB_FIELDS: Record<string, ProductFormTab> = {
  prices: 'pricing',
  sku: 'inventory',
  barcode: 'inventory',
  trackInventory: 'inventory',
  quantity: 'inventory',
  quantityLoaded: 'inventory',
  stockReason: 'inventory',
  stockToken: 'inventory',
  allowBackorder: 'inventory',
  lowStockThreshold: 'inventory',
  weight: 'shipping',
  weightUnit: 'shipping',
  length: 'shipping',
  width: 'shipping',
  height: 'shipping',
  dimUnit: 'shipping',
  isTaxable: 'tax',
  taxClassKey: 'tax',
  categoryIds: 'organization',
  tagNames: 'organization',
  isFeatured: 'organization',
  catalogPosition: 'organization',
  relations: 'linked',
  featuredMediaId: 'media',
  featuredImageUrl: 'media',
  gallery: 'media',
  panelState: 'panel',
};

/**
 * The tab a form field is on, as the server's `ProductForm::tabFor()`.
 *
 * @since 1.0.0
 *
 * @param field - An error key, such as `prices.0.price_amount`.
 * @returns The tab.
 */
export function productFormTabFor(field: string): ProductFormTab {
  return TAB_FIELDS[field.split('.')[0] ?? ''] ?? 'general';
}

/**
 * The tabs with errors, in tab order: name them in the error alert, mark
 * them, and switch to the first.
 *
 * @since 1.0.0
 *
 * @param errors - The page's `errors`.
 * @returns The tabs.
 */
export function productFormErrorTabs(errors: Record<string, unknown>): ProductFormTab[] {
  const tabs = new Set(Object.keys(errors).map(productFormTabFor));

  return PRODUCT_FORM_TABS.filter((tab) => tabs.has(tab));
}

/**
 * The browser prompt when leaving a form with unsaved changes.
 *
 * @since 1.0.0
 *
 * @returns The translated message.
 */
export function unsavedChangesMessage(): string {
  return __('You have unsaved changes. Leave without saving?');
}

/**
 * A variant combination: attribute uid → value uid.
 *
 * @since 1.0.0
 */
export type VariantCombination = Record<string, string>;

function comboKey(options: VariantCombination): string {
  return Object.keys(options)
    .sort()
    .map((attribute) => `${attribute}:${options[attribute] ?? ''}`)
    .join(',');
}

/**
 * The combinations of the variation attributes' values that no variant has
 * yet, the first attribute varying slowest (as Livewire's "Generate
 * variants"). Stops growing past four times `max`, so a huge matrix can't
 * lock the page.
 *
 * @since 1.0.0
 *
 * @param attributes - The panel's attributes.
 * @param variants - The panel's variants.
 * @param max - The panel's `maxVariants`.
 * @returns The missing combinations, or null when there is no variation
 *   attribute or one has no labelled value ("Add at least one value to each
 *   attribute used for variations first.").
 */
export function missingVariantCombinations(
  attributes: readonly VariableAttribute[],
  variants: readonly Pick<VariableVariant, 'options'>[],
  max: number,
): VariantCombination[] | null {
  const variation = attributes.filter((attribute) => attribute.is_variation);

  if (0 === variation.length) {
    return null;
  }

  let combinations: VariantCombination[] = [{}];

  for (const attribute of variation) {
    const values = attribute.values.filter((value) => '' !== value.label.trim());

    if (0 === values.length) {
      return null;
    }

    const next: VariantCombination[] = [];

    for (const combination of combinations) {
      for (const value of values) {
        next.push({ ...combination, [attribute.uid]: value.uid });
      }

      if (next.length > max * 4) {
        break;
      }
    }

    combinations = next;
  }

  const existing = new Set(variants.map((variant) => comboKey(variant.options ?? {})));

  return combinations.filter((combination) => !existing.has(comboKey(combination)));
}

/**
 * A new variant row for a combination, named from its values ("S / Red").
 *
 * @since 1.0.0
 *
 * @param combination - Attribute uid → value uid.
 * @param attributes - The panel's attributes.
 * @param currencies - The panel's `currencies`.
 * @returns The row.
 */
export function newVariantRow(
  combination: VariantCombination,
  attributes: readonly VariableAttribute[],
  currencies: readonly string[],
): VariableVariant {
  const labels = new Map<string, string>();

  for (const attribute of attributes) {
    for (const value of attribute.values) {
      labels.set(value.uid, value.label.trim());
    }
  }

  return {
    id: null,
    name: Object.values(combination)
      .map((uid) => labels.get(uid) ?? '')
      .join(' / '),
    sku: '',
    options: { ...combination },
    prices: Object.fromEntries(currencies.map((currency) => [currency, null])),
    stock: 0,
    stock_loaded: null,
    image_media_id: null,
    image_url: '',
  };
}

/**
 * How many variants the variation attributes make, capped at four times
 * `max` (for "This makes N variants").
 *
 * @since 1.0.0
 *
 * @param attributes - The panel's attributes.
 * @param max - The panel's `maxVariants`.
 * @returns The count.
 */
export function variantMatrixSize(attributes: readonly VariableAttribute[], max: number): number {
  const cap = max * 4;
  let size = 0;

  for (const attribute of attributes) {
    if (!attribute.is_variation) {
      continue;
    }

    size = Math.max(1, size) * attribute.values.length;

    if (size > cap) {
      return cap;
    }
  }

  return size;
}

/**
 * The rows whose SKU an earlier row already uses (case and spaces aside),
 * mapped to that earlier row's name ("Already used by …").
 *
 * @since 1.0.0
 *
 * @param variants - The panel's variants.
 * @returns Row index → the earlier row's name.
 */
export function variantSkuClashes(
  variants: readonly Pick<VariableVariant, 'name' | 'sku'>[],
): Record<number, string> {
  const seen = new Map<string, string>();
  const clashes: Record<number, string> = {};

  variants.forEach((variant, index) => {
    const sku = String(variant.sku ?? '')
      .trim()
      .toLowerCase();

    if ('' === sku) {
      return;
    }

    const earlier = seen.get(sku);

    if (undefined !== earlier) {
      clashes[index] = earlier;

      return;
    }

    const name = String(variant.name ?? '').trim();

    seen.set(sku, '' !== name ? name : __('Variant :number', { number: index + 1 }));
  });

  return clashes;
}
