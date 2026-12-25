import {
  Anchor,
  Badge,
  Button,
  Center,
  CloseButton,
  Group,
  Paper,
  Popover,
  SegmentedControl,
  Select,
  Skeleton,
  Stack,
  Table,
  Text,
  TextInput,
  Tooltip,
  UnstyledButton,
} from '@mantine/core';
import { IconPaperclip, IconPlus, IconReceiptOff, IconSearch } from '@tabler/icons-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { type Deductibility, EXPENSE_CATEGORIES, type Expense, type ExpenseCategory } from '../api/expenses';
import { useExpenses } from '../api/queries';
import { useUpdateExpense } from '../api/useUpdateExpense';
import {
  DeductibilityFields,
  type DeductibilityValues,
  fromDeductibility,
  toDeductibility,
} from '../components/DeductibilityFields';
import { PageHeader } from '../components/PageHeader';
import { PeriodFilter } from '../components/PeriodFilter';
import { QueryError } from '../components/QueryError';
import { formatCents } from '../lib/money';
import { currentQuarter, type Period, periodRange } from '../lib/periods';
import { matchesQuery } from '../lib/search';

const UNCATEGORIZED = 'uncategorized';
type DeductibleFilter = 'all' | 'deductible' | 'notDeductible';

/** Narrow the expenses of a period down; null and 'all' keep everything. */
interface Filters {
  supplier: string | null;
  category: ExpenseCategory | typeof UNCATEGORIZED | null;
  deductible: DeductibleFilter;
  concept: string;
}

const NO_FILTERS: Filters = { supplier: null, category: null, deductible: 'all', concept: '' };

const matches = (expense: Expense, { supplier, category, deductible, concept }: Filters) =>
  (supplier === null || expense.invoice?.counterparty_name === supplier) &&
  (category === null || (expense.category ?? UNCATEGORIZED) === category) &&
  (deductible === 'all' || expense.deductible === (deductible === 'deductible')) &&
  matchesQuery(concept, [expense.description]);

export function ExpensesPage() {
  const { t, i18n } = useTranslation();
  const now = new Date();
  const [period, setPeriod] = useState<Period>({ year: now.getFullYear(), quarter: currentQuarter(now) });
  const [filters, setFilters] = useState<Filters>(NO_FILTERS);
  const expenses = useExpenses(periodRange(period));
  const navigate = useNavigate();
  const rows = useMemo(() => (expenses.data ?? []).filter((e) => matches(e, filters)), [expenses.data, filters]);
  const suppliers = useMemo(() => {
    const names = (expenses.data ?? []).flatMap((e) => (e.invoice ? [e.invoice.counterparty_name] : []));
    return [...new Set(names)].sort();
  }, [expenses.data]);
  const totals = rows.reduce(
    (sum, { amount_cents, invoice }) => ({
      base: sum.base + amount_cents,
      vat: sum.vat + (invoice?.vat_amount_cents ?? 0),
      total: sum.total + (invoice?.total_amount_cents ?? amount_cents),
    }),
    { base: 0, vat: 0, total: 0 },
  );
  const isFiltered =
    filters.supplier !== null ||
    filters.category !== null ||
    filters.deductible !== 'all' ||
    filters.concept.trim() !== '';
  const setFilter = <Key extends keyof Filters>(key: Key, value: Filters[Key]) =>
    setFilters((current) => ({ ...current, [key]: value }));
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

      <Group mb="md" gap="sm">
        <PeriodFilter value={period} onChange={setPeriod} />
        <TextInput
          aria-label={t('expenses.conceptFilter')}
          placeholder={t('expenses.conceptFilter')}
          leftSection={<IconSearch size={16} />}
          rightSection={
            filters.concept && (
              <CloseButton aria-label={t('expenses.clearConcept')} onClick={() => setFilter('concept', '')} size="sm" />
            )
          }
          value={filters.concept}
          onChange={(event) => setFilter('concept', event.currentTarget.value)}
          w={{ base: '100%', sm: 240 }}
        />
        <Select
          aria-label={t('expenses.supplierFilter')}
          placeholder={t('expenses.allSuppliers')}
          data={suppliers}
          value={filters.supplier}
          onChange={(supplier) => setFilter('supplier', supplier)}
          searchable
          clearable
          w={200}
        />
        <Select
          aria-label={t('expenses.categoryFilter')}
          placeholder={t('expenses.allCategories')}
          data={[
            ...EXPENSE_CATEGORIES.map((category) => ({
              value: category,
              label: t(`expenseCategories.${category}.label`),
            })),
            { value: UNCATEGORIZED, label: t('expenses.uncategorized') },
          ]}
          value={filters.category}
          onChange={(category) => setFilter('category', category as Filters['category'])}
          clearable
          w={200}
        />
        <SegmentedControl
          aria-label={t('expenses.deductibleFilter')}
          value={filters.deductible}
          onChange={(deductible) => setFilter('deductible', deductible as DeductibleFilter)}
          data={[
            { value: 'all', label: t('expenses.allDeductibility') },
            { value: 'deductible', label: t('deductibility.deductible') },
            { value: 'notDeductible', label: t('deductibility.notDeductible') },
          ]}
        />
        {isFiltered && (
          <Button variant="subtle" onClick={() => setFilters(NO_FILTERS)}>
            {t('expenses.clearFilters')}
          </Button>
        )}
      </Group>

      {expenses.isError && <QueryError error={expenses.error} onRetry={() => expenses.refetch()} />}

      <Paper withBorder radius="md">
        <Table.ScrollContainer minWidth={1100}>
          <Table verticalSpacing="sm">
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('expenses.date')}</Table.Th>
                <Table.Th>{t('expenses.supplier')}</Table.Th>
                <Table.Th>{t('expenses.concept')}</Table.Th>
                <Table.Th>{t('expenses.category')}</Table.Th>
                <Table.Th>{t('expenses.deductible')}</Table.Th>
                <Table.Th ta="right">{t('expenses.base')}</Table.Th>
                <Table.Th ta="right">{t('expenses.vat')}</Table.Th>
                <Table.Th ta="right">{t('expenses.total')}</Table.Th>
                <Table.Th>{t('expenses.status')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {expenses.isPending &&
                [0, 1, 2].map((i) => (
                  <Table.Tr key={i}>
                    <Table.Td colSpan={9}>
                      <Skeleton h={20} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              {rows.map((expense) => {
                const { id, date, description, amount_cents, invoice, attachment_count } = expense;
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
                      <Group gap={6} wrap="nowrap">
                        <Anchor
                          component={Link}
                          to={`/expenses/${id}`}
                          onClick={(event) => event.stopPropagation()}
                          size="sm"
                        >
                          {description}
                        </Anchor>
                        {attachment_count > 0 && (
                          <Tooltip label={t('expenses.files', { count: attachment_count })}>
                            <IconPaperclip
                              size={14}
                              role="img"
                              aria-label={t('expenses.files', { count: attachment_count })}
                              color="var(--mantine-color-dimmed)"
                              style={{ flexShrink: 0 }}
                            />
                          </Tooltip>
                        )}
                      </Group>
                    </Table.Td>
                    <Table.Td>
                      <CategoryCell expense={expense} />
                    </Table.Td>
                    {/* its popover is rendered in a portal, but React still bubbles its clicks up to the row */}
                    <Table.Td onClick={(event) => event.stopPropagation()} style={{ cursor: 'auto' }}>
                      <DeductibilityCell expense={expense} />
                    </Table.Td>
                    <Table.Td ta="right">{formatCents(amount_cents)}</Table.Td>
                    <Table.Td ta="right">
                      {invoice ? (
                        formatCents(invoice.vat_amount_cents)
                      ) : (
                        <Text size="sm" c="dimmed" span>
                          {t('expenses.noVat')}
                        </Text>
                      )}
                    </Table.Td>
                    <Table.Td ta="right" fw={500}>
                      {formatCents(invoice?.total_amount_cents ?? amount_cents)}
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
            {rows.length > 0 && (
              <Table.Tfoot>
                <Table.Tr fw={600}>
                  <Table.Td colSpan={5}>{t('expenses.periodTotal', { count: rows.length })}</Table.Td>
                  <Table.Td ta="right">{formatCents(totals.base)}</Table.Td>
                  <Table.Td ta="right">{formatCents(totals.vat)}</Table.Td>
                  <Table.Td ta="right">{formatCents(totals.total)}</Table.Td>
                  <Table.Td />
                </Table.Tr>
              </Table.Tfoot>
            )}
          </Table>
        </Table.ScrollContainer>

        {expenses.isSuccess && rows.length === 0 && (
          <Center py={48}>
            <Stack align="center" gap={4}>
              <IconReceiptOff size={32} color="var(--mantine-color-gray-5)" />
              <Text fw={500}>{t(isFiltered ? 'expenses.noMatches' : 'expenses.empty')}</Text>
              <Text size="sm" c="dimmed">
                {t(isFiltered ? 'expenses.noMatchesHint' : 'expenses.emptyHint')}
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
