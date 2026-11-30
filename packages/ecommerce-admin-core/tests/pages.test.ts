import {
  ECOMMERCE_ADMIN_PAGE_PREFIX,
  EcommerceAdminPageNotFoundError,
  createPageResolver,
  isEcommerceAdminPage,
} from '../src';

describe('isEcommerceAdminPage', () => {
  it.each([
    ['EcommerceAdmin/Dashboard', true],
    ['EcommerceAdmin/Orders/Show', true],
    ['EcommerceAdmin/', false],
    ['Dashboard', false],
    ['EcommerceAdminX/Dashboard', false],
  ])('%s → %s', (name, expected) => {
    expect(isEcommerceAdminPage(name)).toBe(expected);
  });

  it('matches the prefix the controllers use', () => {
    expect(ECOMMERCE_ADMIN_PAGE_PREFIX).toBe('EcommerceAdmin/');
  });
});

describe('createPageResolver', () => {
  const Dashboard = { name: 'Dashboard' };
  const OrdersIndex = { name: 'OrdersIndex' };

  it('resolves short and full keys, unwrapping default exports', async () => {
    const resolve = createPageResolver<object>({
      Dashboard: () => Promise.resolve({ default: Dashboard }),
      'EcommerceAdmin/Orders/Index': () => Promise.resolve(OrdersIndex),
    });

    await expect(resolve('EcommerceAdmin/Dashboard')).resolves.toBe(Dashboard);
    await expect(resolve('EcommerceAdmin/Orders/Index')).resolves.toBe(OrdersIndex);
  });

  it('rejects an unknown page with its name', async () => {
    const resolve = createPageResolver<object>({});

    await expect(resolve('EcommerceAdmin/Nope')).rejects.toBeInstanceOf(
      EcommerceAdminPageNotFoundError,
    );
    await expect(resolve('EcommerceAdmin/Nope')).rejects.toMatchObject({
      pageName: 'EcommerceAdmin/Nope',
    });
  });

  it('maps import.meta.glob keys under a base folder to page names', async () => {
    const resolve = createPageResolver<object>(
      {
        './pages/Dashboard.tsx': () => Promise.resolve({ default: Dashboard }),
        './pages/Orders/Index.vue': () => Promise.resolve({ default: OrdersIndex }),
      },
      { base: './pages/' },
    );

    await expect(resolve('EcommerceAdmin/Dashboard')).resolves.toBe(Dashboard);
    await expect(resolve('EcommerceAdmin/Orders/Index')).resolves.toBe(OrdersIndex);
  });
});
