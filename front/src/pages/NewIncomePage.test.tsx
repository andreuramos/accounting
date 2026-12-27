import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { account, business, invoice, json, mockApi, renderApp, taxData } from '../test/utils';

function setUpApi() {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET account': () => json(account()),
    'GET invoice': () => json([invoice()]),
    'GET business': () => json([business()]),
    'POST invoice': () => json({ invoice_number: '2026-00088' }),
  });
}

describe('NewIncomePage', () => {
  describe('an invoice to a customer', () => {
    it('emits an invoice with amounts in cents', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });
      // typing re-renders the whole form for each character, too slow for this many fields
      const fill = async (input: HTMLElement, text: string) => {
        await user.click(input);
        await user.paste(text);
      };

      await fill(await screen.findByLabelText(/^Name/), 'Bar Sa Plaça');
      await fill(screen.getByLabelText(/^Legal name/), 'Sa Plaça SL');
      await fill(screen.getByLabelText(/^Tax ID/), 'B07000001');
      await fill(screen.getByLabelText(/^Address/), 'Plaça Major 2');
      await fill(screen.getByLabelText(/^ZIP code/), '07002');
      await user.click(screen.getByRole('textbox', { name: 'Invoice language' }));
      await user.click(await screen.findByRole('option', { name: 'Catalan' }));
      await fill(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa 12 Amber Ale');
      const quantity = screen.getByRole('textbox', { name: 'Qty' });
      await user.clear(quantity);
      await user.type(quantity, '3');
      await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '22.5');

      // line amount and base: 3 x 22.50 €; VAT rounded like the API: 14.175 € -> 14.18 €
      expect(screen.getAllByText('€67.50')).toHaveLength(2);
      expect(screen.getByText('€14.18')).toBeInTheDocument();
      expect(screen.getByText('€81.68')).toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      expect(post.body).toMatchObject({
        customer_name: 'Bar Sa Plaça',
        customer_tax_name: 'Sa Plaça SL',
        customer_tax_number: 'B07000001',
        customer_tax_address: 'Plaça Major 2',
        customer_tax_zip_code: '07002',
        customer_language: 'ca',
        lines: [{ concept: 'Capsa 12 Amber Ale', quantity: 3, amount: 2250, vat_percent: 21 }],
      });
      expect((post.body as { date: string }).date).toMatch(/^\d{4}-\d{2}-\d{2}$/);
      expect(await screen.findByText(/Invoice 2026-00088 emitted/)).toBeInTheDocument();
    });

    it('accepts VAT exempt lines', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Exempt course');
      await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '100');
      const vat = screen.getByRole('textbox', { name: 'VAT %' });
      await user.clear(vat);
      await user.type(vat, '0');
      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      expect((post.body as { lines: unknown[] }).lines).toEqual([
        { concept: 'Exempt course', quantity: 1, amount: 10000, vat_percent: 0, equivalence_surcharge_percent: 0 },
      ]);
    });

    it('reads a typed date as day, month and year', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
      const date = screen.getByRole('textbox', { name: /^Invoice date/ });
      await user.clear(date);
      await user.type(date, '05/12/2026');
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa');
      await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '10');
      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      expect((post.body as { date: string }).date).toBe('2026-12-05');
    });

    it('charges the equivalence surcharge that goes with each line VAT', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
      expect(screen.queryByRole('textbox', { name: 'Surch. %' })).not.toBeInTheDocument();
      await user.click(screen.getByRole('switch', { name: /Equivalence surcharge/ }));
      for (let i = 0; i < 2; i++) await user.click(screen.getByRole('button', { name: 'Add line' }));

      const concepts = screen.getAllByRole('textbox', { name: 'Concept' });
      const prices = screen.getAllByRole('textbox', { name: 'Unit price' });
      const surcharges = screen.getAllByRole('textbox', { name: 'Surch. %' });
      expect(surcharges.map((s) => (s as HTMLInputElement).value)).toEqual(['5.2%', '5.2%', '5.2%']);

      await user.type(concepts[0], 'Capsa');
      await user.type(prices[0], '10');
      await user.type(concepts[1], 'Olives');
      await user.type(prices[1], '5');
      const olivesVat = screen.getAllByRole('textbox', { name: 'VAT %' })[1];
      await user.clear(olivesVat);
      await user.type(olivesVat, '10');
      expect(surcharges[1]).toHaveValue('1.4%');
      await user.type(concepts[2], 'Cigars');
      await user.type(prices[2], '4');
      await user.click(surcharges[2]);
      await user.click(await screen.findByRole('option', { name: '1.75%' }));

      // 10.00 € x 5.2 % + 5.00 € x 1.4 % + 4.00 € x 1.75 % = 0.52 + 0.07 + 0.07
      const surchargeTotal = screen.getByText('Equivalence surcharge', { selector: 'p' }).parentElement!;
      expect(within(surchargeTotal).getByText('€0.66')).toBeInTheDocument();
      // base 19.00 + VAT 2.10 + 0.50 + 0.84 + surcharge 0.66
      expect(screen.getByText('€23.10')).toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      expect((post.body as { lines: unknown[] }).lines).toEqual([
        { concept: 'Capsa', quantity: 1, amount: 1000, vat_percent: 21, equivalence_surcharge_percent: 5.2 },
        { concept: 'Olives', quantity: 1, amount: 500, vat_percent: 10, equivalence_surcharge_percent: 1.4 },
        { concept: 'Cigars', quantity: 1, amount: 400, vat_percent: 21, equivalence_surcharge_percent: 1.75 },
      ]);
    });

    it('sends no surcharge once the switch is turned off again', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa');
      await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '10');
      const surchargeSwitch = screen.getByRole('switch', { name: /Equivalence surcharge/ });
      await user.click(surchargeSwitch);
      await user.click(surchargeSwitch);

      expect(screen.queryByRole('textbox', { name: 'Surch. %' })).not.toBeInTheDocument();
      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      const [line] = (post.body as { lines: { equivalence_surcharge_percent: number }[] }).lines;
      expect(line.equivalence_surcharge_percent).toBe(0);
    });

    it('does not send an incomplete invoice', async () => {
      const calls = setUpApi();
      renderApp('/incomes/new');

      await userEvent.click(await screen.findByRole('button', { name: 'Emit invoice' }));

      expect((await screen.findAllByText('Required')).length).toBeGreaterThanOrEqual(6);
      expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
      expect(calls.some((c) => c.method === 'POST')).toBe(false);
    });

    it('fills in a saved business', async () => {
      setUpApi();
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));

      await waitFor(() => expect(screen.getByLabelText(/^Tax ID/)).toHaveValue('43186666T'));
      expect(screen.getByLabelText(/^Name/)).toHaveValue('Atomic Garden');
      expect(screen.getByLabelText(/^Address/)).toHaveValue('C Major 23');
      expect(screen.getByText(/belongs to a saved customer or supplier/)).toBeInTheDocument();
      expect(screen.getByRole('link', { name: /Edit their details/ })).toHaveAttribute('href', '/businesses/5');
      expect(screen.queryByRole('textbox', { name: 'Invoice language' })).not.toBeInTheDocument();
    });

    it.each([
      ['business name', 'atomic gar'],
      ['tax name', 'jaume'],
      ['tax ID', '4318'],
    ])('finds a saved business by %s', async (_field, query) => {
      mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET business': () =>
          json([
            business(),
            business({ id: 6, name: 'Cafè Riutort', tax_name: 'Riutort SL', tax_number: 'B07111111' }),
          ]),
      });
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.type(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }), query);

      expect(await screen.findByRole('option', { name: /Jaume Pons/ })).toBeInTheDocument();
      expect(screen.queryByRole('option', { name: /Riutort/ })).not.toBeInTheDocument();
    });

    it('ignores accents when searching by business name', async () => {
      mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET business': () => json([business({ name: 'Cafè Riutort' })]),
      });
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.type(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }), 'cafe');

      expect(await screen.findByRole('option', { name: /Jaume Pons/ })).toBeInTheDocument();
    });

    it('shows the API error when emitting fails', async () => {
      mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET business': () => json([business()]),
        'POST invoice': () => new Response('Missing mandatory parameter: date', { status: 400 }),
      });
      renderApp('/incomes/new');
      const user = userEvent.setup({ delay: null });

      await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
      await user.click(await screen.findByRole('option', { name: /Jaume Pons/ }));
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Capsa');
      await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '10');
      await user.click(screen.getByRole('button', { name: 'Emit invoice' }));

      expect(await screen.findByText(/Could not emit the invoice: Missing mandatory parameter: date/)).toBeInTheDocument();
    });
  });

  it('asks for business details first', async () => {
    mockApi({ 'GET user': () => json({ email: 'me@moixa.com', tax_data: null }) });
    renderApp('/incomes/new');

    expect(await screen.findByText(/Add your business details before emitting/)).toBeInTheDocument();
    expect(screen.queryByRole('radio', { name: 'Sales without an invoice' })).not.toBeInTheDocument();
  });

  describe('sales without an invoice', () => {
    function setUpSales(postResponse = () => json({ income_id: 58 }, 201)) {
      const calls = mockApi({
        'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
        'GET business': () => json([business()]),
        'GET invoice': () => json([]),
        'POST invoice': postResponse,
      });
      renderApp('/incomes/new');
      return { calls, user: userEvent.setup({ delay: null }) };
    }

    it('records a day of sales with a total per VAT rate, VAT excluded', async () => {
      const { calls, user } = setUpSales();

      await user.click(await screen.findByRole('radio', { name: 'Sales without an invoice' }));
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Christmas market');
      await user.type(screen.getByRole('textbox', { name: 'Base' }), '413.22');
      await user.click(screen.getByRole('button', { name: 'Add another VAT rate' }));
      await user.type(screen.getAllByRole('textbox', { name: 'Base' })[1], '181.82');
      const vat = screen.getAllByRole('textbox', { name: 'VAT %' })[1];
      await user.clear(vat);
      await user.type(vat, '10');

      // VAT rounded per line like the API: 86.7762 € -> 86.78 €, 18.182 € -> 18.18 €
      expect(screen.getByText('€595.04')).toBeInTheDocument();
      expect(screen.getByText('€104.96')).toBeInTheDocument();
      expect(screen.getByText('€700.00')).toBeInTheDocument();

      await user.click(screen.getByRole('button', { name: 'Record sales' }));

      await screen.findByRole('heading', { name: 'Incomes' });
      const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice')!;
      expect(post.body).toEqual({
        kind: 'simplified',
        concept: 'Christmas market',
        date: expect.stringMatching(/^\d{4}-\d{2}-\d{2}$/),
        lines: [
          { amount: 41322, vat_percent: 21 },
          { amount: 18182, vat_percent: 10 },
        ],
      });
      expect(await screen.findByText('Sales recorded')).toBeInTheDocument();
    });

    it('does not send sales without a concept or a base', async () => {
      const { calls, user } = setUpSales();

      await user.click(await screen.findByRole('radio', { name: 'Sales without an invoice' }));
      await user.click(screen.getByRole('button', { name: 'Record sales' }));

      expect(await screen.findByText('Required')).toBeInTheDocument();
      expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
      expect(calls.some((c) => c.method === 'POST')).toBe(false);
    });

    it('shows the API error when recording fails', async () => {
      const { user } = setUpSales(() => new Response('lines: must be a list of lines', { status: 400 }));

      await user.click(await screen.findByRole('radio', { name: 'Sales without an invoice' }));
      await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Christmas market');
      await user.type(screen.getByRole('textbox', { name: 'Base' }), '100');
      await user.click(screen.getByRole('button', { name: 'Record sales' }));

      expect(await screen.findByText(/Could not record the sales: lines: must be a list of lines/)).toBeInTheDocument();
    });
  });
});
