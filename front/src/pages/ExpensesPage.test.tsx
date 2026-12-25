import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { ExpenseListItem } from '../api/expenses';
import { json, mockApi, renderApp, taxData } from '../test/utils';

const expense = (overrides: Partial<ExpenseListItem> = {}): ExpenseListItem => ({
  id: 1,
  amount_cents: 4000,
  description: 'Fair fee',
  date: '2026-12-03',
  invoice: null,
  category: 'fixed',
  deductible: false,
  non_deductible_reason: null,
  attachment_count: 0,
  ...overrides,
});

/** of an expense of the default amount, €40.00 */
const invoiced = (paidOn: string | null) => ({
  invoice_number: 'F-233',
  counterparty_name: 'Sullerica',
  paid_on: paidOn,
  vat_amount_cents: 840,
  total_amount_cents: 4840,
});

const bodyRows = () => within(screen.getAllByRole('rowgroup')[1]).getAllByRole('row');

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
        expense({
          id: 2,
          description: 'Malt',
          date: '2026-12-10',
          amount_cents: 25000,
          invoice: { ...invoiced(null), vat_amount_cents: 5250, total_amount_cents: 30250 },
        }),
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
      'Base',
      'VAT',
      'Total',
      'Status',
    ]);
    const rows = bodyRows();
    expect(rows).toHaveLength(2);
    expect(within(rows[0]).getByText('Dec 10, 2026')).toBeInTheDocument();
    expect(within(rows[0]).getByText('Sullerica')).toBeInTheDocument();
    expect(within(rows[0]).getByText('F-233')).toBeInTheDocument();
    expect(within(rows[0]).getByText('€250.00')).toBeInTheDocument();
    expect(within(rows[0]).getByText('€52.50')).toBeInTheDocument();
    expect(within(rows[0]).getByText('€302.50')).toBeInTheDocument();
    expect(within(rows[1]).getByText('Fair fee')).toBeInTheDocument();
    expect(within(rows[1]).getByText('No invoice')).toBeInTheDocument();
  });

  it('shows no VAT for an expense without an invoice, and the base as its total', async () => {
    setUpApi(() => json([expense()]));
    renderApp('/expenses');

    await screen.findByText('Fair fee');
    const cells = within(bodyRows()[0]).getAllByRole('cell');
    expect(cells.slice(5, 8).map((cell) => cell.textContent)).toEqual(['€40.00', '—', '€40.00']);
  });

  it('adds up the expenses shown, filtered or not, below the list', async () => {
    setUpApi(() =>
      json([expense({ id: 2, description: 'Malt', invoice: invoiced(null) }), expense()]),
    );
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await screen.findByText('Malt');
    const totals = () => within(screen.getAllByRole('rowgroup')[2]).getAllByRole('cell').map((c) => c.textContent);
    expect(totals()).toEqual(['Total (2 expenses)', '€80.00', '€8.40', '€88.40', '']);

    await user.type(screen.getByRole('textbox', { name: 'Search by concept' }), 'malt');
    expect(totals()).toEqual(['Total (1 expense)', '€40.00', '€8.40', '€48.40', '']);
  });

  it('has no totals when there are no expenses', async () => {
    setUpApi(() => json([]));
    renderApp('/expenses');

    await screen.findByText('No expenses in this period');
    expect(screen.queryByText(/^Total \(/)).not.toBeInTheDocument();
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

  it('marks the expenses that have files with a paperclip', async () => {
    setUpApi(() => json([expense({ id: 2, description: 'Malt', attachment_count: 2 }), expense()]));
    renderApp('/expenses');

    await screen.findByText('Malt');
    const [withFiles, withoutFiles] = bodyRows();
    expect(within(withFiles).getByRole('img', { name: '2 files' })).toBeInTheDocument();
    expect(within(withoutFiles).queryByRole('img', { name: /files?$/ })).not.toBeInTheDocument();
  });

  it('keeps the paperclip of an expense changed from the list', async () => {
    setUpApi(() => json([expense({ deductible: true, attachment_count: 1 })]));
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Change whether it is deductible' }));
    await user.click(await screen.findByRole('switch', { name: /^Deductible for income tax/ }));
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await within(screen.getByRole('table')).findByText('Not deductible')).toBeInTheDocument();
    expect(screen.getByRole('img', { name: '1 file' })).toBeInTheDocument();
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
      'GET expense/2': () => json({ ...expense({ id: 2, description: 'Malt' }), attachments: [] }),
    });
    renderApp('/expenses');

    await userEvent.setup({ delay: null }).click(await screen.findByText('Dec 3, 2026'));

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

    const table = screen.getByRole('table');
    expect(await within(table).findByText('Not deductible')).toBeInTheDocument();
    expect(within(table).getByText('Personal vehicle')).toBeInTheDocument();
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

    expect(await within(screen.getByRole('table')).findByText('Deductible')).toBeInTheDocument();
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
    expect(within(screen.getByRole('table')).getByText('Not deductible')).toBeInTheDocument();
  });

  it('shows an empty state', async () => {
    setUpApi(() => json([]));
    renderApp('/expenses');

    expect(await screen.findByText('No expenses in this period')).toBeInTheDocument();
  });

  it('shows why the expenses could not be loaded', async () => {
    setUpApi(() => json({ error: 'nope' }, 400));
    renderApp('/expenses');

    expect(await screen.findByText(/Could not load the data/)).toBeInTheDocument();
  });
});

describe('ExpensesPage filters', () => {
  const expenses = [
    expense({
      id: 4,
      description: 'Malta per la cervesa',
      invoice: invoiced(null),
      category: 'production',
      deductible: true,
    }),
    expense({
      id: 3,
      description: 'Labels',
      invoice: { ...invoiced(null), counterparty_name: 'Gràfiques Pont' },
      category: 'material',
      deductible: true,
    }),
    expense({ id: 2, description: 'Old rent', category: null }),
    expense(),
  ];
  const shownConcepts = () =>
    bodyRows().map((row) => within(row).getAllByRole('cell')[2].textContent);

  async function renderList() {
    const calls = setUpApi(() => json(expenses));
    renderApp('/expenses');
    await screen.findByText('Labels');
    return { calls, user: userEvent.setup({ delay: null }) };
  }

  it('asks for the current quarter, and for another period when picked', async () => {
    const { calls, user } = await renderList();

    const firstCall = calls.find((c) => c.method === 'GET' && c.path === 'expense')!;
    expect(firstCall.search.get('from')).toMatch(/^\d{4}-(01|04|07|10)-01$/);
    expect(firstCall.search.get('to')).toMatch(/^\d{4}-(03-31|06-30|09-30|12-31)$/);

    const lastYear = String(new Date().getFullYear() - 1);
    await user.click(screen.getByRole('textbox', { name: 'Year' }));
    await user.click(await screen.findByRole('option', { name: lastYear }));
    await user.click(screen.getByRole('radio', { name: 'Whole year' }));

    await waitFor(() => expect(calls.at(-1)!.search.get('from')).toBe(`${lastYear}-01-01`));
    expect(calls.at(-1)!.search.get('to')).toBe(`${lastYear}-12-31`);
  });

  it('searches by concept, ignoring case and accents', async () => {
    const { user } = await renderList();

    await user.type(screen.getByRole('textbox', { name: 'Search by concept' }), 'MALTÀ');

    expect(shownConcepts()).toEqual(['Malta per la cervesa']);
    await user.click(screen.getByRole('button', { name: 'Clear the search' }));
    expect(shownConcepts()).toHaveLength(4);
  });

  it('keeps the expenses of one supplier, picked from the ones in the period', async () => {
    const { user } = await renderList();

    await user.click(screen.getByRole('textbox', { name: 'Filter by supplier' }));
    expect((await screen.findAllByRole('option')).map((option) => option.textContent)).toEqual([
      'Gràfiques Pont',
      'Sullerica',
    ]);
    await user.click(screen.getByRole('option', { name: 'Sullerica' }));

    expect(shownConcepts()).toEqual(['Malta per la cervesa']);
  });

  it('keeps the expenses of one category, or the uncategorized ones', async () => {
    const { user } = await renderList();

    await user.click(screen.getByRole('textbox', { name: 'Filter by category' }));
    await user.click(await screen.findByRole('option', { name: 'Material' }));
    expect(shownConcepts()).toEqual(['Labels']);

    await user.click(screen.getByRole('textbox', { name: 'Filter by category' }));
    await user.click(await screen.findByRole('option', { name: 'Uncategorized' }));
    expect(shownConcepts()).toEqual(['Old rent']);
  });

  it('keeps the deductible expenses, or the ones that are not', async () => {
    const { user } = await renderList();

    await user.click(screen.getByRole('radio', { name: 'Not deductible' }));
    expect(shownConcepts()).toEqual(['Old rent', 'Fair fee']);

    await user.click(screen.getByRole('radio', { name: 'Deductible' }));
    expect(shownConcepts()).toEqual(['Malta per la cervesa', 'Labels']);
  });

  it('says when nothing matches, and clears all the filters at once', async () => {
    const { user } = await renderList();

    await user.click(screen.getByRole('radio', { name: 'Deductible' }));
    await user.type(screen.getByRole('textbox', { name: 'Search by concept' }), 'rent');

    expect(screen.getByText('No expenses match the filters in this period')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Clear filters' }));
    expect(shownConcepts()).toHaveLength(4);
    expect(screen.getByRole('textbox', { name: 'Search by concept' })).toHaveValue('');
    expect(screen.queryByRole('button', { name: 'Clear filters' })).not.toBeInTheDocument();
  });
});
