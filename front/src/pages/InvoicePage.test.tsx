import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { InvoiceDetail } from '../api/invoices';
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
