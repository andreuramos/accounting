import { describe, expect, it } from 'vitest';
import { computeTotals } from './invoiceTotals';

describe('computeTotals', () => {
  it('adds base and VAT of every line', () => {
    const totals = computeTotals([
      { quantity: 1, unitCents: 2200, vatPercent: 21, surchargePercent: 0 },
      { quantity: 1, unitCents: 2800, vatPercent: 10.5, surchargePercent: 0 },
    ]);

    expect(totals).toEqual({ baseCents: 5000, vatCents: 462 + 294, surchargeCents: 0, totalCents: 5756 });
  });

  it('multiplies by quantity and rounds VAT per line, like the API', () => {
    // 3 x 0.33 € at 21 % = 20.79 cents of VAT, rounded to 21
    const totals = computeTotals([
      { quantity: 3, unitCents: 33, vatPercent: 21, surchargePercent: 0 },
      { quantity: 3, unitCents: 33, vatPercent: 21, surchargePercent: 0 },
    ]);

    expect(totals).toEqual({ baseCents: 198, vatCents: 42, surchargeCents: 0, totalCents: 240 });
  });

  it('adds the equivalence surcharge, rounded per line like the API', () => {
    // 3 x 12.50 € at 5.2 % = 195 cents; 9.99 € at 1.4 % = 13.986 cents, rounded to 14
    const totals = computeTotals([
      { quantity: 3, unitCents: 1250, vatPercent: 21, surchargePercent: 5.2 },
      { quantity: 1, unitCents: 999, vatPercent: 10, surchargePercent: 1.4 },
    ]);

    expect(totals).toEqual({ baseCents: 4749, vatCents: 788 + 100, surchargeCents: 195 + 14, totalCents: 5846 });
  });

  it('ignores lines that are not filled in yet', () => {
    const totals = computeTotals([
      { quantity: 2, unitCents: 1000, vatPercent: 21, surchargePercent: 0 },
      { quantity: 1, unitCents: NaN, vatPercent: 21, surchargePercent: 0 },
    ]);

    expect(totals).toEqual({ baseCents: 2000, vatCents: 420, surchargeCents: 0, totalCents: 2420 });
  });
});
