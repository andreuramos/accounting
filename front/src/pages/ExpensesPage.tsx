import { Badge, Button, Center, Paper, Skeleton, Stack, Table, Text } from '@mantine/core';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconPlus, IconReceiptOff } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { type Expense, type ExpenseCategory, updateExpense } from '../api/expenses';
import { queryKeys, useExpenses } from '../api/queries';
import { ExpenseCategorySelect } from '../components/ExpenseCategorySelect';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { formatCents } from '../lib/money';

export function ExpensesPage() {
  const { t, i18n } = useTranslation();
  const expenses = useExpenses();
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium' });
  const formatDate = (date: string) => dateFormat.format(new Date(`${date}T00:00:00`));

  return (
    <>
      <PageHeader
        title={t('expenses.title')}
        subtitle={t('expenses.subtitle')}
        actions={
          <Button component={Link} to="/expenses/new" leftSection={<IconPlus size={16} />}>
            {t('expenses.new')}
          </Button>
        }
      />

      {expenses.isError && <QueryError error={expenses.error} onRetry={() => expenses.refetch()} />}

      <Paper withBorder radius="md">
        <Table.ScrollContainer minWidth={840}>
          <Table verticalSpacing="sm">
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('expenses.date')}</Table.Th>
                <Table.Th>{t('expenses.concept')}</Table.Th>
                <Table.Th>{t('expenses.supplier')}</Table.Th>
                <Table.Th>{t('expenses.category')}</Table.Th>
                <Table.Th ta="right">{t('expenses.amount')}</Table.Th>
                <Table.Th>{t('expenses.status')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {expenses.isPending &&
                [0, 1, 2].map((i) => (
                  <Table.Tr key={i}>
                    <Table.Td colSpan={6}>
                      <Skeleton h={20} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              {expenses.data?.map((expense) => {
                const { id, date, description, amount_cents, invoice } = expense;
                return (
                  <Table.Tr key={id}>
                    <Table.Td>{formatDate(date)}</Table.Td>
                    <Table.Td>{description}</Table.Td>
                    <Table.Td>
                      {invoice ? (
                        <>
                          <Text size="sm">{invoice.counterparty_name}</Text>
                          <Text size="xs" c="dimmed">
                            {invoice.invoice_number}
                          </Text>
                        </>
                      ) : (
                        <Text size="sm" c="dimmed">
                          {t('expenses.noInvoice')}
                        </Text>
                      )}
                    </Table.Td>
                    <Table.Td>
                      <CategoryCell expense={expense} />
                    </Table.Td>
                    <Table.Td ta="right" fw={500}>
                      {formatCents(amount_cents)}
                    </Table.Td>
                    <Table.Td>
                      {invoice?.paid_on && (
                        <Stack gap={0} align="flex-start">
                          <Badge color="green" variant="light">
                            {t('expenses.paid')}
                          </Badge>
                          <Text size="xs" c="dimmed">
                            {formatDate(invoice.paid_on)}
                          </Text>
                        </Stack>
                      )}
                      {invoice && !invoice.paid_on && (
                        <Badge color="orange" variant="light">
                          {t('expenses.unpaid')}
                        </Badge>
                      )}
                    </Table.Td>
                  </Table.Tr>
                );
              })}
            </Table.Tbody>
          </Table>
        </Table.ScrollContainer>

        {expenses.isSuccess && expenses.data.length === 0 && (
          <Center py={48}>
            <Stack align="center" gap={4}>
              <IconReceiptOff size={32} color="var(--mantine-color-gray-5)" />
              <Text fw={500}>{t('expenses.empty')}</Text>
              <Text size="sm" c="dimmed">
                {t('expenses.emptyHint')}
              </Text>
            </Stack>
          </Center>
        )}
      </Paper>
    </>
  );
}

/** The category of an expense, set or changed right from the list. */
function CategoryCell({ expense }: { expense: Expense }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: (category: ExpenseCategory) => updateExpense(expense.id, { category }),
    onSuccess: (updated) =>
      queryClient.setQueryData<Expense[]>(queryKeys.expenses, (expenses) =>
        expenses?.map((e) => (e.id === updated.id ? updated : e)),
      ),
    onError: (error) =>
      notifications.show({ color: 'red', message: t('expenses.categoryFailed', { message: error.message }) }),
  });

  return (
    <ExpenseCategorySelect
      label={undefined}
      aria-label={t('expenses.category')}
      placeholder={t('expenses.uncategorized')}
      size="xs"
      w={190}
      error={expense.category === null}
      value={mutation.isPending ? mutation.variables : expense.category}
      onChange={(category) => mutation.mutate(category)}
      disabled={mutation.isPending}
      comboboxProps={{ width: 280, position: 'bottom-start' }}
    />
  );
}
