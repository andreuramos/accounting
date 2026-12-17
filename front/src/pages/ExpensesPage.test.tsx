import { screen, within } from '@testing-library/react';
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
  ...overrides,
});

const invoiced = (paidOn: string | null) => ({
  invoice_number: 'F-233',
  counterparty_name: 'Sullerica',
  paid_on: paidOn,
});

function setUpApi(getExpenses: () => Response) {
  mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET expense': getExpenses,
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
