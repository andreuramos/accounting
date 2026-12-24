import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { type Expense, updateExpense } from './expenses';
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
      queryClient.setQueriesData<Expense[]>({ queryKey: queryKeys.expenseLists }, (expenses) =>
        expenses?.map((e) => (e.id === updated.id ? updated : e)),
      );
      queryClient.setQueryData(queryKeys.expense(String(updated.id)), updated);
      onSaved?.();
    },
    onError: (error) => notifications.show({ color: 'red', message: t(failedMessageKey, { message: error.message }) }),
  });
}
