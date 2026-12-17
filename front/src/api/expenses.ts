import { requestJson } from './client';

export interface ExpenseInvoice {
  invoice_number: string;
  counterparty_name: string;
  /** YYYY-MM-DD, null while unpaid */
  paid_on: string | null;
}

export interface Expense {
  id: number;
  /** VAT excluded */
  amount_cents: number;
  description: string;
  /** YYYY-MM-DD */
  date: string;
  invoice: ExpenseInvoice | null;
}

export const getExpenses = () => requestJson<Expense[]>('expense');
