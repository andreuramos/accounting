export interface DraftLine {
  quantity: number;
  /** unit price, in cents */
  unitCents: number;
  vatPercent: number;
  surchargePercent: number;
}

export interface Totals {
  baseCents: number;
  vatCents: number;
  surchargeCents: number;
  totalCents: number;
}

/**
 * Same calculation as the API (InvoiceAggregate): VAT and surcharge are rounded per line,
 * then lines are added up, so the preview matches the rendered invoice.
 */
export function computeTotals(lines: DraftLine[]): Totals {
  let baseCents = 0;
  let vatCents = 0;
  let surchargeCents = 0;
  for (const { quantity, unitCents, vatPercent, surchargePercent } of lines) {
    if (![quantity, unitCents, vatPercent, surchargePercent].every(Number.isFinite)) continue;
    baseCents += unitCents * quantity;
    vatCents += Math.round((unitCents * vatPercent * quantity) / 100);
    surchargeCents += Math.round((unitCents * surchargePercent * quantity) / 100);
  }
  return { baseCents, vatCents, surchargeCents, totalCents: baseCents + vatCents + surchargeCents };
}

export function lineBaseCents({ quantity, unitCents }: DraftLine): number {
  return Number.isFinite(quantity) && Number.isFinite(unitCents) ? quantity * unitCents : 0;
}
