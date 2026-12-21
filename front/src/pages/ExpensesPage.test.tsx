import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Expense } from '../api/expenses';
import { json, mockApi, renderApp, taxData } from '../test/utils';

const expense = (overrides: Partial<Expense> = {}): Expense => ({
  id: 1,
  amount_cents: 4000,
  description: 'Fair fee',
  date: '2026-12-03',
  invoice: null,
  category: 'fixed',
  deductible: false,
  non_deductible_reason: null,
  ...overrides,
});

const invoiced = (paidOn: string | null) => ({
  invoice_number: 'F-233',
  counterparty_name: 'Sullerica',
  paid_on: paidOn,
});

const saved = (body: unknown) => json({ ...expense(), ...(body as object) });

function setUpApi(getExpenses: () => Response, patchExpense: (body: unknown) => Response = saved) {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET expense': getExpenses,
    'PATCH expense/1': ({ body }) => patchExpense(body),
  });
}

describe('ExpensesPage', () => {
  it('is reached from the menu and lists the expenses in the order of the API', async () => {
    setUpApi(() =>
      json([
        expense({ id: 2, description: 'Malt', date: '2026-12-10', amount_cents: 25000, invoice: invoiced(null) }),
        expense(),
      ]),
    );
    renderApp('/settings');

    await userEvent.setup({ delay: null }).click(screen.getByRole('link', { name: 'Expenses' }));

    await screen.findByText('Malt');
    expect(screen.getAllByRole('columnheader').map((header) => header.textContent)).toEqual([
      'Date',
      'Supplier',
      'Concept',
      'Category',
      'Income tax',
      'Amount (excl. VAT)',
      'Status',
    ]);
    const rows = screen.getAllByRole('row');
    expect(rows).toHaveLength(3);
    expect(within(rows[1]).getByText('Dec 10, 2026')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Sullerica')).toBeInTheDocument();
    expect(within(rows[1]).getByText('F-233')).toBeInTheDocument();
    expect(within(rows[1]).getByText('€250.00')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Fair fee')).toBeInTheDocument();
    expect(within(rows[2]).getByText('No invoice')).toBeInTheDocument();
  });

  it('shows the payment status of the expenses with an invoice only', async () => {
    setUpApi(() =>
      json([
        expense({ id: 3, description: 'Malt', invoice: invoiced('2026-12-05') }),
        expense({ id: 2, description: 'Labels', invoice: invoiced(null) }),
        expense(),
      ]),
    );
    renderApp('/expenses');

    await screen.findByText('Malt');
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('Paid')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Dec 5, 2026')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Unpaid')).toBeInTheDocument();
    expect(within(rows[3]).queryByText(/paid/i)).not.toBeInTheDocument();
  });

  it('shows the category of each expense, and the ones without it as uncategorized', async () => {
    setUpApi(() =>
      json([expense({ id: 2, description: 'Malt', category: 'production' }), expense({ category: null })]),
    );
    renderApp('/expenses');

    await screen.findByText('Malt');
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('Production')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Uncategorized')).toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: 'Category' })).not.toBeInTheDocument();
  });

  it('opens the page of an expense from its concept', async () => {
    setUpApi(() => json([expense({ id: 2, description: 'Malt' })]));
    renderApp('/expenses');

    expect(await screen.findByRole('link', { name: 'Malt' })).toHaveAttribute('href', '/expenses/2');
  });

  it('opens the page of an expense from anywhere in its row', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET expense': () => json([expense({ id: 2, description: 'Malt' })]),
      'GET expense/2': () => json(expense({ id: 2, description: 'Malt' })),
    });
    renderApp('/expenses');

    await userEvent.setup({ delay: null }).click(await screen.findByText('€40.00'));

    expect(await screen.findByRole('heading', { name: 'Malt' })).toBeInTheDocument();
  });

  it('stays on the list while changing whether an expense is deductible', async () => {
    setUpApi(() => json([expense()]));
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Change whether it is deductible' }));
    await user.click(await screen.findByRole('switch', { name: /^Deductible for income tax/ }));
    await user.click(screen.getByRole('button', { name: 'Cancel' }));

    expect(screen.getByRole('heading', { name: 'Expenses' })).toBeInTheDocument();
    expect(screen.queryByRole('link', { name: 'Back to expenses' })).not.toBeInTheDocument();
  });

  it('shows whether each expense is deductible, and why not', async () => {
    setUpApi(() =>
      json([
        expense({ id: 2, description: 'Malt', deductible: true }),
        expense({ non_deductible_reason: 'Paid to an association, no invoice' }),
      ]),
    );
    renderApp('/expenses');

    await screen.findByText('Malt');
    const rows = screen.getAllByRole('row');
    expect(within(rows[1]).getByText('Deductible')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Not deductible')).toBeInTheDocument();
    expect(within(rows[2]).getByText('Paid to an association, no invoice')).toBeInTheDocument();
  });

  it('changes whether an expense is deductible from the list, with the reason', async () => {
    const calls = setUpApi(() => json([expense({ deductible: true })]));
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Change whether it is deductible' }));
    await user.click(await screen.findByRole('switch', { name: /^Deductible for income tax/ }));
    await user.type(screen.getByRole('textbox', { name: 'Why not deductible' }), ' Personal vehicle ');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Not deductible')).toBeInTheDocument();
    expect(screen.getByText('Personal vehicle')).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole('switch')).not.toBeInTheDocument());
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.path).toBe('expense/1');
    expect(patch?.body).toEqual({ deductible: false, non_deductible_reason: 'Personal vehicle' });
  });

  it('drops the reason when an expense becomes deductible', async () => {
    const calls = setUpApi(() => json([expense({ non_deductible_reason: 'No invoice' })]));
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Change whether it is deductible' }));
    expect(await screen.findByRole('textbox', { name: 'Why not deductible' })).toHaveValue('No invoice');
    await user.click(screen.getByRole('switch', { name: /^Deductible for income tax/ }));
    expect(screen.queryByRole('textbox', { name: 'Why not deductible' })).not.toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Deductible')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')?.body).toEqual({ deductible: true, non_deductible_reason: null });
  });

  it('shows why it could not save whether an expense is deductible', async () => {
    setUpApi(
      () => json([expense()]),
      () => json({ error: 'Expense 1 not found' }, 404),
    );
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Change whether it is deductible' }));
    await user.click(await screen.findByRole('switch', { name: /^Deductible for income tax/ }));
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(
      await screen.findByText('Could not save whether it is deductible: Expense 1 not found'),
    ).toBeInTheDocument();
    expect(screen.getByText('Not deductible')).toBeInTheDocument();
  });

  it('shows an empty state', async () => {
    setUpApi(() => json([]));
    renderApp('/expenses');

    expect(await screen.findByText('No expenses yet')).toBeInTheDocument();
  });

  it('shows why the expenses could not be loaded', async () => {
    setUpApi(() => json({ error: 'nope' }, 400));
    renderApp('/expenses');

    expect(await screen.findByText(/Could not load the data/)).toBeInTheDocument();
  });
});
