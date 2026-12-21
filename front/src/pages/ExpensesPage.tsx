import {
  Anchor,
  Badge,
  Button,
  Center,
  Group,
  Paper,
  Popover,
  Skeleton,
  Stack,
  Table,
  Text,
  UnstyledButton,
} from '@mantine/core';
import { IconPlus, IconReceiptOff } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import type { Deductibility, Expense } from '../api/expenses';
import { useExpenses } from '../api/queries';
import { useUpdateExpense } from '../api/useUpdateExpense';
import {
  DeductibilityFields,
  type DeductibilityValues,
  fromDeductibility,
  toDeductibility,
} from '../components/DeductibilityFields';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { formatCents } from '../lib/money';

export function ExpensesPage() {
  const { t, i18n } = useTranslation();
  const expenses = useExpenses();
  const navigate = useNavigate();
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
        <Table.ScrollContainer minWidth={960}>
          <Table verticalSpacing="sm">
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('expenses.date')}</Table.Th>
                <Table.Th>{t('expenses.supplier')}</Table.Th>
                <Table.Th>{t('expenses.concept')}</Table.Th>
                <Table.Th>{t('expenses.category')}</Table.Th>
                <Table.Th>{t('expenses.deductible')}</Table.Th>
                <Table.Th ta="right">{t('expenses.amount')}</Table.Th>
                <Table.Th>{t('expenses.status')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {expenses.isPending &&
                [0, 1, 2].map((i) => (
                  <Table.Tr key={i}>
                    <Table.Td colSpan={7}>
                      <Skeleton h={20} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              {expenses.data?.map((expense) => {
                const { id, date, description, amount_cents, invoice } = expense;
                return (
                  <Table.Tr key={id} onClick={() => navigate(`/expenses/${id}`)} style={{ cursor: 'pointer' }}>
                    <Table.Td>{formatDate(date)}</Table.Td>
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
                      <Anchor
                        component={Link}
                        to={`/expenses/${id}`}
                        onClick={(event) => event.stopPropagation()}
                        size="sm"
                      >
                        {description}
                      </Anchor>
                    </Table.Td>
                    <Table.Td>
                      <CategoryCell expense={expense} />
                    </Table.Td>
                    {/* its popover is rendered in a portal, but React still bubbles its clicks up to the row */}
                    <Table.Td onClick={(event) => event.stopPropagation()} style={{ cursor: 'auto' }}>
                      <DeductibilityCell expense={expense} />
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

/** The category of an expense, in red while it has none, to be set on the expense's page. */
function CategoryCell({ expense }: { expense: Expense }) {
  const { t } = useTranslation();

  return expense.category ? (
    <Text size="sm">{t(`expenseCategories.${expense.category}.label`)}</Text>
  ) : (
    <Text size="sm" c="red">
      {t('expenses.uncategorized')}
    </Text>
  );
}

/** Whether an expense is deductible, and why not, changed right from the list. */
function DeductibilityCell({ expense }: { expense: Expense }) {
  const { t } = useTranslation();
  const [opened, setOpened] = useState(false);
  const [values, setValues] = useState<DeductibilityValues>(() => fromDeductibility(expense));
  const mutation = useUpdateExpense<Deductibility>(expense, 'expenses.deductibleFailed', () => setOpened(false));
  const open = () => {
    setValues(fromDeductibility(expense));
    setOpened(true);
  };

  return (
    <Popover opened={opened} onChange={setOpened} position="bottom-start" width={320} withArrow trapFocus>
      <Popover.Target>
        <UnstyledButton
          aria-label={t('deductibility.change')}
          onClick={() => (opened ? setOpened(false) : open())}
        >
          <Stack gap={0} align="flex-start">
            <Badge color={expense.deductible ? 'green' : 'gray'} variant="light">
              {t(expense.deductible ? 'deductibility.deductible' : 'deductibility.notDeductible')}
            </Badge>
            {expense.non_deductible_reason && (
              <Text size="xs" c="dimmed" maw={160} truncate>
                {expense.non_deductible_reason}
              </Text>
            )}
          </Stack>
        </UnstyledButton>
      </Popover.Target>
      <Popover.Dropdown>
        <Stack>
          <DeductibilityFields value={values} onChange={setValues} />
          <Group justify="flex-end">
            <Button variant="default" size="xs" onClick={() => setOpened(false)}>
              {t('common.cancel')}
            </Button>
            <Button size="xs" loading={mutation.isPending} onClick={() => mutation.mutate(toDeductibility(values))}>
              {t('common.save')}
            </Button>
          </Group>
        </Stack>
      </Popover.Dropdown>
    </Popover>
  );
}
