import { CLIENT_HOOK_PREFIX, HOOKS } from '../src';

it('prefixes every client hook name', () => {
  for (const name of Object.values(HOOKS)) {
    expect(name.startsWith(CLIENT_HOOK_PREFIX)).toBe(true);
  }

  expect(HOOKS.register).toBe('ap.ecommerceAdmin.register');
});
