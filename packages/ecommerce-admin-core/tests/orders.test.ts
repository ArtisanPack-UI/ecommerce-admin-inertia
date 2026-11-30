import {
  bulkSubstatusOptions,
  colorContrastWarning,
  contrastRatio,
  refundLineAmount,
} from '../src';

describe('refundLineAmount', () => {
  const shirt = { quantity: 3, totalAmount: 3_000, remainingAmount: 3_000 };

  it.each([
    [0, 0],
    [1, 1_000],
    [2, 2_000],
    [3, 3_000],
    [9, 3_000],
    [-1, 0],
  ])('%d units → %d', (quantity, amount) => {
    expect(refundLineAmount(shirt, quantity)).toBe(amount);
  });

  it('caps the amount at what is left to refund on the item', () => {
    expect(refundLineAmount({ ...shirt, remainingAmount: 500 }, 2)).toBe(500);
  });

  it('shares an odd total down to whole minor units', () => {
    expect(refundLineAmount({ quantity: 3, totalAmount: 1_000, remainingAmount: 1_000 }, 1)).toBe(
      333,
    );
  });

  it('refunds nothing for an item without units or a bad quantity', () => {
    expect(refundLineAmount({ quantity: 0, totalAmount: 500, remainingAmount: 500 }, 1)).toBe(0);
    expect(refundLineAmount(shirt, Number.NaN)).toBe(0);
  });
});

describe('bulkSubstatusOptions', () => {
  const options = {
    processing: [{ value: '1', label: 'Packing' }],
    pending: [{ value: '2', label: 'Awaiting payment' }],
  };

  it("offers the shared status's sub-statuses", () => {
    expect(bulkSubstatusOptions(['processing', 'processing'], options)).toEqual([
      { value: '1', label: 'Packing' },
    ]);
  });

  it('offers none for mixed statuses, no selection, or a status without sub-statuses', () => {
    expect(bulkSubstatusOptions(['processing', 'pending'], options)).toEqual([]);
    expect(bulkSubstatusOptions([], options)).toEqual([]);
    expect(bulkSubstatusOptions(['failed'], options)).toEqual([]);
  });
});

describe('colorContrastWarning', () => {
  it('matches the PHP ColorContrast ratios', () => {
    expect(contrastRatio('#FDE68A', '#FAFCFE').toFixed(2)).toBe('1.21');
    expect(contrastRatio('#1E3A8A', '#191D22').toFixed(2)).toBe('1.63');
    expect(contrastRatio('#808080', '#FAFCFE').toFixed(2)).toBe('3.84');
  });

  it('warns about the surface a color is too faint on', () => {
    expect(colorContrastWarning('#FDE68A')).toEqual({ surface: 'light', ratio: '1.21' });
    expect(colorContrastWarning('#1e3a8a')).toEqual({ surface: 'dark', ratio: '1.63' });
  });

  it('passes a color with 3:1 on both surfaces, and ignores anything that is not a hex color', () => {
    expect(colorContrastWarning('#3B82F6')).toBeNull();
    expect(colorContrastWarning('#808080')).toBeNull();
    expect(colorContrastWarning('blue')).toBeNull();
  });
});
