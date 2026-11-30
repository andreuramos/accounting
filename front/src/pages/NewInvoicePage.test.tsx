import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { invoice, json, mockApi, renderApp, taxData } from '../test/utils';

function setUpApi() {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET invoice': () => json([invoice()]),
    'POST invoice': () => json({ invoice_number: '2026-00088' }),
  });
}

describe('NewInvoicePage', () => {
  it('emits an invoice with amounts in cents', async () => {
    const calls = setUpApi();
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText(/^Name/), 'Bar Sa Plaça');
    await user.type(screen.getByLabelText(/^Legal name/), 'Sa Plaça SL');
    await user.type(screen.getByLabelText(/^Tax ID/), 'B07000001');
    await user.type(screen.getByLabelText(/^Address/), 'Plaça Major 2');
    await user.type(screen.getByLabelText(/^ZIP code/), '07002');
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa 12 Amber Ale');
    const quantity = screen.getByRole('textbox', { name: 'Qty' });
    await user.clear(quantity);
    await user.type(quantity, '3');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '22.5');

    // line amount and base: 3 x 22.50 €; VAT rounded like the API: 14.175 € -> 14.18 €
    expect(screen.getAllByText('€67.50')).toHaveLength(2);
    expect(screen.getByText('€14.18')).toBeInTheDocument();
    expect(screen.getByText('€81.68')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

    await screen.findByRole('heading', { name: 'Invoices' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
    expect(post.body).toMatchObject({
      customer_name: 'Bar Sa Plaça',
      customer_tax_name: 'Sa Plaça SL',
      customer_tax_number: 'B07000001',
      customer_tax_address: 'Plaça Major 2',
      customer_tax_zip_code: '07002',
      lines: [{ concept: 'Capsa 12 Amber Ale', quantity: 3, amount: 2250, vat_percent: 21 }],
    });
    expect((post.body as { date: string }).date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(await screen.findByText(/Invoice 2026-00088 emitted/)).toBeInTheDocument();
  });

  it('accepts VAT exempt lines', async () => {
    const calls = setUpApi();
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('textbox', { name: 'Previous customer' }));
    await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Exempt course');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '100');
    const vat = screen.getByRole('textbox', { name: 'VAT %' });
    await user.clear(vat);
    await user.type(vat, '0');
    await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

    await screen.findByRole('heading', { name: 'Invoices' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
    expect((post.body as { lines: unknown[] }).lines).toEqual([
      { concept: 'Exempt course', quantity: 1, amount: 10000, vat_percent: 0 },
    ]);
  });

  it('does not send an incomplete invoice', async () => {
    const calls = setUpApi();
    renderApp('/invoices/new');

    await userEvent.click(await screen.findByRole('button', { name: 'Emit invoice' }));

    expect((await screen.findAllByText('Required')).length).toBeGreaterThanOrEqual(6);
    expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
  });

  it('fills in a previous customer', async () => {
    setUpApi();
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('textbox', { name: 'Previous customer' }));
    await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));

    await waitFor(() => expect(screen.getByLabelText(/^Tax ID/)).toHaveValue('43186666T'));
    expect(screen.getByLabelText(/^Name/)).toHaveValue('Atomic Garden');
    expect(screen.getByLabelText(/^Address/)).toHaveValue('C Major 23');
    expect(screen.getByText(/belongs to an existing customer/)).toBeInTheDocument();
  });

  it.each([
    ['business name', 'atomic gar'],
    ['tax name', 'jaume'],
    ['tax ID', '4318'],
  ])('finds a previous customer by %s', async (_field, query) => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () =>
        json([
          invoice(),
          invoice({
            receiver_name: 'Cafè Riutort',
            receiver_tax_name: 'Riutort SL',
            receiver_tax_number: 'B07111111',
          }),
        ]),
    });
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByRole('textbox', { name: 'Previous customer' }), query);

    expect(await screen.findByRole('option', { name: /Jaume Pons/ })).toBeInTheDocument();
    expect(screen.queryByRole('option', { name: /Riutort/ })).not.toBeInTheDocument();
  });

  it('ignores accents when searching by business name', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([invoice({ receiver_name: 'Cafè Riutort' })]),
    });
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByRole('textbox', { name: 'Previous customer' }), 'cafe');

    expect(await screen.findByRole('option', { name: /Jaume Pons/ })).toBeInTheDocument();
  });

  it('shows the API error when emitting fails', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([invoice()]),
      'POST invoice': () => new Response('Missing mandatory parameter: date', { status: 400 }),
    });
    renderApp('/invoices/new');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('textbox', { name: 'Previous customer' }));
    await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '10');
    await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

    expect(await screen.findByText(/Could not emit the invoice: Missing mandatory parameter: date/)).toBeInTheDocument();
  });
});
