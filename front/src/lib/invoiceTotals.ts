export interface DraftLine {
  quantity: number;
  /** unit price, in cents */
  unitCents: number;
  vatPercent: number;
}

export interface Totals {
  baseCents: number;
  vatCents: number;
  totalCents: number;
}

/**
 * Same calculation as the API (InvoiceAggregate): VAT is rounded per line,
 * then lines are added up, so the preview matches the rendered invoice.
 */
export function computeTotals(lines: DraftLine[]): Totals {
  let baseCents = 0;
  let vatCents = 0;
  for (const { quantity, unitCents, vatPercent } of lines) {
    if (!Number.isFinite(quantity) || !Number.isFinite(unitCents) || !Number.isFinite(vatPercent)) continue;
    baseCents += unitCents * quantity;
    vatCents += Math.round((unitCents * vatPercent * quantity) / 100);
  }
  return { baseCents, vatCents, totalCents: baseCents + vatCents };
}

export function lineBaseCents({ quantity, unitCents }: DraftLine): number {
  return Number.isFinite(quantity) && Number.isFinite(unitCents) ? quantity * unitCents : 0;
}
