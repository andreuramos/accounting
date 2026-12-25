import type { Language } from './account';
import type { Deductibility, ExpenseCategory } from './expenses';
import { request, requestJson } from './client';

export interface Invoice {
  invoice_number: string;
  invoice_date: string;
  /** YYYY-MM-DD, null while unpaid */
  paid_on: string | null;
  emitter_tax_name: string;
  emitter_tax_number: string;
  /** id of the business on the other side: the customer, or the supplier of a received invoice */
  counterparty_id: number;
  counterparty_name: string;
  receiver_tax_name: string;
  receiver_tax_number: string;
  receiver_tax_address_street: string;
  receiver_tax_address_zip_code: string;
  base_amount_cents: number;
  vat_amount_cents: number;
  equivalence_surcharge_amount_cents: number;
  total_amount_cents: number;
}

export interface InvoiceLine {
  concept: string;
  quantity: number;
  unit_price_cents: number;
  vat_percent: number;
  base_amount_cents: number;
  vat_amount_cents: number;
  equivalence_surcharge_percent: number;
  equivalence_surcharge_amount_cents: number;
  total_amount_cents: number;
}

export interface InvoiceDetail extends Invoice {
  receiver_tax_address: string;
  emitter_tax_address: string;
  lines: InvoiceLine[];
}

export interface InvoiceFilters {
  direction?: 'emitted' | 'received';
  from?: string;
  to?: string;
  paid?: boolean;
}

export interface InvoiceLineInput {
  concept: string;
  quantity: number;
  /** unit price, in cents */
  amount: number;
  vat_percent: number;
  equivalence_surcharge_percent: number;
}

export interface EmitInvoiceInput {
  customer_name: string;
  customer_tax_name: string;
  customer_tax_number: string;
  customer_tax_address: string;
  customer_tax_zip_code: string;
  /** only used for a new customer; null: the account's default language */
  customer_language: Language | null;
  /** YYYY-MM-DD */
  date: string;
  lines: InvoiceLineInput[];
}

export interface ReceiveInvoiceInput extends Deductibility {
  provider_name: string;
  provider_tax_name: string;
  provider_tax_number: string;
  provider_tax_address: string;
  provider_tax_zip_code: string;
  invoice_number: string;
  /** YYYY-MM-DD */
  date: string;
  /** YYYY-MM-DD, null while unpaid */
  paid_on: string | null;
  lines: InvoiceLineInput[];
  /** of its expense */
  category: ExpenseCategory;
  /** the description of its expense, not part of the invoice */
  concept: string;
}

/** API path of one invoice: invoice/{number} */
const invoicePath = (invoiceNumber: string) => `invoice/${encodeURIComponent(invoiceNumber)}`;

export const getInvoices = ({ direction, from, to, paid }: InvoiceFilters) =>
  requestJson<Invoice[]>('invoice', {
    query: { direction, from, to, paid: paid === undefined ? undefined : String(paid) },
  });

export const getInvoice = (invoiceNumber: string) =>
  requestJson<InvoiceDetail>(invoicePath(invoiceNumber));

/** paidOn: YYYY-MM-DD, or null to mark it unpaid */
export const updateInvoicePayment = (invoiceNumber: string, paidOn: string | null) =>
  requestJson<InvoiceDetail>(invoicePath(invoiceNumber), { method: 'PATCH', body: { paid_on: paidOn } });

export const emitInvoice = (invoice: EmitInvoiceInput) =>
  requestJson<{ invoice_number: string }>('invoice', { method: 'POST', body: invoice });

export const receiveInvoice = (invoice: ReceiveInvoiceInput) =>
  requestJson<{ expense_id: number }>('invoice/receive', { method: 'POST', body: invoice });

export async function getInvoicePdf(invoiceNumber: string): Promise<Blob> {
  const response = await request(`${invoicePath(invoiceNumber)}/pdf`);
  return response.blob();
}
