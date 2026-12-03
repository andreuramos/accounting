import { ApiError, request, requestJson } from './client';

export interface Account {
  iban: string | null;
}

export const getAccount = () => requestJson<Account>('account');

export const updateAccount = (account: Account) =>
  requestJson<unknown>('account', { method: 'PATCH', body: account });

export const LOGO_MAX_BYTES = 1024 * 1024;
export const LOGO_TYPES = ['image/png', 'image/jpeg'];

export async function getLogo(): Promise<Blob | null> {
  try {
    const response = await request('account/logo');
    return await response.blob();
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null;
    throw e;
  }
}

export const uploadLogo = (file: File) => request('account/logo', { method: 'PUT', body: file });

export const deleteLogo = () => request('account/logo', { method: 'DELETE' });

export const formatIban = (iban: string) => iban.replace(/(.{4})(?=.)/g, '$1 ');
