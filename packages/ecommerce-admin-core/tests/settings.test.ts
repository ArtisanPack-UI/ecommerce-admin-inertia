import { describe, expect, it } from 'vitest';
import { newSettingMapRow, pendingBaseCurrency, settingFieldName } from '../src';

describe('settingFieldName', () => {
  it('swaps dots for double underscores', () => {
    expect(settingFieldName('checkout.reservation_ttl_minutes')).toBe(
      'checkout__reservation_ttl_minutes',
    );
    expect(settingFieldName('gateways.stripe.capture_method')).toBe(
      'gateways__stripe__capture_method',
    );
    expect(settingFieldName('base_currency')).toBe('base_currency');
  });
});

describe('newSettingMapRow', () => {
  it('makes empty rows with distinct uids', () => {
    const first = newSettingMapRow();
    const second = newSettingMapRow();

    expect(first).toMatchObject({ key: '', value: '' });
    expect(first._uid).not.toBe('');
    expect(first._uid).not.toBe(second._uid);
  });
});

describe('pendingBaseCurrency', () => {
  it('returns the new code only when it changes', () => {
    expect(pendingBaseCurrency({ base_currency: 'eur ' }, 'USD')).toBe('EUR');
    expect(pendingBaseCurrency({ base_currency: 'usd' }, 'USD')).toBeNull();
    expect(pendingBaseCurrency({ store_name: 'Acme' }, 'USD')).toBeNull();
    expect(pendingBaseCurrency(null, 'USD')).toBeNull();
  });
});
