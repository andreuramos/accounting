import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { account, json, mockApi, renderApp, taxData } from '../test/utils';

const pngFile = (bytes = 4) => new File([new Uint8Array(bytes)], 'logo.png', { type: 'image/png' });
const pngResponse = () => new Response('png', { headers: { 'Content-Type': 'image/png' } });
const noLogo = () => json({ error: 'the account has no logo' }, 404);
const fileInput = () => document.querySelector<HTMLInputElement>('input[type=file]')!;

const saveTaxDataButton = () => screen.getAllByRole('button', { name: 'Save' })[0];
const saveLanguageButton = () => screen.getAllByRole('button', { name: 'Save' })[1];
const saveIbanButton = () => screen.getAllByRole('button', { name: 'Save' }).at(-1)!;

describe('SettingsPage', () => {
  it('saves business details the first time', async () => {
    let saved = false;
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: saved ? taxData : null }),
      'GET account': () => json(account()),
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
    await user.click(saveTaxDataButton());

    expect(await screen.findByText('Business details saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'POST')!.body).toEqual({
      tax_name: 'Moixa Brewing SL',
      tax_number: 'B12345678',
      tax_address_street: 'C Major 1',
      tax_address_zip_code: '07001',
    });
    expect(await screen.findByText(/Changes apply to new invoices/)).toBeInTheDocument();
  });

  it('edits the business details', async () => {
    let stored = taxData;
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: stored }),
      'GET account': () => json(account()),
      'PATCH business/1': () => {
        stored = { ...taxData, tax_name: 'Moixa Beers SL' };
        return json({});
      },
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    const taxName = await screen.findByLabelText(/^Legal name/);
    expect(taxName).toHaveValue('Moixa Brewing SL');
    await user.clear(taxName);
    await user.type(taxName, 'Moixa Beers SL');
    await user.click(saveTaxDataButton());

    expect(await screen.findByText('Business details saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({
      tax_name: 'Moixa Beers SL',
      tax_number: 'B12345678',
      tax_address: 'C Major 1',
      tax_zip_code: '07001',
    });
    // the header shows the new legal name
    expect(await screen.findByText('Moixa Beers SL')).toBeInTheDocument();
  });

  it('explains when a customer or supplier has the new tax ID', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'PATCH business/1': () => json({ error: 'conflict' }, 409),
    });
    renderApp('/settings');

    await screen.findByLabelText(/^Tax ID/);
    await userEvent.click(saveTaxDataButton());

    expect(await screen.findByText('One of your customers or suppliers already has this tax ID.')).toBeInTheDocument();
  });

  it('saves the default language of the invoices', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account({ iban: 'ES9121000418450200051332' })),
      'PATCH account': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    const language = await screen.findByRole('textbox', { name: 'Default language' });
    expect(language).toHaveValue('Spanish');
    await user.click(language);
    await user.click(await screen.findByRole('option', { name: 'Catalan' }));
    await user.click(saveLanguageButton());

    expect(await screen.findByText('Invoice language saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ default_language: 'ca' });
  });

  it('shows the saved IBAN grouped by four', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account({ iban: 'ES9121000418450200051332' })),
    });
    renderApp('/settings');

    expect(await screen.findByLabelText('IBAN')).toHaveValue('ES91 2100 0418 4502 0005 1332');
  });

  it('saves the IBAN', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'PATCH account': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText('IBAN'), ' ES91 2100 0418 4502 0005 1332 ');
    await user.click(saveIbanButton());

    expect(await screen.findByText('Bank account saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ iban: 'ES91 2100 0418 4502 0005 1332' });
  });

  it('removes the IBAN when the field is emptied', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account({ iban: 'ES9121000418450200051332' })),
      'PATCH account': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.clear(await screen.findByLabelText('IBAN'));
    await user.click(saveIbanButton());

    expect(await screen.findByText('Bank account saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PATCH')!.body).toEqual({ iban: null });
  });

  it('shows why an IBAN was rejected', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'PATCH account': () => json({ error: 'iban: IBAN check digits do not match' }, 400),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.type(await screen.findByLabelText('IBAN'), 'ES9221000418450200051332');
    await user.click(saveIbanButton());

    expect(await screen.findByText(/IBAN check digits do not match/)).toBeInTheDocument();
  });

  it('shows the logo of the account', async () => {
    mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'GET account/logo': () => pngResponse(),
    });
    renderApp('/settings');

    expect(await screen.findByRole('img', { name: 'Your logo' })).toHaveAttribute('src', 'blob:preview');
    expect(screen.getByRole('button', { name: 'Replace logo' })).toBeInTheDocument();
  });

  it('uploads a logo', async () => {
    let uploaded = false;
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'GET account/logo': () =>
        uploaded ? pngResponse() : noLogo(),
      'PUT account/logo': () => {
        uploaded = true;
        return json([]);
      },
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });
    const file = pngFile();

    expect(await screen.findByText(/No logo yet/)).toBeInTheDocument();
    await user.upload(fileInput(), file);

    expect(await screen.findByText('Logo saved')).toBeInTheDocument();
    expect(calls.find((c) => c.method === 'PUT')!.body).toBe(file);
    expect(await screen.findByRole('img', { name: 'Your logo' })).toBeInTheDocument();
  });

  it('removes the logo', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'GET account/logo': () =>
        calls.some((c) => c.method === 'DELETE')
          ? noLogo()
          : pngResponse(),
      'DELETE account/logo': () => json([]),
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Remove' }));

    expect(await screen.findByText('Logo removed')).toBeInTheDocument();
    expect(await screen.findByText(/No logo yet/)).toBeInTheDocument();
  });

  it('rejects a logo that is not PNG or JPEG without sending it', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'GET account/logo': noLogo,
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null, applyAccept: false });

    await screen.findByText(/No logo yet/);
    await user.upload(fileInput(), new File(['gif'], 'logo.gif', { type: 'image/gif' }));

    expect(await screen.findByText('The logo must be a PNG or JPEG image.')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'PUT')).toBe(false);
  });

  it('rejects a logo over 1 MB without sending it', async () => {
    const calls = mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET account': () => json(account()),
      'GET account/logo': noLogo,
    });
    renderApp('/settings');
    const user = userEvent.setup({ delay: null });

    await screen.findByText(/No logo yet/);
    await user.upload(fileInput(), pngFile(1024 * 1024 + 1));

    expect(await screen.findByText('The logo must be at most 1 MB.')).toBeInTheDocument();
    await waitFor(() => expect(calls.some((c) => c.method === 'PUT')).toBe(false));
  });
});
