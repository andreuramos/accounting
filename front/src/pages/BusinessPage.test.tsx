import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Business } from '../api/businesses';
import { business, json, mockApi, renderApp, taxData } from '../test/utils';

function setUpApi(patch?: () => Response) {
  let stored = business();
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET business': () => json([stored]),
    'GET business/5': () => json(stored),
    'PATCH business/5': ({ body }) => {
      if (patch) return patch();
      stored = { ...stored, ...(body as Partial<Business>) };
      return json(stored);
    },
  });
}

describe('BusinessPage', () => {
  it('saves the edited details and shows them in the list', async () => {
    const calls = setUpApi();
    renderApp('/businesses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('link', { name: 'Atomic Garden' }));
    const name = await screen.findByLabelText(/^Name/);
    expect(name).toHaveValue('Atomic Garden');
    await user.clear(name);
    await user.type(name, 'Atomic Bar');
    const address = screen.getByLabelText(/^Address/);
    await user.clear(address);
    await user.type(address, 'C Nou 2');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Details saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({
      name: 'Atomic Bar',
      tax_name: 'Jaume Pons',
      tax_number: '43186666T',
      tax_address: 'C Nou 2',
      tax_zip_code: '07001',
    });
    expect(await screen.findByRole('heading', { name: 'Atomic Bar' })).toBeInTheDocument();

    await user.click(screen.getByRole('link', { name: 'Back to customers and suppliers' }));
    expect(await screen.findByText('C Nou 2, 07001')).toBeInTheDocument();
  });

  it('does not save empty details', async () => {
    const calls = setUpApi();
    renderApp('/businesses/5');
    const user = userEvent.setup({ delay: null });

    await user.clear(await screen.findByLabelText(/^Tax ID/));
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Required')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'PATCH')).toBe(false);
  });

  it('explains when the tax ID is taken', async () => {
    setUpApi(() => json({ error: 'conflict' }, 409));
    renderApp('/businesses/5');

    await userEvent.click(await screen.findByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Another of your businesses already has this tax ID.')).toBeInTheDocument();
  });

  it('shows any other error when saving', async () => {
    setUpApi(() => json({ error: 'name: must be a non-empty text' }, 400));
    renderApp('/businesses/5');

    await userEvent.click(await screen.findByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Could not save: name: must be a non-empty text')).toBeInTheDocument();
  });

  it('says when it does not exist', async () => {
    setUpApi();
    renderApp('/businesses/99');

    expect(await screen.findByText(/does not exist, or it is not one of yours/)).toBeInTheDocument();
  });
});
