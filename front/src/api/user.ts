import { requestJson } from './client';

export interface TaxData {
  /** the account's own business, which these tax data belong to */
  business_id: number;
  name: string;
  tax_name: string;
  tax_number: string;
  tax_address_street: string;
  tax_address_zip_code: string;
}

export interface User {
  email: string;
  tax_data: TaxData | null;
}

export type TaxDataInput = Omit<TaxData, 'business_id' | 'name'>;

export const getUser = () => requestJson<User>('user');

export const setTaxData = (taxData: TaxDataInput) =>
  requestJson<unknown>('user/tax_data', { method: 'POST', body: taxData });
