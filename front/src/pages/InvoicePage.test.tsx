import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { InvoiceDetail } from '../api/invoices';
import { toIsoDate } from '../lib/periods';
import { invoice, json, mockApi, renderApp, taxData } from '../test/utils';

const detail: InvoiceDetail = {
  ...invoice({ base_amount_cents: 8750, vat_amount_cents: 788, total_amount_cents: 9538 }),
  emitter_tax_address: 'C Major 1, 07001',
  receiver_tax_address: 'C Major 23, 07001',
  lines: [
    {
      concept: 'Capsa',
      quantity: 3,
      unit_price_cents: 1250,
      vat_percent: 21,
      base_amount_cents: 3750,
      vat_amount_cents: 788,
      equivalence_surcharge_percent: 0,
      equivalence_surcharge_amount_cents: 0,
      total_amount_cents: 4538,
    },
    {
      concept: 'Exempt course',
      quantity: 1,
      unit_price_cents: 5000,
      vat_percent: 0,
      base_amount_cents: 5000,
      vat_amount_cents: 0,
      equivalence_surcharge_percent: 0,
      equivalence_surcharge_amount_cents: 0,
      total_amount_cents: 5000,
    },
  ],
};

describe('InvoicePage', () => {
  it('shows the customer and the lines with their prices', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice/2026-00087': () => json(detail),
    });
    renderApp('/invoices/2026-00087');

    const capsa = (await screen.findByText('Capsa')).closest('tr')!;
    expect(within(capsa).getByText('€12.50')).toBeInTheDocument();
    expect(within(capsa).getByText('€7.88')).toBeInTheDocument();
    expect(within(capsa).getByText('21%')).toBeInTheDocument();
    expect(within(capsa).getByText('€45.38')).toBeInTheDocument();
    expect(screen.getByText('Jaume Pons')).toBeInTheDocument();
    expect(screen.getByText('Atomic Garden')).toBeInTheDocument();
    expect(screen.getByText('€95.38')).toBeInTheDocument();
    expect(calls.some((c) => c.path === 'invoice/2026-00087')).toBe(true);
  });

  it('links the customer to its page', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice/2026-00087': () => json(detail),
    });
    renderApp('/invoices/2026-00087');

    expect(await screen.findByRole('link', { name: 'Jaume Pons' })).toHaveAttribute('href', '/businesses/5');
  });

  it('has no surcharge column when the invoice has no surcharge', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice/2026-00087': () => json(detail),
    });
    renderApp('/invoices/2026-00087');

    await screen.findByText('Capsa');
    expect(screen.queryByText('Eq. surcharge')).not.toBeInTheDocument();
    expect(screen.queryByText('Equivalence surcharge')).not.toBeInTheDocument();
  });

  it('shows the equivalence surcharge of each line and its total', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice/2026-00087': () =>
        json({
          ...detail,
          equivalence_surcharge_amount_cents: 195,
          total_amount_cents: 9733,
          lines: [
            {
              ...detail.lines[0],
              equivalence_surcharge_percent: 5.2,
              equivalence_surcharge_amount_cents: 195,
              total_amount_cents: 4733,
            },
            detail.lines[1],
          ],
        }),
    });
    renderApp('/invoices/2026-00087');

    const capsa = (await screen.findByText('Capsa')).closest('tr')!;
    expect(screen.getByRole('columnheader', { name: 'Eq. surcharge' })).toBeInTheDocument();
    expect(within(capsa).getByText('€1.95')).toBeInTheDocument();
    expect(within(capsa).getByText('5.2%')).toBeInTheDocument();
    expect(within(capsa).getByText('€47.33')).toBeInTheDocument();
    const totalRow = screen.getByText('Equivalence surcharge').closest('tr')!;
    expect(within(totalRow).getByText('€1.95')).toBeInTheDocument();
    expect(screen.getByText('€97.33')).toBeInTheDocument();
  });

  it('explains when the invoice does not exist', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice/2026-99999': () => json({ error: 'not found' }, 404),
    });
    renderApp('/invoices/2026-99999');

    expect(await screen.findByText(/Invoice 2026-99999 does not exist/)).toBeInTheDocument();
  });

  describe('payment', () => {
    const withUser = { 'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }) };

    it('marks an unpaid invoice paid today by default', async () => {
      const today = toIsoDate(new Date());
      const calls = mockApi({
        ...withUser,
        'GET invoice/2026-00087': () => json(detail),
        'PATCH invoice/2026-00087': ({ body }) => json({ ...detail, ...(body as object) }),
      });
      renderApp('/invoices/2026-00087');
      const user = userEvent.setup({ delay: null });

      expect(await screen.findByText('Not paid yet')).toBeInTheDocument();
      await user.click(screen.getByRole('button', { name: 'Mark as paid' }));
      const dialog = await screen.findByRole('dialog');
      await user.click(within(dialog).getByRole('button', { name: 'Mark as paid' }));

      expect(await screen.findByText(/^Paid on /)).toBeInTheDocument();
      expect(screen.getByText('Invoice 2026-00087 marked as paid')).toBeInTheDocument();
      expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ paid_on: today });
    });

    it('proposes the invoice date when the invoice is dated in the future', async () => {
      const future = { ...detail, invoice_date: '2099-01-15' };
      const calls = mockApi({
        ...withUser,
        'GET invoice/2026-00087': () => json(future),
        'PATCH invoice/2026-00087': ({ body }) => json({ ...future, ...(body as object) }),
      });
      renderApp('/invoices/2026-00087');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('button', { name: 'Mark as paid' }));
      await user.click(within(await screen.findByRole('dialog')).getByRole('button', { name: 'Mark as paid' }));

      expect(await screen.findByText('Paid on January 15, 2099')).toBeInTheDocument();
      expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ paid_on: '2099-01-15' });
    });

    it('marks a paid invoice unpaid', async () => {
      const calls = mockApi({
        ...withUser,
        'GET invoice/2026-00087': () => json({ ...detail, paid_on: '2026-12-01' }),
        'PATCH invoice/2026-00087': () => json({ ...detail, paid_on: null }),
      });
      renderApp('/invoices/2026-00087');
      const user = userEvent.setup({ delay: null });

      expect(await screen.findByText('Paid on December 1, 2026')).toBeInTheDocument();
      await user.click(screen.getByRole('button', { name: 'Mark as unpaid' }));

      expect(await screen.findByText('Not paid yet')).toBeInTheDocument();
      expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ paid_on: null });
    });

    it('shows why the payment could not be saved', async () => {
      mockApi({
        ...withUser,
        'GET invoice/2026-00087': () => json(detail),
        'PATCH invoice/2026-00087': () => json({ error: 'paid_on: cannot be before the invoice date' }, 400),
      });
      renderApp('/invoices/2026-00087');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('button', { name: 'Mark as paid' }));
      const dialog = await screen.findByRole('dialog');
      await user.click(within(dialog).getByRole('button', { name: 'Mark as paid' }));

      expect(
        await within(dialog).findByText('Could not update the payment: paid_on: cannot be before the invoice date'),
      ).toBeInTheDocument();
      expect(screen.getByText('Not paid yet')).toBeInTheDocument();
    });
  });

  it('is opened from the invoice list', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([invoice()]),
      'GET invoice/2026-00087': () => json(detail),
    });
    renderApp('/invoices');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByText('Jaume Pons'));

    expect(await screen.findByText('Capsa')).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Invoice 2026-00087' })).toBeInTheDocument();
  });
});
