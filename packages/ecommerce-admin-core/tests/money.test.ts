import {
  InvalidAmountError,
  MINUS,
  PERCENT_SCALE,
  formatMoney,
  fromDecimal,
  subunit,
  toDecimal,
  toMajor,
  toMinor,
} from '../src';

describe('subunit', () => {
  it.each([
    ['USD', 2],
    ['jpy', 0],
    ['BHD', 3],
    ['NOT-A-CODE', 2],
  ])('%s has %d digits', (currency, digits) => {
    expect(subunit(currency)).toBe(digits);
  });
});

describe('toDecimal', () => {
  it.each([
    [1050, 2, false, '10.50'],
    [5, 2, false, '0.05'],
    [-5, 2, false, '-0.05'],
    [1000, 0, false, '1000'],
    [-1000, 0, false, '-1000'],
    [82500000, PERCENT_SCALE, true, '8.25'],
    [100000000, PERCENT_SCALE, true, '10'],
  ])('%d at scale %d', (value, scale, trim, expected) => {
    expect(toDecimal(value, scale, trim)).toBe(expected);
  });
});

describe('fromDecimal', () => {
  it.each([
    ['10.50', 2, 1050],
    ['10,50', 2, 1050],
    ['1,234.56', 2, 123456],
    ['1.234,56', 2, 123456],
    ['1 234,56', 2, 123456],
    ["1'234.56", 2, 123456],
    ['1,234', 2, 123400],
    ['1.234.567', 2, 123456700],
    ['0.5', 2, 50],
    ['-3', 2, -300],
    ['-0', 2, 0],
    ['1000.00', 0, 1000],
    ['1.234', 3, 1234],
    ['8.25', PERCENT_SCALE, 82500000],
  ])('%s at scale %d → %d', (input, scale, expected) => {
    expect(fromDecimal(input, scale)).toBe(expected);
  });

  it('reads empty text as null', () => {
    expect(fromDecimal('  ', 2)).toBeNull();
  });

  it.each([
    ['abc', 'is not a number'],
    ['--5', 'is not a number'],
    ['1,2.34', 'is not a number'],
    ['1.2.3', 'is not a number'],
    ['.', 'is not a number'],
    ['0.505', 'decimal places'],
    ['99999999999999999', 'too large'],
  ])('refuses %s', (input, message) => {
    expect(() => fromDecimal(input, 2)).toThrow(InvalidAmountError);
    expect(() => fromDecimal(input, 2)).toThrow(message);
  });
});

describe('currency helpers', () => {
  it('converts between major and minor units', () => {
    expect(toMajor(1050, 'USD')).toBe('10.50');
    expect(toMajor(1050, 'JPY')).toBe('1050');
    expect(toMinor('10.5', 'USD')).toBe(1050);
    expect(toMinor('', 'USD')).toBeNull();
  });

  it('formats amounts with the locale and a true minus sign', () => {
    expect(formatMoney(123456, 'usd', 'en')).toBe('$1,234.56');
    expect(formatMoney(-500, 'USD')).toBe(`${MINUS}$5.00`);
    expect(formatMoney(1000, 'JPY', 'ja_JP')).toMatch(/1,000$/);
    expect(formatMoney(123456, 'EUR', 'de-DE')).toMatch(/^1\.234,56\s€$/);
  });
});
