import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { toIsoDate } from '../lib/periods';
import { json, mockApi, renderApp, taxData } from '../test/utils';

function setUpApi({ postExpense = () => json({ id: 7 }) } = {}) {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET expense': () => json([]),
    'POST expense': postExpense,
  });
}

describe('NewExpensePage', () => {
  it('is reached from the expenses list and saves the expense in cents, dated today by default', async () => {
    const calls = setUpApi();
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('link', { name: 'New expense' }));
    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), ' Fair fee ');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40.5');
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'expense');
    expect(post?.body).toEqual({ description: 'Fair fee', amount: 4050, date: toIsoDate(new Date()) });
    expect(await screen.findByText('Expense saved')).toBeInTheDocument();
    expect(calls.filter((c) => c.method === 'GET' && c.path === 'expense')).toHaveLength(2);
  });

  it('asks for a concept and an amount greater than 0', async () => {
    const calls = setUpApi();
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByRole('textbox', { name: /^Amount paid/ }), '0');
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(screen.getByText('Required')).toBeInTheDocument();
    expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
  });

  it('shows why the expense could not be saved', async () => {
    setUpApi({ postExpense: () => json({ error: 'date: must be a date as YYYY-MM-DD' }, 400) });
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), 'Fair fee');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40');
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(
      await screen.findByText('Could not save the expense: date: must be a date as YYYY-MM-DD'),
    ).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'New expense' })).toBeInTheDocument();
  });
});
