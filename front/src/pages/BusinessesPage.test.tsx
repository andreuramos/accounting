import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { business, json, mockApi, renderApp, taxData } from '../test/utils';

const riutort = business({ id: 6, name: 'Cafè Riutort', tax_name: 'Riutort SL', tax_number: 'B07111111' });

function setUpApi(businesses = [business(), riutort]) {
  mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET business': () => json(businesses),
    'GET business/6': () => json(riutort),
  });
}

describe('BusinessesPage', () => {
  it('is reached from the menu, lists the businesses and opens one', async () => {
    setUpApi();
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.click(screen.getByRole('link', { name: 'Customers and suppliers' }));
    expect(await screen.findByText('Jaume Pons')).toBeInTheDocument();
    expect(screen.getAllByText('C Major 23, 07001')).toHaveLength(2);
    await user.click(screen.getByText('Riutort SL'));

    expect(await screen.findByRole('heading', { name: 'Cafè Riutort' })).toBeInTheDocument();
  });

  it.each([
    ['name', 'cafe riu'],
    ['legal name', 'riutort sl'],
    ['tax ID', 'b0711'],
  ])('filters by %s', async (_field, query) => {
    setUpApi();
    renderApp('/businesses');
    const user = userEvent.setup({ delay: null });
    await screen.findByText('Atomic Garden');

    await user.type(screen.getByRole('textbox', { name: 'Filter by name or tax ID' }), query);

    expect(screen.getByText('Cafè Riutort')).toBeInTheDocument();
    expect(screen.queryByText('Atomic Garden')).not.toBeInTheDocument();
  });

  it('explains when nothing matches and can be cleared', async () => {
    setUpApi();
    renderApp('/businesses');
    const user = userEvent.setup({ delay: null });
    await screen.findByText('Atomic Garden');

    await user.type(screen.getByRole('textbox', { name: 'Filter by name or tax ID' }), 'nobody');
    expect(screen.getByText('No customers or suppliers match "nobody"')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Clear filter' }));
    expect(screen.getByText('Atomic Garden')).toBeInTheDocument();
  });

  it('shows an empty state', async () => {
    setUpApi([]);
    renderApp('/businesses');

    expect(await screen.findByText('No customers or suppliers yet')).toBeInTheDocument();
  });
});
