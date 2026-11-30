/**
 * Client registry contracts.
 *
 * The Livewire admin lets satellites add order panels, customer tabs,
 * product-type panels and settings tabs by registering Livewire components
 * in PHP registries. The React and Vue admins render components from these
 * client-side counterparts instead: a satellite (such as ecommerce-paypal)
 * registers its React or Vue component under the same key its PHP side uses,
 * and the server's props say which keys apply to the page.
 *
 * The registries hold any component type, so one contract serves both stacks.
 *
 * @since 1.0.0
 */

/**
 * One registered entry.
 *
 * @since 1.0.0
 */
export interface RegistryEntry<TComponent> {
  /** The entry's key, unique within its registry. */
  key: string;
  /** The React or Vue component that renders it. */
  component: TComponent;
  /** Sort order; lower first. Built-in entries use 10, 20, 30, …; the default is 100. */
  position: number;
}

/**
 * The options an entry is registered with.
 *
 * @since 1.0.0
 */
export interface RegisterOptions {
  /** Sort order; lower first. Defaults to 100. */
  position?: number;
}

/**
 * A keyed, ordered set of components.
 *
 * @since 1.0.0
 */
export interface ClientRegistry<
  TComponent,
  TEntry extends RegistryEntry<TComponent> = RegistryEntry<TComponent>,
  TOptions extends RegisterOptions = RegisterOptions,
> {
  /** Adds an entry, or replaces the one with the same key. */
  register(key: string, component: TComponent, options?: TOptions): void;
  /** Removes an entry. */
  unregister(key: string): void;
  /** Whether an entry is registered. */
  has(key: string): boolean;
  /** One entry, or undefined. */
  get(key: string): TEntry | undefined;
  /** Every entry, by position then key. */
  all(): TEntry[];
}

/**
 * An order detail panel, rendered in the page's `main` or `side` column.
 *
 * @since 1.0.0
 */
export interface OrderPanelEntry<TComponent> extends RegistryEntry<TComponent> {
  /** The column: `main` or `side`. */
  column: OrderPanelColumn;
}

/**
 * The columns of the order detail page.
 *
 * @since 1.0.0
 */
export type OrderPanelColumn = 'main' | 'side';

/**
 * The options an order panel is registered with.
 *
 * @since 1.0.0
 */
export interface OrderPanelOptions extends RegisterOptions {
  /** The column. Defaults to `main`. */
  column?: OrderPanelColumn;
}

/**
 * The order panel registry: entries also sort into columns.
 *
 * @since 1.0.0
 */
export interface OrderPanelRegistry<TComponent> extends ClientRegistry<
  TComponent,
  OrderPanelEntry<TComponent>,
  OrderPanelOptions
> {
  /** The panels in one column, by position then key. */
  forColumn(column: OrderPanelColumn): OrderPanelEntry<TComponent>[];
}

/**
 * The registries the admin hands to the `ap.ecommerceAdmin.register` action.
 *
 * @since 1.0.0
 */
export interface EcommerceAdminRegistries<TComponent> {
  /** Order detail panels (spec §7.1). */
  orderPanels: OrderPanelRegistry<TComponent>;
  /** Customer detail tabs (spec §7.4). */
  customerTabs: ClientRegistry<TComponent>;
  /** Product form panels, keyed by the `component` the server names: the product type, or a shared key such as `children` (spec §7.2). */
  productTypePanels: ClientRegistry<TComponent>;
  /** Settings tabs (spec §7.6). */
  settingsTabs: ClientRegistry<TComponent>;
  /** Dashboard widgets, keyed by the `component` the server names (spec §8.2). */
  dashboardWidgets: ClientRegistry<TComponent>;
  /** Resource table cells, keyed by a column's `component` (spec §5.1). */
  tableCells: ClientRegistry<TComponent>;
}

/**
 * Thrown for a registration the registry cannot accept.
 *
 * @since 1.0.0
 */
export class RegistryError extends Error {
  constructor(message: string) {
    super(message);
    this.name = 'RegistryError';
  }
}

const DEFAULT_POSITION = 100;

/**
 * Sorts entries by position, then key, as the PHP registries do.
 *
 * @param a - One entry.
 * @param b - Another entry.
 * @returns The comparison.
 */
function byPosition(a: RegistryEntry<unknown>, b: RegistryEntry<unknown>): number {
  if (a.position !== b.position) {
    return a.position - b.position;
  }

  return a.key < b.key ? -1 : a.key > b.key ? 1 : 0;
}

/**
 * Creates an empty registry.
 *
 * @since 1.0.0
 *
 * @returns The registry.
 */
export function createClientRegistry<TComponent>(): ClientRegistry<TComponent> {
  const entries = new Map<string, RegistryEntry<TComponent>>();

  return {
    register(key, component, options = {}) {
      if ('' === key.trim() || null === component || undefined === component) {
        throw new RegistryError('A registry entry needs a key and a component.');
      }

      entries.set(key, { key, component, position: options.position ?? DEFAULT_POSITION });
    },
    unregister(key) {
      entries.delete(key);
    },
    has(key) {
      return entries.has(key);
    },
    get(key) {
      return entries.get(key);
    },
    all() {
      return [...entries.values()].sort(byPosition);
    },
  };
}

/**
 * Creates an empty order panel registry.
 *
 * @since 1.0.0
 *
 * @returns The registry.
 */
export function createOrderPanelRegistry<TComponent>(): OrderPanelRegistry<TComponent> {
  const entries = new Map<string, OrderPanelEntry<TComponent>>();

  return {
    register(key, component, options = {}) {
      const column = options.column ?? 'main';

      if ('' === key.trim() || null === component || undefined === component) {
        throw new RegistryError('An order panel needs a key and a component.');
      }

      if ('main' !== column && 'side' !== column) {
        throw new RegistryError(
          `Order panel "${key}" has unknown column "${String(column)}"; use "main" or "side".`,
        );
      }

      entries.set(key, { key, component, column, position: options.position ?? DEFAULT_POSITION });
    },
    unregister(key) {
      entries.delete(key);
    },
    has(key) {
      return entries.has(key);
    },
    get(key) {
      return entries.get(key);
    },
    all() {
      return [...entries.values()].sort(byPosition);
    },
    forColumn(column) {
      return [...entries.values()].filter((entry) => column === entry.column).sort(byPosition);
    },
  };
}

/**
 * Creates the set of registries the admin hands to `ap.ecommerceAdmin.register`.
 *
 * @since 1.0.0
 *
 * @returns Empty registries.
 */
export function createRegistries<TComponent>(): EcommerceAdminRegistries<TComponent> {
  return {
    orderPanels: createOrderPanelRegistry<TComponent>(),
    customerTabs: createClientRegistry<TComponent>(),
    productTypePanels: createClientRegistry<TComponent>(),
    settingsTabs: createClientRegistry<TComponent>(),
    dashboardWidgets: createClientRegistry<TComponent>(),
    tableCells: createClientRegistry<TComponent>(),
  };
}
