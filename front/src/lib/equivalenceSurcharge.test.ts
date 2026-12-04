import { describe, expect, it } from 'vitest';
import { allowedSurchargeRates, surchargeRateForNewVat, usualSurchargeRate } from './equivalenceSurcharge';

describe('equivalence surcharge rates', () => {
  it.each([
    [21, [0, 5.2, 1.75]],
    [10, [0, 1.4]],
    [4, [0, 0.5]],
    [0, [0]],
    [20, [0]],
  ])('allows the rates that go with %s%% VAT', (vat, rates) => {
    expect(allowedSurchargeRates(vat)).toEqual(rates);
  });

  it('uses 5.2 % as the usual rate for 21 % VAT, not the tobacco one', () => {
    expect(usualSurchargeRate(21)).toBe(5.2);
    expect(usualSurchargeRate(7)).toBe(0);
  });

  it('keeps a rate that still applies when the VAT changes, otherwise picks the usual one', () => {
    expect(surchargeRateForNewVat(1.75, 21)).toBe(1.75);
    expect(surchargeRateForNewVat(5.2, 10)).toBe(1.4);
    expect(surchargeRateForNewVat(0, 21)).toBe(5.2);
    expect(surchargeRateForNewVat(1.4, 0)).toBe(0);
  });
});
