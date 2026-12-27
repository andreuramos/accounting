import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { IncomeDetail } from '../api/incomes';
import type { SimplifiedInvoiceDetail } from '../api/invoices';
import { invoice, json, mockApi, renderApp, simplifiedInvoice, taxData } from '../test/utils';

const salesLine = (concept: string, base: number, vatPercent: number, vat: number) => ({
  concept,
  quantity: 1,
  unit_price_cents: base,
  vat_percent: vatPercent,
  base_amount_cents: base,
  vat_amount_cents: vat,
  equivalence_surcharge_percent: 0,
  equivalence_surcharge_amount_cents: 0,
  total_amount_cents: base + vat,
});

const sales: IncomeDetail = {
  id: 58,
  amount_cents: 59504,
  description: 'Christmas market',
  date: '2026-11-29',
  invoice: {
    ...simplifiedInvoice(),
    emitter_tax_address: 'C Major 1, 07001',
    receiver_tax_address: null,
    lines: [salesLine('Christmas market', 41322, 21, 8678), salesLine('Christmas market', 18182, 10, 1818)],
  } satisfies SimplifiedInvoiceDetail,
};

function renderIncome(income: IncomeDetail | Response) {
  mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET income/58': () => (income instanceof Response ? income : json(income)),
  });
  renderApp('/incomes/58');
}

describe('IncomePage', () => {
  it('shows sales without an invoice with their lines per VAT rate and totals', async () => {
    renderIncome(sales);

    expect(await screen.findByRole('heading', { name: 'Christmas market' })).toBeInTheDocument();
    expect(screen.getByText('Sales without an invoice')).toBeInTheDocument();
    // the income's amount, and the base in the totals
    expect(screen.getAllByText('€595.04')).toHaveLength(2);
    expect(screen.getByText(/Paid on November 29, 2026/)).toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Qty' })).not.toBeInTheDocument();
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('€86.78')).toBeInTheDocument();
    expect(within(rows[1]).getByText('21%')).toBeInTheDocument();
    expect(within(rows[2]).getByText('€18.18')).toBeInTheDocument();
    expect(within(rows[2]).getByText('10%')).toBeInTheDocument();
    expect(within(rows.at(-1)!).getByText('€700.00')).toBeInTheDocument();
  });

  it('links an income from an invoice to the invoice', async () => {
    renderIncome({
      ...sales,
      description: 'invoice 2026-00087',
      invoice: { ...invoice(), emitter_tax_address: 'C Major 1, 07001', receiver_tax_address: 'C Major 23', lines: [] },
    });

    expect(await screen.findByRole('link', { name: 'Invoice 2026-00087' })).toHaveAttribute(
      'href',
      '/invoices/2026-00087',
    );
  });

  it('says when the income does not exist', async () => {
    renderIncome(json({ error: 'Income 58 not found' }, 404));

    expect(await screen.findByText(/This income does not exist/)).toBeInTheDocument();
  });
});
