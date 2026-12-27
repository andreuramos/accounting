import type { Language } from './account';
import type { Deductibility, ExpenseCategory } from './expenses';
import { request, requestJson } from './client';

interface InvoiceTotals {
  invoice_date: string;
  /** YYYY-MM-DD, null while unpaid */
  paid_on: string | null;
  emitter_tax_name: string;
  emitter_tax_number: string;
  base_amount_cents: number;
  vat_amount_cents: number;
  equivalence_surcharge_amount_cents: number;
  total_amount_cents: number;
  /** the income or expense the invoice is booked as */
  transaction_id: number;
  /** the description of that income or expense */
  concept: string;
}

/** An invoice to or from a customer or supplier, with its number. */
export interface Invoice extends InvoiceTotals {
  kind: 'full';
  invoice_number: string;
  /** id of the business on the other side: the customer, or the supplier of a received invoice */
  counterparty_id: number;
  counterparty_name: string;
  receiver_tax_name: string;
  receiver_tax_number: string;
  receiver_tax_address_street: string;
  receiver_tax_address_zip_code: string;
}

/** Sales without an invoice to a customer, grouped or not: no number, no customer, paid on its date. */
export interface SimplifiedInvoice extends InvoiceTotals {
  kind: 'simplified';
  invoice_number: null;
  counterparty_id: null;
  counterparty_name: null;
  receiver_tax_name: null;
  receiver_tax_number: null;
  receiver_tax_address_street: null;
  receiver_tax_address_zip_code: null;
}

export type AnyInvoice = Invoice | SimplifiedInvoice;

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

interface WithLines {
  emitter_tax_address: string;
  lines: InvoiceLine[];
}

export interface InvoiceDetail extends Invoice, WithLines {
  receiver_tax_address: string;
}

export interface SimplifiedInvoiceDetail extends SimplifiedInvoice, WithLines {
  receiver_tax_address: null;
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

export interface SalesLineInput {
  /** the base, VAT excluded, in cents */
  amount: number;
  vat_percent: number;
}

export interface RecordSalesInput {
  /** YYYY-MM-DD */
  date: string;
  /** what the sales were, e.g. a market: the description of the income */
  concept: string;
  /** a total per VAT rate */
  lines: SalesLineInput[];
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
  requestJson<AnyInvoice[]>('invoice', {
    query: { direction, from, to, paid: paid === undefined ? undefined : String(paid) },
  });

export const getInvoice = (invoiceNumber: string) =>
  requestJson<InvoiceDetail>(invoicePath(invoiceNumber));

/** paidOn: YYYY-MM-DD, or null to mark it unpaid */
export const updateInvoicePayment = (invoiceNumber: string, paidOn: string | null) =>
  requestJson<InvoiceDetail>(invoicePath(invoiceNumber), { method: 'PATCH', body: { paid_on: paidOn } });

export const emitInvoice = (invoice: EmitInvoiceInput) =>
  requestJson<{ invoice_number: string }>('invoice', { method: 'POST', body: invoice });

export const recordSales = (sales: RecordSalesInput) =>
  requestJson<{ income_id: number }>('invoice', { method: 'POST', body: { kind: 'simplified', ...sales } });

export const receiveInvoice = (invoice: ReceiveInvoiceInput) =>
  requestJson<{ expense_id: number }>('invoice/receive', { method: 'POST', body: invoice });

export async function getInvoicePdf(invoiceNumber: string): Promise<Blob> {
  const response = await request(`${invoicePath(invoiceNumber)}/pdf`);
  return response.blob();
}
