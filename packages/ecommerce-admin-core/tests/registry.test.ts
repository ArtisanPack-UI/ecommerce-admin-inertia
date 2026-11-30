import {
  RegistryError,
  createClientRegistry,
  createOrderPanelRegistry,
  createRegistries,
} from '../src';

describe('createClientRegistry', () => {
  it('orders entries by position, then key, defaulting to 100', () => {
    const registry = createClientRegistry<string>();

    registry.register('notes', 'Notes', { position: 40 });
    registry.register('zeta', 'Zeta');
    registry.register('alpha', 'Alpha');
    registry.register('orders', 'Orders', { position: 10 });

    expect(registry.all().map((entry) => entry.key)).toEqual(['orders', 'notes', 'alpha', 'zeta']);
    expect(registry.get('zeta')).toEqual({ key: 'zeta', component: 'Zeta', position: 100 });
  });

  it('replaces and removes entries by key', () => {
    const registry = createClientRegistry<string>();

    registry.register('orders', 'Old');
    registry.register('orders', 'New', { position: 5 });

    expect(registry.get('orders')?.component).toBe('New');

    registry.unregister('orders');

    expect(registry.has('orders')).toBe(false);
    expect(registry.get('orders')).toBeUndefined();
  });

  it('refuses an entry without a key or component', () => {
    const registry = createClientRegistry<string | null>();

    expect(() => registry.register(' ', 'X')).toThrow(RegistryError);
    expect(() => registry.register('x', null)).toThrow(RegistryError);
  });
});

describe('createOrderPanelRegistry', () => {
  it('sorts panels into columns, main by default', () => {
    const registry = createOrderPanelRegistry<string>();

    registry.register('refunds', 'Refunds', { column: 'main', position: 20 });
    registry.register('fulfillment', 'Fulfillment', { column: 'main', position: 10 });
    registry.register('paypal', 'PayPal', { column: 'side' });
    registry.register('notes', 'Notes');

    expect(registry.forColumn('main').map((panel) => panel.key)).toEqual([
      'fulfillment',
      'refunds',
      'notes',
    ]);
    expect(registry.forColumn('side').map((panel) => panel.key)).toEqual(['paypal']);
    expect(registry.all()).toHaveLength(4);
    expect(registry.has('paypal')).toBe(true);
    expect(registry.get('paypal')?.column).toBe('side');

    registry.unregister('paypal');

    expect(registry.forColumn('side')).toEqual([]);
  });

  it('refuses an unknown column or a missing component', () => {
    const registry = createOrderPanelRegistry<string | undefined>();

    // @ts-expect-error: testing an invalid column from untyped JavaScript.
    expect(() => registry.register('x', 'X', { column: 'footer' })).toThrow('use "main" or "side"');
    expect(() => registry.register('x', undefined)).toThrow(RegistryError);
  });
});

describe('createRegistries', () => {
  it('hands out one empty registry per extension point', () => {
    const registries = createRegistries<string>();

    expect(Object.keys(registries)).toEqual([
      'orderPanels',
      'customerTabs',
      'productTypePanels',
      'settingsTabs',
      'dashboardWidgets',
      'tableCells',
    ]);
    expect(registries.orderPanels.all()).toEqual([]);
    expect(registries.settingsTabs.all()).toEqual([]);
  });
});
