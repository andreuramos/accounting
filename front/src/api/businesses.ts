import type { Language } from './account';
import { requestJson } from './client';

/** A customer or supplier, with its current tax data. */
export interface Business {
  id: number;
  name: string;
  tax_name: string;
  tax_number: string;
  tax_address: string;
  tax_zip_code: string;
  /** null: the account's default language */
  language: Language | null;
}

export type BusinessInput = Omit<Business, 'id'>;

const businessPath = (id: string | number) => `business/${encodeURIComponent(id)}`;

export const getBusinesses = () => requestJson<Business[]>('business');

export const getBusiness = (id: string) => requestJson<Business>(businessPath(id));

export const updateBusiness = (id: number, changes: Partial<BusinessInput>) =>
  requestJson<Business>(businessPath(id), { method: 'PATCH', body: changes });
