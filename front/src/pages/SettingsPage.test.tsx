import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { json, mockApi, renderApp, taxData } from '../test/utils';

describe('SettingsPage', () => {
  it('saves business details the first time', async () => {
    let saved = false;
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: saved ? taxData : null }),
      'POST user/tax_data': () => {
        saved = true;
        return json([]);
      },
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText(/^Legal name/), 'Moixa Brewing SL');
    await user.type(screen.getByLabelText(/^Tax ID/), 'B12345678');
    await user.type(screen.getByLabelText(/^Address/), 'C Major 1');
    await user.type(screen.getByLabelText(/^ZIP code/), '07001');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Business details saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'POST')!.body).toEqual({
      tax_name: 'Moixa Brewing SL',
      tax_number: 'B12345678',
      tax_address_street: 'C Major 1',
      tax_address_zip_code: '07001',
    });
    // once saved, they are shown read-only
    expect(await screen.findByText(/not available yet/)).toBeInTheDocument();
  });
});
