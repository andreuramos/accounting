import { useQuery } from '@tanstack/react-query';
import { getAccount, getLogo } from './account';
import { getBusiness, getBusinesses } from './businesses';
import { ApiError } from './client';
import { type ExpenseFilters, getExpense, getExpenses } from './expenses';
import { getIncome } from './incomes';
import { getInvoice, getInvoices, type InvoiceFilters } from './invoices';
import { getUser } from './user';

export const queryKeys = {
  user: ['user'] as const,
  account: ['account'] as const,
  logo: ['account', 'logo'] as const,
  businesses: ['businesses'] as const,
  business: (id: string) => ['businesses', 'detail', id] as const,
  expenses: ['expenses'] as const,
  expenseList: (filters: ExpenseFilters) => ['expenses', 'list', filters] as const,
  expenseLists: ['expenses', 'list'] as const,
  expense: (id: string) => ['expenses', 'detail', id] as const,
  // apart from expenses: invalidating those must not download every file again
  attachment: (transactionId: number, attachmentId: number) => ['attachments', transactionId, attachmentId] as const,
  invoices: (filters: InvoiceFilters) => ['invoices', 'list', filters] as const,
  invoiceLists: ['invoices', 'list'] as const,
  allInvoices: ['invoices'] as const,
  invoice: (invoiceNumber: string) => ['invoices', 'detail', invoiceNumber] as const,
  incomes: ['incomes'] as const,
  income: (id: string) => ['incomes', 'detail', id] as const,
};

export const useUser = () => useQuery({ queryKey: queryKeys.user, queryFn: getUser });

export const useAccount = () => useQuery({ queryKey: queryKeys.account, queryFn: getAccount });

export const useLogo = () => useQuery({ queryKey: queryKeys.logo, queryFn: getLogo });

/** Customers and suppliers of the account. */
export const useBusinesses = () => useQuery({ queryKey: queryKeys.businesses, queryFn: getBusinesses });

export const useBusiness = (id: string) =>
  useQuery({ queryKey: queryKeys.business(id), queryFn: () => getBusiness(id) });

export const useExpenses = (filters: ExpenseFilters) =>
  useQuery({ queryKey: queryKeys.expenseList(filters), queryFn: () => getExpenses(filters) });

/** One expense of the account. A missing expense (404) is not retried. */
export function useExpense(id: string) {
  return useQuery({
    queryKey: queryKeys.expense(id),
    queryFn: () => getExpense(id),
    retry: (failureCount, error) => !(error instanceof ApiError && error.status === 404) && failureCount < 3,
  });
}

/** One income of the account, with its invoice. A missing income (404) is not retried. */
export function useIncome(id: string) {
  return useQuery({
    queryKey: queryKeys.income(id),
    queryFn: () => getIncome(id),
    retry: (failureCount, error) => !(error instanceof ApiError && error.status === 404) && failureCount < 3,
  });
}

/** Invoices emitted by the user's business, whatever its tax data were at the time. */
export function useEmittedInvoices(filters: Omit<InvoiceFilters, 'direction'>, { enabled }: { enabled: boolean }) {
  const allFilters: InvoiceFilters = { ...filters, direction: 'emitted' };
  return useQuery({
    queryKey: queryKeys.invoices(allFilters),
    queryFn: () => getInvoices(allFilters),
    enabled,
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
