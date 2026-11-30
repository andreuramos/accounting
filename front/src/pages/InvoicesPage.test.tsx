import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { invoice, json, mockApi, renderApp, taxData } from '../test/utils';

describe('InvoicesPage', () => {
  it('lists the invoices emitted in the current quarter with their totals', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () =>
        json([
          invoice(),
          invoice({ invoice_number: '2026-00088', invoice_date: '2026-11-29', base_amount_cents: 10000, vat_amount_cents: 2100, total_amount_cents: 12100 }),
        ]),
    });
    renderApp('/invoices');

    await screen.findByText('2026-00088');
    const rows = screen.getAllByRole('row');
    // header, 2 invoices (latest first), totals
    expect(rows).toHaveLength(4);
    expect(within(rows[1]).getByText('2026-00088')).toBeInTheDocument();
    expect(within(rows[2]).getByText('2026-00087')).toBeInTheDocument();
    expect(within(rows[3]).getByText('€178.56')).toBeInTheDocument();

    const invoiceCall = calls.find((c) => c.path === 'invoice')!;
    expect(invoiceCall.search.get('emitted_by')).toBe(taxData.tax_number);
    expect(invoiceCall.search.get('from')).toMatch(/^\d{4}-(01|04|07|10)-01$/);
  });

  it('asks for business details before the first invoice', async () => {
    const calls = mockApi({ 'GET user': () => json({ email: 'me@moixa.com', tax_data: null }) });
    renderApp('/invoices');

    expect(await screen.findByText(/Add your business details before emitting/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /New invoice/ })).toHaveAttribute('data-disabled', 'true');
    expect(calls.some((c) => c.path === 'invoice')).toBe(false);
  });

  it('shows an empty state', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([]),
    });
    renderApp('/invoices');

    expect(await screen.findByText('No invoices in this period')).toBeInTheDocument();
  });
});
