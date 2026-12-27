import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { invoice, json, mockApi, renderApp, simplifiedInvoice, taxData } from '../test/utils';

describe('IncomesPage', () => {
  it('lists the invoices emitted in the current quarter with their totals', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () =>
        json([
          invoice(),
          invoice({ invoice_number: '2026-00088', invoice_date: '2026-11-29', base_amount_cents: 10000, vat_amount_cents: 2100, total_amount_cents: 12100 }),
        ]),
    });
    renderApp('/incomes');

    await screen.findByText('2026-00088');
    const rows = screen.getAllByRole('row');
    // header, 2 invoices (latest first), totals
    expect(rows).toHaveLength(4);
    expect(within(rows[1]).getByText('2026-00088')).toBeInTheDocument();
    expect(within(rows[2]).getByText('2026-00087')).toBeInTheDocument();
    expect(within(rows[3]).getByText('€178.56')).toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Eq. surcharge' })).not.toBeInTheDocument();

    const invoiceCall = calls.find((c) => c.path === 'invoice')!;
    expect(invoiceCall.search.get('direction')).toBe('emitted');
    expect(invoiceCall.search.get('from')).toMatch(/^\d{4}-(01|04|07|10)-01$/);
  });

  it('shows the equivalence surcharge column only when an invoice has it', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () =>
        json([
          invoice(),
          invoice({
            invoice_number: '2026-00088',
            invoice_date: '2026-11-29',
            base_amount_cents: 10000,
            vat_amount_cents: 2100,
            equivalence_surcharge_amount_cents: 520,
            total_amount_cents: 12620,
          }),
        ]),
    });
    renderApp('/incomes');

    await screen.findByText('2026-00088');
    expect(screen.getByRole('columnheader', { name: 'Eq. surcharge' })).toBeInTheDocument();
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('€5.20')).toBeInTheDocument();
    expect(within(rows[3]).getByText('€5.20')).toBeInTheDocument();
    expect(within(rows[3]).getByText('€183.76')).toBeInTheDocument();
  });

  it('shows which invoices are paid', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () =>
        json([invoice(), invoice({ invoice_number: '2026-00088', invoice_date: '2026-11-29', paid_on: '2026-12-01' })]),
    });
    renderApp('/incomes');

    await screen.findByText('2026-00088');
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('Paid')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Dec 1, 2026')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Unpaid')).toBeInTheDocument();
  });

  it('lists only the unpaid or the paid invoices', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': ({ url }) => json(url.searchParams.get('paid') === 'false' ? [] : [invoice()]),
    });
    renderApp('/incomes');
    const user = userEvent.setup({ delay: null });

    await screen.findByText('2026-00087');
    expect(calls.find((c) => c.path === 'invoice')!.search.has('paid')).toBe(false);

    await user.click(screen.getByRole('radio', { name: 'Unpaid' }));
    expect(await screen.findByText('No unpaid incomes in this period')).toBeInTheDocument();
    expect(calls.at(-1)!.search.get('paid')).toBe('false');

    await user.click(screen.getByRole('radio', { name: 'Paid' }));
    expect(await screen.findByText('2026-00087')).toBeInTheDocument();
    expect(calls.at(-1)!.search.get('paid')).toBe('true');
  });

  it('asks for business details before the first invoice', async () => {
    const calls = mockApi({ 'GET user': () => json({ email: 'me@moixa.com', tax_data: null }) });
    renderApp('/incomes');

    expect(await screen.findByText(/Add your business details before emitting/)).toBeInTheDocument();
    expect(screen.getByRole('link', { name: /New income/ })).toHaveAttribute('data-disabled', 'true');
    expect(calls.some((c) => c.path === 'invoice')).toBe(false);
  });

  it('is reached from the menu, and from the old links to the invoices', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([]),
    });
    renderApp('/invoices');

    expect(await screen.findByRole('heading', { name: 'Incomes' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Incomes' })).toHaveAttribute('href', '/incomes');
    expect(screen.getByRole('link', { name: 'New income' })).toHaveAttribute('href', '/incomes/new');
  });

  it('lists sales without an invoice next to the invoices, with no number, customer nor PDF', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([invoice(), simplifiedInvoice()]),
    });
    renderApp('/incomes');

    const sales = await screen.findByRole('link', { name: 'Christmas market' });
    expect(sales).toHaveAttribute('href', '/incomes/58');
    const rows = screen.getAllByRole('row');
    // header, the sales of the 29th, the invoice of the 28th, totals
    expect(rows).toHaveLength(4);
    expect(within(rows[1]).getByText('—')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Sales without an invoice')).toBeInTheDocument();
    expect(within(rows[1]).getByText('€700.00')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Paid')).toBeInTheDocument();
    expect(within(rows[1]).queryByRole('button', { name: /Download PDF/ })).not.toBeInTheDocument();
    expect(within(rows[2]).getByRole('button', { name: 'Download PDF 2026-00087' })).toBeInTheDocument();
    expect(within(rows[3]).getByText('Total (2 incomes)')).toBeInTheDocument();
    expect(within(rows[3]).getByText('€757.56')).toBeInTheDocument();
  });

  it('opens sales without an invoice as their income', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([simplifiedInvoice()]),
      'GET income/58': () => json({ id: 58, amount_cents: 59504, description: 'Christmas market', date: '2026-11-29', invoice: null }),
    });
    renderApp('/incomes');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByText('—'));

    expect(await screen.findByRole('heading', { name: 'Christmas market' })).toBeInTheDocument();
  });

  it('shows an empty state', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([]),
    });
    renderApp('/incomes');

    expect(await screen.findByText('No incomes in this period')).toBeInTheDocument();
  });

  describe('customer filter', () => {
    function setUpTwoCustomers() {
      mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET invoice': () =>
          json([
            invoice(),
            invoice({
              invoice_number: '2026-00088',
              counterparty_name: 'Cafè Riutort',
              receiver_tax_name: 'Riutort SL',
              receiver_tax_number: 'B07111111',
              base_amount_cents: 10000,
              vat_amount_cents: 2100,
              total_amount_cents: 12100,
            }),
          ]),
      });
      renderApp('/incomes');
      return userEvent.setup({ delay: null });
    }

    it.each([
      ['business name', 'cafe riu'],
      ['tax name', 'riutort sl'],
    ])('keeps only the invoices of a customer by %s, with their totals', async (_field, query) => {
      const user = setUpTwoCustomers();
      await screen.findByText('2026-00088');

      await user.type(screen.getByRole('textbox', { name: 'Filter by customer or concept' }), query);

      const rows = screen.getAllByRole('row');
      // header, the matching invoice, totals
      expect(rows).toHaveLength(3);
      expect(within(rows[1]).getByText('2026-00088')).toBeInTheDocument();
      expect(within(rows[2]).getByText('€121.00')).toBeInTheDocument();
    });

    it('finds sales without an invoice by their concept', async () => {
      mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET invoice': () => json([invoice(), simplifiedInvoice()]),
      });
      renderApp('/incomes');
      const user = userEvent.setup({ delay: null });
      await screen.findByText('2026-00087');

      await user.type(screen.getByRole('textbox', { name: 'Filter by customer or concept' }), 'christmas');

      expect(screen.getByRole('link', { name: 'Christmas market' })).toBeInTheDocument();
      expect(screen.queryByText('2026-00087')).not.toBeInTheDocument();
    });

    it('explains when no invoice matches and can be cleared', async () => {
      const user = setUpTwoCustomers();
      await screen.findByText('2026-00088');

      await user.type(screen.getByRole('textbox', { name: 'Filter by customer or concept' }), 'nobody');
      expect(screen.getByText('No incomes for "nobody" in this period')).toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Clear filter' }));
      expect(screen.getByText('2026-00087')).toBeInTheDocument();
      expect(screen.getByText('2026-00088')).toBeInTheDocument();
    });
  });
});
