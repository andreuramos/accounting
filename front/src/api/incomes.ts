import { requestJson } from './client';
import type { InvoiceDetail, SimplifiedInvoiceDetail } from './invoices';

export interface IncomeDetail {
  id: number;
  /** VAT excluded */
  amount_cents: number;
  description: string;
  /** YYYY-MM-DD */
  date: string;
  invoice: InvoiceDetail | SimplifiedInvoiceDetail | null;
}

export const getIncome = (id: string) => requestJson<IncomeDetail>(`income/${id}`);
