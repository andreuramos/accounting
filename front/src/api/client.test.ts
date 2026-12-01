import { describe, expect, it } from 'vitest';
import { json, mockApi } from '../test/utils';
import { ApiError, requestJson } from './client';
import { getSession, setSession } from './session';

describe('API client', () => {
  it('sends the session token', async () => {
    setSession({ token: 'token-1', refresh: 'refresh-1' });
    const calls = mockApi({ 'GET user': () => json({ email: 'a@b.com' }) });

    await requestJson('user');

    expect(calls[0].authorization).toBe('Bearer token-1');
  });

  it('refreshes an expired token once and retries', async () => {
    setSession({ token: 'expired', refresh: 'refresh-1' });
    const calls = mockApi({
      'GET user': ({ url }) => (url && calls.at(-1)?.authorization === 'Bearer token-2' ? json({ email: 'a@b.com' }) : new Response('', { status: 401 })),
      'POST refresh': () => json({ token: 'token-2', refresh: 'refresh-2' }),
    });

    await expect(requestJson('user')).resolves.toEqual({ email: 'a@b.com' });
    expect(calls.map((c) => c.path)).toEqual(['user', 'refresh', 'user']);
    expect(calls[1].body).toEqual({ refresh_token: 'refresh-1' });
    expect(getSession()).toEqual({ token: 'token-2', refresh: 'refresh-2' });
  });

  it('shares one refresh between requests that expire together', async () => {
    setSession({ token: 'expired', refresh: 'refresh-1' });
    const calls = mockApi({
      'GET user': () => new Response('', { status: 401 }),
      'GET invoice': () => new Response('', { status: 401 }),
      'POST refresh': () => json({ token: 'token-2', refresh: 'refresh-2' }),
    });

    await Promise.allSettled([requestJson('user'), requestJson('invoice')]);

    expect(calls.filter((c) => c.path === 'refresh')).toHaveLength(1);
  });

  it('ends the session when the refresh fails', async () => {
    setSession({ token: 'expired', refresh: 'expired-too' });
    mockApi({
      'GET user': () => new Response('', { status: 401 }),
      'POST refresh': () => new Response('', { status: 401 }),
    });

    await expect(requestJson('user')).rejects.toMatchObject({ status: 401 });
    expect(getSession()).toBeNull();
  });

  it('turns API errors into ApiError with their message', async () => {
    setSession({ token: 'token-1', refresh: 'refresh-1' });
    mockApi({ 'GET invoice/1/pdf': () => json({ error: 'The PDF of invoice 1 is not generated yet' }, 409) });

    const error = await requestJson('invoice/1/pdf').catch((e) => e);

    expect(error).toBeInstanceOf(ApiError);
    expect(error).toMatchObject({ status: 409, message: 'The PDF of invoice 1 is not generated yet' });
  });
});
