import {
  PRODUCT_FORM_TABS,
  missingVariantCombinations,
  newVariantRow,
  productFormErrorTabs,
  productFormTabFor,
  setTranslations,
  unsavedChangesMessage,
  variantMatrixSize,
  variantSkuClashes,
} from '../src';
import type { VariableAttribute } from '../src';

function attribute(
  uid: string,
  label: string,
  values: string[],
  isVariation = true,
): VariableAttribute {
  return {
    uid,
    id: null,
    key: '',
    label,
    is_variation: isVariation,
    values: values.map((value, index) => ({
      uid: `${uid}${index}`,
      id: null,
      value: null,
      label: value,
      swatch: '',
    })),
  };
}

const tee = (
  sizes = ['S', 'M', 'L', 'XL'],
  colours = ['Red', 'Blue', 'Green'],
): VariableAttribute[] => [
  attribute('size', 'Size', sizes),
  attribute('colour', 'Colour', colours),
];

afterEach(() => {
  setTranslations({});
});

describe('productFormTabFor', () => {
  it.each([
    ['name', 'general'],
    ['publishedAt', 'general'],
    ['prices.1.starts_at', 'pricing'],
    ['stockReason', 'inventory'],
    ['stockToken', 'inventory'],
    ['dimUnit', 'shipping'],
    ['taxClassKey', 'tax'],
    ['tagNames', 'organization'],
    ['relations.related.0', 'linked'],
    ['gallery.2.alt_text', 'media'],
    ['panelState.variants.0.sku', 'panel'],
    ['something_new', 'general'],
  ])('%s → %s', (field, tab) => {
    expect(productFormTabFor(field)).toBe(tab);
  });
});

describe('productFormErrorTabs', () => {
  it('lists the tabs with errors once each, in tab order', () => {
    expect(
      productFormErrorTabs({
        'prices.0.price_amount': 'x',
        name: 'x',
        'panelState.files': 'x',
        'prices.1.cost_amount': 'x',
      }),
    ).toEqual(['general', 'pricing', 'panel']);
  });

  it('knows every tab', () => {
    expect(PRODUCT_FORM_TABS).toHaveLength(10);
  });
});

describe('missingVariantCombinations', () => {
  it('makes one combination per pair of values, the first attribute varying slowest', () => {
    const combinations = missingVariantCombinations(tee(), [], 100);

    expect(combinations).toHaveLength(12);
    expect(combinations?.[0]).toEqual({ size: 'size0', colour: 'colour0' });
    expect(combinations?.[11]).toEqual({ size: 'size3', colour: 'colour2' });
  });

  it('leaves out combinations a variant already has, and ignores non-variation attributes', () => {
    const attributes = [
      ...tee(['S', 'M'], ['Red']),
      attribute('fabric', 'Fabric', ['Linen'], false),
    ];

    expect(
      missingVariantCombinations(
        attributes,
        [{ options: { colour: 'colour0', size: 'size0' } }],
        100,
      ),
    ).toEqual([{ size: 'size1', colour: 'colour0' }]);
  });

  it('needs a labelled value on every variation attribute', () => {
    expect(missingVariantCombinations([attribute('size', 'Size', [])], [], 100)).toBeNull();
    expect(missingVariantCombinations([attribute('size', 'Size', ['  '])], [], 100)).toBeNull();
    expect(missingVariantCombinations([], [], 100)).toBeNull();
  });

  it('stops growing a huge matrix', () => {
    const attributes = Array.from({ length: 12 }, (_, index) =>
      attribute(
        `a${index}`,
        `Attribute ${index}`,
        Array.from({ length: 50 }, (__, value) => `V${value}`),
      ),
    );

    expect((missingVariantCombinations(attributes, [], 100) ?? []).length).toBeLessThanOrEqual(450);
  });
});

describe('newVariantRow', () => {
  it('names the row from its values and prices every currency', () => {
    expect(newVariantRow({ size: 'size0', colour: 'colour1' }, tee(), ['USD', 'EUR'])).toEqual({
      id: null,
      name: 'S / Blue',
      sku: '',
      options: { size: 'size0', colour: 'colour1' },
      prices: { USD: null, EUR: null },
      stock: 0,
      stock_loaded: null,
      image_media_id: null,
      image_url: '',
    });
  });
});

describe('variantMatrixSize', () => {
  it("multiplies the variation attributes' values, capped", () => {
    expect(variantMatrixSize(tee(), 100)).toBe(12);
    expect(variantMatrixSize([], 100)).toBe(0);
    expect(
      variantMatrixSize(
        Array.from({ length: 5 }, (_, index) =>
          attribute(`a${index}`, 'A', ['1', '2', '3', '4', '5', '6', '7', '8', '9', '10']),
        ),
        100,
      ),
    ).toBe(400);
  });
});

describe('variantSkuClashes', () => {
  it('flags a SKU an earlier row uses, ignoring case and spaces', () => {
    expect(
      variantSkuClashes([
        { name: 'M / Navy', sku: 'MER-CRW-NV' },
        { name: 'L / Navy', sku: ' mer-crw-nv ' },
        { name: '', sku: 'OTHER' },
        { name: '', sku: 'other' },
        { name: 'Blank', sku: '' },
      ]),
    ).toEqual({ 1: 'M / Navy', 3: 'Variant 3' });
  });
});

describe('unsavedChangesMessage', () => {
  it('translates the prompt', () => {
    setTranslations({
      'You have unsaved changes. Leave without saving?': 'Cambios sin guardar. ¿Salir?',
    });

    expect(unsavedChangesMessage()).toBe('Cambios sin guardar. ¿Salir?');
  });
});
