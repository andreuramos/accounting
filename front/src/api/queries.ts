import { useQuery } from '@tanstack/react-query';
import { getInvoices, type InvoiceFilters } from './invoices';
import { getUser } from './user';

export const queryKeys = {
  user: ['user'] as const,
  invoices: (filters: InvoiceFilters) => ['invoices', filters] as const,
  allInvoices: ['invoices'] as const,
};

export const useUser = () => useQuery({ queryKey: queryKeys.user, queryFn: getUser });

/** Invoices emitted by the user's business. Disabled until the business is known. */
export function useEmittedInvoices(taxNumber: string | undefined, period?: { from: string; to: string }) {
  const filters: InvoiceFilters = { emittedBy: taxNumber, ...period };
  return useQuery({
    queryKey: queryKeys.invoices(filters),
    queryFn: () => getInvoices(filters),
    enabled: Boolean(taxNumber),
  });
}
