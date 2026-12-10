import {
  ActionIcon,
  Anchor,
  Badge,
  Button,
  Center,
  CloseButton,
  Group,
  Paper,
  SegmentedControl,
  Select,
  Skeleton,
  Stack,
  Table,
  Text,
  TextInput,
  Tooltip,
} from '@mantine/core';
import { IconDownload, IconFileOff, IconPlus, IconSearch } from '@tabler/icons-react';
import { useMemo, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { type Invoice } from '../api/invoices';
import { useEmittedInvoices, useUser } from '../api/queries';
import { MissingTaxDataAlert } from '../components/MissingTaxDataAlert';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { downloadInvoicePdf } from '../lib/downloadInvoicePdf';
import { formatCents } from '../lib/money';
import { matchesQuery } from '../lib/search';
import { currentQuarter, periodRange, type Period, type Quarter } from '../lib/periods';

const YEARS_SHOWN = 6;

const invoicePath = (invoiceNumber: string) => `/invoices/${encodeURIComponent(invoiceNumber)}`;

type PaymentFilter = 'all' | 'unpaid' | 'paid';
const PAID_FILTER: Record<PaymentFilter, boolean | undefined> = { all: undefined, unpaid: false, paid: true };

export function InvoicesPage() {
  const { t, i18n } = useTranslation();
  const navigate = useNavigate();
  const now = new Date();
  const [period, setPeriod] = useState<Period>({ year: now.getFullYear(), quarter: currentQuarter(now) });
  const user = useUser();
  const taxNumber = user.data?.tax_data?.tax_number;
  const [payment, setPayment] = useState<PaymentFilter>('all');
  const invoices = useEmittedInvoices(taxNumber, { ...periodRange(period), paid: PAID_FILTER[payment] });
  const [customerQuery, setCustomerQuery] = useState('');

  const rows = useMemo(
    () =>
      (invoices.data ?? [])
        .filter((invoice) => matchesQuery(customerQuery, [invoice.counterparty_name, invoice.receiver_tax_name]))
        .sort(
          (a, b) => b.invoice_date.localeCompare(a.invoice_date) || b.invoice_number.localeCompare(a.invoice_number),
        ),
    [invoices.data, customerQuery],
  );
  const isFiltered = customerQuery.trim() !== '';
  const totals = rows.reduce(
    (sum, invoice) => ({
      base: sum.base + invoice.base_amount_cents,
      vat: sum.vat + invoice.vat_amount_cents,
      surcharge: sum.surcharge + invoice.equivalence_surcharge_amount_cents,
      total: sum.total + invoice.total_amount_cents,
    }),
    { base: 0, vat: 0, surcharge: 0, total: 0 },
  );
  const hasSurcharge = totals.surcharge > 0;
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'medium' });
  const years = Array.from({ length: YEARS_SHOWN }, (_, i) => String(now.getFullYear() - i));
  const hasNoTaxData = user.isSuccess && !user.data.tax_data;
  const [emptyMessage, emptyHint] = isFiltered
    ? [t('invoices.noMatches', { query: customerQuery.trim() }), t('invoices.noMatchesHint')]
    : {
        all: [t('invoices.empty'), t('invoices.emptyHint')],
        unpaid: [t('invoices.noUnpaid'), t('invoices.noUnpaidHint')],
        paid: [t('invoices.noPaid'), t('invoices.noPaidHint')],
      }[payment];

  return (
    <>
      <PageHeader
        title={t('invoices.title')}
        subtitle={t('invoices.subtitle')}
        actions={
          <Button component={Link} to="/invoices/new" leftSection={<IconPlus size={16} />} disabled={hasNoTaxData}>
            {t('invoices.new')}
          </Button>
        }
      />

      {hasNoTaxData && <MissingTaxDataAlert />}

      <Group mb="md" gap="sm">
        <Select
          aria-label={t('periods.year')}
          data={years}
          value={String(period.year)}
          onChange={(year) => year && setPeriod((p) => ({ ...p, year: Number(year) }))}
          allowDeselect={false}
          w={110}
        />
        <SegmentedControl
          value={period.quarter === null ? 'year' : String(period.quarter)}
          onChange={(value) =>
            setPeriod((p) => ({ ...p, quarter: value === 'year' ? null : (Number(value) as Quarter) }))
          }
          data={[
            { value: 'year', label: t('periods.wholeYear') },
            ...[1, 2, 3, 4].map((q) => ({ value: String(q), label: t('periods.quarter', { quarter: q }) })),
          ]}
        />
        <TextInput
          aria-label={t('invoices.customerFilter')}
          placeholder={t('invoices.customerFilter')}
          leftSection={<IconSearch size={16} />}
          rightSection={
            isFiltered && (
              <CloseButton aria-label={t('invoices.clearFilter')} onClick={() => setCustomerQuery('')} size="sm" />
            )
          }
          value={customerQuery}
          onChange={(event) => setCustomerQuery(event.currentTarget.value)}
          w={{ base: '100%', sm: 280 }}
        />
        <SegmentedControl
          aria-label={t('invoices.paymentFilter')}
          value={payment}
          onChange={(value) => setPayment(value as PaymentFilter)}
          data={[
            { value: 'all', label: t('invoices.allPayments') },
            { value: 'unpaid', label: t('invoices.unpaid') },
            { value: 'paid', label: t('invoices.paid') },
          ]}
        />
      </Group>

      {user.isError && <QueryError error={user.error} onRetry={() => user.refetch()} />}
      {invoices.isError && <QueryError error={invoices.error} onRetry={() => invoices.refetch()} />}

      <Paper withBorder radius="md">
        <Table.ScrollContainer minWidth={720}>
          <Table verticalSpacing="sm" highlightOnHover>
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('invoices.number')}</Table.Th>
                <Table.Th>{t('invoices.date')}</Table.Th>
                <Table.Th>{t('invoices.customer')}</Table.Th>
                <Table.Th ta="right">{t('invoices.base')}</Table.Th>
                <Table.Th ta="right">{t('invoices.vat')}</Table.Th>
                {hasSurcharge && <Table.Th ta="right">{t('invoices.surcharge')}</Table.Th>}
                <Table.Th ta="right">{t('invoices.total')}</Table.Th>
                <Table.Th>{t('invoices.status')}</Table.Th>
                <Table.Th w={48} />
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {(user.isPending || invoices.isLoading) &&
                [0, 1, 2].map((i) => (
                  <Table.Tr key={i}>
                    <Table.Td colSpan={hasSurcharge ? 9 : 8}>
                      <Skeleton h={20} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              {rows.map((invoice: Invoice) => (
                <Table.Tr
                  key={invoice.invoice_number}
                  onClick={() => navigate(invoicePath(invoice.invoice_number))}
                  style={{ cursor: 'pointer' }}
                >
                  <Table.Td fw={500}>
                    <Anchor
                      component={Link}
                      to={invoicePath(invoice.invoice_number)}
                      onClick={(event) => event.stopPropagation()}
                      inherit
                    >
                      {invoice.invoice_number}
                    </Anchor>
                  </Table.Td>
                  <Table.Td>{dateFormat.format(new Date(`${invoice.invoice_date}T00:00:00`))}</Table.Td>
                  <Table.Td>
                    <Text size="sm">{invoice.receiver_tax_name}</Text>
                    <Text size="xs" c="dimmed">
                      {[invoice.counterparty_name, invoice.receiver_tax_number].filter(Boolean).join(' · ')}
                    </Text>
                  </Table.Td>
                  <Table.Td ta="right">{formatCents(invoice.base_amount_cents)}</Table.Td>
                  <Table.Td ta="right">{formatCents(invoice.vat_amount_cents)}</Table.Td>
                  {hasSurcharge && (
                    <Table.Td ta="right">{formatCents(invoice.equivalence_surcharge_amount_cents)}</Table.Td>
                  )}
                  <Table.Td ta="right" fw={500}>
                    {formatCents(invoice.total_amount_cents)}
                  </Table.Td>
                  <Table.Td>
                    {invoice.paid_on ? (
                      <Stack gap={0} align="flex-start">
                        <Badge color="green" variant="light">
                          {t('invoices.paid')}
                        </Badge>
                        <Text size="xs" c="dimmed">
                          {dateFormat.format(new Date(`${invoice.paid_on}T00:00:00`))}
                        </Text>
                      </Stack>
                    ) : (
                      <Badge color="orange" variant="light">
                        {t('invoices.unpaid')}
                      </Badge>
                    )}
                  </Table.Td>
                  <Table.Td>
                    <Tooltip label={t('invoices.download')}>
                      <ActionIcon
                        variant="subtle"
                        aria-label={`${t('invoices.download')} ${invoice.invoice_number}`}
                        onClick={(event) => {
                          // the row opens the invoice
                          event.stopPropagation();
                          downloadInvoicePdf(invoice.invoice_number, t);
                        }}
                      >
                        <IconDownload size={18} />
                      </ActionIcon>
                    </Tooltip>
                  </Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
            {rows.length > 0 && (
              <Table.Tfoot>
                <Table.Tr fw={600}>
                  <Table.Td colSpan={3}>{t('invoices.periodTotal', { count: rows.length })}</Table.Td>
                  <Table.Td ta="right">{formatCents(totals.base)}</Table.Td>
                  <Table.Td ta="right">{formatCents(totals.vat)}</Table.Td>
                  {hasSurcharge && <Table.Td ta="right">{formatCents(totals.surcharge)}</Table.Td>}
                  <Table.Td ta="right">{formatCents(totals.total)}</Table.Td>
                  <Table.Td colSpan={2} />
                </Table.Tr>
              </Table.Tfoot>
            )}
          </Table>
        </Table.ScrollContainer>

        {invoices.isSuccess && rows.length === 0 && (
          <Center py={48}>
            <Stack align="center" gap={4}>
              <IconFileOff size={32} color="var(--mantine-color-gray-5)" />
              <Text fw={500}>{emptyMessage}</Text>
              <Text size="sm" c="dimmed">
                {emptyHint}
              </Text>
            </Stack>
          </Center>
        )}
      </Paper>
    </>
  );
}
