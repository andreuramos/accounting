import { requestJson } from './client';
import type { Attachment } from './attachments';
import type { InvoiceDetail } from './invoices';

export const EXPENSE_CATEGORIES = ['production', 'fixed', 'material', 'research_innovation'] as const;
export type ExpenseCategory = (typeof EXPENSE_CATEGORIES)[number];

/** For income tax: whether the expense counts, and why not when it does not. */
export interface Deductibility {
  deductible: boolean;
  /** only when not deductible, and optional then */
  non_deductible_reason: string | null;
}

export interface ExpenseInvoice {
  invoice_number: string;
  counterparty_name: string;
  /** YYYY-MM-DD, null while unpaid */
  paid_on: string | null;
  vat_amount_cents: number;
  total_amount_cents: number;
}

export interface Expense extends Deductibility {
  id: number;
  /** VAT excluded */
  amount_cents: number;
  description: string;
  /** YYYY-MM-DD */
  date: string;
  invoice: ExpenseInvoice | null;
  /** null: recorded before categories existed */
  category: ExpenseCategory | null;
}

export interface ExpenseListItem extends Expense {
  attachment_count: number;
}

export interface ExpenseDetail extends Expense {
  invoice: InvoiceDetail | null;
  attachments: Attachment[];
}

/** from and to: YYYY-MM-DD, both inclusive */
export interface ExpenseFilters {
  from: string;
  to: string;
}

export const getExpenses = ({ from, to }: ExpenseFilters) =>
  requestJson<ExpenseListItem[]>('expense', { query: { from, to } });

export const getExpense = (id: string) => requestJson<ExpenseDetail>(`expense/${id}`);

export interface ExpenseInput extends Deductibility {
  /** cents */
  amount: number;
  description: string;
  /** YYYY-MM-DD */
  date: string;
  category: ExpenseCategory;
}

export const createExpense = (expense: ExpenseInput) =>
  requestJson<{ id: number }>('expense', { method: 'POST', body: expense });

export const updateExpense = (id: number, changes: { category: ExpenseCategory } | Deductibility) =>
  requestJson<Expense>(`expense/${id}`, { method: 'PATCH', body: changes });
