import { requestJson } from './client';

export interface Account {
  iban: string | null;
}

export const getAccount = () => requestJson<Account>('account');

export const updateAccount = (account: Account) =>
  requestJson<unknown>('account', { method: 'PATCH', body: account });

export const formatIban = (iban: string) => iban.replace(/(.{4})(?=.)/g, '$1 ');
