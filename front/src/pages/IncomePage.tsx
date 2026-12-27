import { Anchor, Badge, Group, Paper, SimpleGrid, Skeleton, Stack, Text } from '@mantine/core';
import { IconArrowLeft } from '@tabler/icons-react';
import type { ReactNode } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { ApiError } from '../api/client';
import { useIncome } from '../api/queries';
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

/** An income by its id: how sales without an invoice to a customer, which have no number, are opened. */
export function IncomePage() {
  const { t, i18n } = useTranslation();
  const id = useParams<{ id: string }>().id ?? '';
  const income = useIncome(id);
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long' });
  const formatDate = (date: string) => dateFormat.format(new Date(`${date}T00:00:00`));
  const notFound = income.error instanceof ApiError && income.error.status === 404;
  const invoice = income.data?.invoice ?? null;

  return (
    <>
      <Anchor component={Link} to="/incomes" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('income.back')}
        </Group>
      </Anchor>
      <PageHeader
        title={income.data?.description ?? t('income.title')}
        subtitle={income.data && formatDate(income.data.date)}
      />

      {notFound && <Text>{t('income.notFound')}</Text>}
      {income.isError && !notFound && <QueryError error={income.error} onRetry={() => income.refetch()} />}
      {income.isPending && <Skeleton h={240} radius="md" />}

      {income.data && (
        <Stack gap="lg" maw={960}>
          <Paper withBorder radius="md" p="lg">
            <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="lg">
              <Field label={t('income.kind')}>
                {invoice?.kind === 'full' ? (
                  <Anchor component={Link} to={`/invoices/${encodeURIComponent(invoice.invoice_number)}`} fw={500}>
                    {t('income.invoiceNumber', { number: invoice.invoice_number })}
                  </Anchor>
                ) : (
                  <Text fw={500}>{t(invoice ? 'income.sales' : 'income.noInvoice')}</Text>
                )}
              </Field>
              <Field label={t('income.amount')}>
                <Text fw={500}>{formatCents(income.data.amount_cents)}</Text>
              </Field>
              {invoice && (
                <Field label={t('incomes.status')}>
                  {invoice.paid_on ? (
                    <Text>{t('income.paidOn', { date: formatDate(invoice.paid_on) })}</Text>
                  ) : (
                    <Badge color="orange" variant="light">
                      {t('incomes.unpaid')}
                    </Badge>
                  )}
                </Field>
              )}
            </SimpleGrid>
          </Paper>

          {invoice && <InvoiceLinesTable invoice={invoice} />}
        </Stack>
      )}
    </>
  );
}
