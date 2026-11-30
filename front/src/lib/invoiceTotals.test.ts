import { describe, expect, it } from 'vitest';
import { computeTotals } from './invoiceTotals';

describe('computeTotals', () => {
  it('adds base and VAT of every line', () => {
    const totals = computeTotals([
      { quantity: 1, unitCents: 2200, vatPercent: 21 },
      { quantity: 1, unitCents: 2800, vatPercent: 10.5 },
    ]);

    expect(totals).toEqual({ baseCents: 5000, vatCents: 462 + 294, totalCents: 5756 });
  });

  it('multiplies by quantity and rounds VAT per line, like the API', () => {
    // 3 x 0.33 € at 21 % = 20.79 cents of VAT, rounded to 21
    const totals = computeTotals([
      { quantity: 3, unitCents: 33, vatPercent: 21 },
      { quantity: 3, unitCents: 33, vatPercent: 21 },
    ]);

    expect(totals).toEqual({ baseCents: 198, vatCents: 42, totalCents: 240 });
  });

  it('ignores lines that are not filled in yet', () => {
    const totals = computeTotals([
      { quantity: 2, unitCents: 1000, vatPercent: 21 },
      { quantity: 1, unitCents: NaN, vatPercent: 21 },
    ]);

    expect(totals).toEqual({ baseCents: 2000, vatCents: 420, totalCents: 2420 });
  });
});
