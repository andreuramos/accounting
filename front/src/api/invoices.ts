import { request, requestJson } from './client';

export interface Invoice {
  invoice_number: string;
  invoice_date: string;
  emitter_tax_name: string;
  emitter_tax_number: string;
  receiver_name: string;
  receiver_tax_name: string;
  receiver_tax_number: string;
  receiver_tax_address_street: string;
  receiver_tax_address_zip_code: string;
  base_amount_cents: number;
  vat_amount_cents: number;
  total_amount_cents: number;
}

export interface InvoiceFilters {
  emittedBy?: string;
  from?: string;
  to?: string;
}

export interface InvoiceLineInput {
  concept: string;
  quantity: number;
  /** unit price, in cents */
  amount: number;
  vat_percent: number;
}

export interface EmitInvoiceInput {
  customer_name: string;
  customer_tax_name: string;
  customer_tax_number: string;
  customer_tax_address: string;
  customer_tax_zip_code: string;
  /** YYYY-MM-DD */
  date: string;
  lines: InvoiceLineInput[];
}

export const getInvoices = ({ emittedBy, from, to }: InvoiceFilters) =>
  requestJson<Invoice[]>('invoice', { query: { emitted_by: emittedBy, from, to } });

export const emitInvoice = (invoice: EmitInvoiceInput) =>
  requestJson<{ invoice_number: string }>('invoice', { method: 'POST', body: invoice });

export async function getInvoicePdf(invoiceNumber: string): Promise<Blob> {
  const response = await request('invoice/pdf', { query: { number: invoiceNumber } });
  return response.blob();
}
