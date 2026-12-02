import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { json, mockApi, renderApp, taxData } from '../test/utils';

describe('SettingsPage', () => {
  it('saves business details the first time', async () => {
    let saved = false;
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: saved ? taxData : null }),
      'GET account': () => json({ iban: null }),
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
    await user.click(screen.getAllByRole('button', { name: 'Save' })[0]);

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

  it('shows the saved IBAN grouped by four', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json({ iban: 'ES9121000418450200051332' }),
    });
    renderApp('/settings');

    expect(await screen.findByLabelText('IBAN')).toHaveValue('ES91 2100 0418 4502 0005 1332');
  });

  it('saves the IBAN', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json({ iban: null }),
      'PATCH account': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText('IBAN'), ' ES91 2100 0418 4502 0005 1332 ');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Bank account saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ iban: 'ES91 2100 0418 4502 0005 1332' });
  });

  it('removes the IBAN when the field is emptied', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json({ iban: 'ES9121000418450200051332' }),
      'PATCH account': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.clear(await screen.findByLabelText('IBAN'));
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText('Bank account saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ iban: null });
  });

  it('shows why an IBAN was rejected', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json({ iban: null }),
      'PATCH account': () => json({ error: 'iban: IBAN check digits do not match' }, 400),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText('IBAN'), 'ES9221000418450200051332');
    await user.click(screen.getByRole('button', { name: 'Save' }));

    expect(await screen.findByText(/IBAN check digits do not match/)).toBeInTheDocument();
  });
});
