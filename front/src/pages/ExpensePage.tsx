import { Anchor, Badge, Group, Paper, SimpleGrid, Skeleton, Stack, Text } from '@mantine/core';
import { IconArrowLeft } from '@tabler/icons-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { ApiError } from '../api/client';
import type { Expense, ExpenseCategory } from '../api/expenses';
import { useExpense } from '../api/queries';
import { useUpdateExpense } from '../api/useUpdateExpense';
import { ExpenseAttachments } from '../components/ExpenseAttachments';
import { ExpenseCategorySelect } from '../components/ExpenseCategorySelect';
import { InvoiceLinesTable } from '../components/InvoiceLinesTable';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { formatCents } from '../lib/money';

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Stack gap={2}>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
        {label}
      </Text>
      {children}
    </Stack>
  );
}

export function ExpensePage() {
  const { t, i18n } = useTranslation();
  const id = useParams<{ id: string }>().id ?? '';
  const expense = useExpense(id);
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long' });
  const formatDate = (date: string) => dateFormat.format(new Date(`${date}T00:00:00`));
  const notFound = expense.error instanceof ApiError && expense.error.status === 404;

  return (
    <>
      <Anchor component={Link} to="/expenses" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('expense.back')}
        </Group>
      </Anchor>
      <PageHeader
        title={expense.data?.description ?? t('expense.title')}
        subtitle={expense.data && formatDate(expense.data.date)}
      />

      {notFound && <Text>{t('expense.notFound')}</Text>}
      {expense.isError && !notFound && <QueryError error={expense.error} onRetry={() => expense.refetch()} />}
      {expense.isPending && <Skeleton h={240} radius="md" />}

      {expense.data && (
        <Stack gap="lg" maw={960}>
          <Paper withBorder radius="md" p="lg">
            <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="lg">
              <Field label={t('expenses.supplier')}>
                {expense.data.invoice ? (
                  <>
                    <Anchor component={Link} to={`/businesses/${expense.data.invoice.counterparty_id}`} fw={500}>
                      {expense.data.invoice.counterparty_name}
                    </Anchor>
                    <Text size="sm" c="dimmed">
                      {t('expense.invoiceNumber', { number: expense.data.invoice.invoice_number })}
                    </Text>
                  </>
                ) : (
                  <Text c="dimmed">{t('expenses.noInvoice')}</Text>
                )}
              </Field>
              <Field label={t('expenses.amount')}>
                <Text fw={500}>{formatCents(expense.data.amount_cents)}</Text>
              </Field>
              {expense.data.invoice && (
                <Field label={t('expenses.status')}>
                  {expense.data.invoice.paid_on ? (
                    <Text>{t('expense.paidOn', { date: formatDate(expense.data.invoice.paid_on) })}</Text>
                  ) : (
                    <Badge color="orange" variant="light">
                      {t('expenses.unpaid')}
                    </Badge>
                  )}
                </Field>
              )}
              <Field label={t('expenses.deductible')}>
                <Group gap="xs">
                  <Badge color={expense.data.deductible ? 'green' : 'gray'} variant="light">
                    {t(expense.data.deductible ? 'deductibility.deductible' : 'deductibility.notDeductible')}
                  </Badge>
                  {expense.data.non_deductible_reason && (
                    <Text size="sm" c="dimmed">
                      {expense.data.non_deductible_reason}
                    </Text>
                  )}
                </Group>
              </Field>
            </SimpleGrid>
          </Paper>

          <Paper withBorder radius="md" p="lg">
            <CategoryField expense={expense.data} />
          </Paper>

          <ExpenseAttachments expense={expense.data} />

          {expense.data.invoice && <InvoiceLinesTable invoice={expense.data.invoice} />}
        </Stack>
      )}
    </>
  );
}

/** The category of the expense, saved as soon as another one is picked. */
function CategoryField({ expense }: { expense: Expense }) {
  const { t } = useTranslation();
  const mutation = useUpdateExpense<{ category: ExpenseCategory }>(expense, 'expenses.categoryFailed');

  return (
    <ExpenseCategorySelect
      description={t('expense.categoryHint')}
      placeholder={t('expenses.uncategorized')}
      maw={360}
      error={expense.category === null}
      value={mutation.isPending ? mutation.variables.category : expense.category}
      onChange={(category) => mutation.mutate({ category })}
      disabled={mutation.isPending}
    />
  );
}
