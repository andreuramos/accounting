import { requestJson } from './client';

export interface TaxData {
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

export type TaxDataInput = Omit<TaxData, 'name'>;

export const getUser = () => requestJson<User>('user');

export const setTaxData = (taxData: TaxDataInput) =>
  requestJson<unknown>('user/tax_data', { method: 'POST', body: taxData });
