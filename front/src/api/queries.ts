import { useQuery } from '@tanstack/react-query';
import { getAccount, getLogo } from './account';
import { ApiError } from './client';
import { getInvoice, getInvoices, type InvoiceFilters } from './invoices';
import { getUser } from './user';

export const queryKeys = {
  user: ['user'] as const,
  account: ['account'] as const,
  logo: ['account', 'logo'] as const,
  invoices: (filters: InvoiceFilters) => ['invoices', 'list', filters] as const,
  invoiceLists: ['invoices', 'list'] as const,
  allInvoices: ['invoices'] as const,
  invoice: (invoiceNumber: string) => ['invoices', 'detail', invoiceNumber] as const,
};

export const useUser = () => useQuery({ queryKey: queryKeys.user, queryFn: getUser });

export const useAccount = () => useQuery({ queryKey: queryKeys.account, queryFn: getAccount });

export const useLogo = () => useQuery({ queryKey: queryKeys.logo, queryFn: getLogo });

/** Invoices emitted by the user's business. Disabled until the business is known. */
export function useEmittedInvoices(taxNumber: string | undefined, filters: Omit<InvoiceFilters, 'emittedBy'> = {}) {
  const allFilters: InvoiceFilters = { emittedBy: taxNumber, ...filters };
  return useQuery({
    queryKey: queryKeys.invoices(allFilters),
    queryFn: () => getInvoices(allFilters),
    enabled: Boolean(taxNumber),
  });
}

/** One invoice with its lines. A missing invoice (404) is not retried. */
export function useInvoice(invoiceNumber: string) {
  return useQuery({
    queryKey: queryKeys.invoice(invoiceNumber),
    queryFn: () => getInvoice(invoiceNumber),
    retry: (failureCount, error) => !(error instanceof ApiError && error.status === 404) && failureCount < 3,
  });
}
