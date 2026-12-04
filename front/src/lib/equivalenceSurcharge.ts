// Same table as the API (EquivalenceSurchargeRates): Ley 37/1992, art. 161.
// Tobacco (1.75) is taxed at the general 21% VAT; the first rate is the usual one.
const RATES_BY_VAT_PERCENT: Record<number, number[]> = {
  21: [5.2, 1.75],
  10: [1.4],
  4: [0.5],
};

export function allowedSurchargeRates(vatPercent: number): number[] {
  return [0, ...(RATES_BY_VAT_PERCENT[vatPercent] ?? [])];
}

export function usualSurchargeRate(vatPercent: number): number {
  return RATES_BY_VAT_PERCENT[vatPercent]?.[0] ?? 0;
}

/** The line's rate after its VAT changed: kept if it still applies, otherwise the usual one. */
export function surchargeRateForNewVat(currentRate: number, vatPercent: number): number {
  return currentRate !== 0 && allowedSurchargeRates(vatPercent).includes(currentRate)
    ? currentRate
    : usualSurchargeRate(vatPercent);
}
