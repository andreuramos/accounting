import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { type Expense, type ExpenseDetail, type ExpenseListItem, updateExpense } from './expenses';
import { queryKeys } from './queries';

/** Saves a change to one expense and puts the saved expense in the cached lists and page, without reloading them. */
export function useUpdateExpense<Change extends Parameters<typeof updateExpense>[1]>(
  expense: Expense,
  failedMessageKey: string,
  onSaved?: () => void,
) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (change: Change) => updateExpense(expense.id, change),
    onSuccess: (updated) => {
      queryClient.setQueriesData<ExpenseListItem[]>({ queryKey: queryKeys.expenseLists }, (expenses) =>
        expenses?.map((e) => (e.id === updated.id ? { ...updated, attachment_count: e.attachment_count } : e)),
      );
      queryClient.setQueryData<ExpenseDetail>(
        queryKeys.expense(String(updated.id)),
        // the saved expense comes without the invoice lines and the files, which a change never touches
        (current) => current && { ...updated, invoice: current.invoice, attachments: current.attachments },
      );
      onSaved?.();
    },
    onError: (error) => notifications.show({ color: 'red', message: t(failedMessageKey, { message: error.message }) }),
  });
}
