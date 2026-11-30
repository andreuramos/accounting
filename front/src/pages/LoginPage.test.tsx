import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { getSession } from '../api/session';
import { json, mockApi, renderApp, taxData } from '../test/utils';

describe('LoginPage', () => {
  it('redirects to sign in when there is no session', async () => {
    mockApi({});
    renderApp('/invoices', { loggedIn: false });

    expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument();
  });

  it('signs in and opens the invoices', async () => {
    const calls = mockApi({
      'POST login': () => json({ token: 'token-1', refresh: 'refresh-1' }),
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
      'GET invoice': () => json([]),
    });
    renderApp('/invoices', { loggedIn: false });

    await userEvent.type(await screen.findByLabelText('Email'), 'me@moixa.com');
    await userEvent.type(screen.getByLabelText('Password'), 'secret');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByRole('heading', { name: 'Invoices' })).toBeInTheDocument();
    expect(calls[0].body).toEqual({ email: 'me@moixa.com', password: 'secret' });
    expect(getSession()).toEqual({ token: 'token-1', refresh: 'refresh-1' });
  });

  it('explains wrong credentials', async () => {
    mockApi({ 'POST login': () => new Response('APP ERROR: Unauthorized', { status: 401 }) });
    renderApp('/login', { loggedIn: false });

    await userEvent.type(await screen.findByLabelText('Email'), 'me@moixa.com');
    await userEvent.type(screen.getByLabelText('Password'), 'wrong');
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }));

    expect(await screen.findByText('Wrong email or password')).toBeInTheDocument();
    expect(getSession()).toBeNull();
  });
});
