import { Anchor, Button, Group, Paper, SimpleGrid, Skeleton, Stack, Table, Text, Title } from '@mantine/core';
import { IconArrowLeft, IconDownload } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { ApiError } from '../api/client';
import { useInvoice } from '../api/queries';
import { InvoicePayment } from '../components/InvoicePayment';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { downloadInvoicePdf } from '../lib/downloadInvoicePdf';
import { formatCents } from '../lib/money';

interface PartyProps {
  label: string;
  taxName: string;
  taxNumber: string;
  address: string;
  /** business name, shown when it differs from the tax name */
  name?: string;
}

function Party({ label, name, taxName, taxNumber, address }: PartyProps) {
  return (
    <Stack gap={2}>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
        {label}
      </Text>
      <Text fw={500}>{taxName}</Text>
      {name && name !== taxName && <Text size="sm">{name}</Text>}
      <Text size="sm" c="dimmed">
        {taxNumber}
      </Text>
      <Text size="sm" c="dimmed">
        {address}
      </Text>
    </Stack>
  );
}

export function InvoicePage() {
  const { t, i18n } = useTranslation();
  const invoiceNumber = useParams<{ number: string }>().number ?? '';
  const invoice = useInvoice(invoiceNumber);
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long' });
  const percentFormat = new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 2 });
  const notFound = invoice.error instanceof ApiError && invoice.error.status === 404;
  const hasSurcharge = (invoice.data?.equivalence_surcharge_amount_cents ?? 0) > 0;

  return (
    <>
      <Anchor component={Link} to="/invoices" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('invoice.back')}
        </Group>
      </Anchor>
      <PageHeader
        title={t('invoice.title', { number: invoiceNumber })}
        subtitle={invoice.data && dateFormat.format(new Date(`${invoice.data.invoice_date}T00:00:00`))}
        actions={
          invoice.data && (
            <Button
              variant="light"
              leftSection={<IconDownload size={16} />}
              onClick={() => downloadInvoicePdf(invoiceNumber, t)}
            >
              {t('invoice.download')}
            </Button>
          )
        }
      />

      {notFound && <Text>{t('invoice.notFound', { number: invoiceNumber })}</Text>}
      {invoice.isError && !notFound && <QueryError error={invoice.error} onRetry={() => invoice.refetch()} />}
      {invoice.isPending && <Skeleton h={240} radius="md" />}

      {invoice.data && (
        <Stack gap="lg" maw={960}>
          <InvoicePayment invoice={invoice.data} />
          <Paper withBorder radius="md" p="lg">
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
              <Party
                label={t('invoice.customer')}
                name={invoice.data.counterparty_name}
                taxName={invoice.data.receiver_tax_name}
                taxNumber={invoice.data.receiver_tax_number}
                address={invoice.data.receiver_tax_address}
              />
              <Party
                label={t('invoice.issuer')}
                taxName={invoice.data.emitter_tax_name}
                taxNumber={invoice.data.emitter_tax_number}
                address={invoice.data.emitter_tax_address}
              />
            </SimpleGrid>
          </Paper>

          <Paper withBorder radius="md">
            <Title order={4} p="lg" pb={0}>
              {t('invoice.lines')}
            </Title>
            <Table.ScrollContainer minWidth={640}>
              <Table verticalSpacing="sm">
                <Table.Thead>
                  <Table.Tr>
                    <Table.Th>{t('invoice.concept')}</Table.Th>
                    <Table.Th ta="right">{t('invoice.quantity')}</Table.Th>
                    <Table.Th ta="right">{t('invoice.unitPrice')}</Table.Th>
                    <Table.Th ta="right">{t('invoice.base')}</Table.Th>
                    <Table.Th ta="right">{t('invoice.vat')}</Table.Th>
                    {hasSurcharge && <Table.Th ta="right">{t('invoice.surcharge')}</Table.Th>}
                    <Table.Th ta="right">{t('invoice.total')}</Table.Th>
                  </Table.Tr>
                </Table.Thead>
                <Table.Tbody>
                  {invoice.data.lines.map((line, index) => (
                    <Table.Tr key={index}>
                      <Table.Td>{line.concept}</Table.Td>
                      <Table.Td ta="right">{line.quantity}</Table.Td>
                      <Table.Td ta="right">{formatCents(line.unit_price_cents)}</Table.Td>
                      <Table.Td ta="right">{formatCents(line.base_amount_cents)}</Table.Td>
                      <Table.Td ta="right">
                        <Text size="sm">{formatCents(line.vat_amount_cents)}</Text>
                        <Text size="xs" c="dimmed">
                          {percentFormat.format(line.vat_percent)}%
                        </Text>
                      </Table.Td>
                      {hasSurcharge && (
                        <Table.Td ta="right">
                          <Text size="sm">{formatCents(line.equivalence_surcharge_amount_cents)}</Text>
                          <Text size="xs" c="dimmed">
                            {percentFormat.format(line.equivalence_surcharge_percent)}%
                          </Text>
                        </Table.Td>
                      )}
                      <Table.Td ta="right">{formatCents(line.total_amount_cents)}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
                <Table.Tfoot>
                  {(
                    [
                      [t('invoice.base'), invoice.data.base_amount_cents],
                      [t('invoice.vat'), invoice.data.vat_amount_cents],
                      ...(hasSurcharge
                        ? [[t('invoice.surchargeTotal'), invoice.data.equivalence_surcharge_amount_cents]]
                        : []),
                      [t('invoice.total'), invoice.data.total_amount_cents],
                    ] as [string, number][]
                  ).map(([label, cents], index, all) => (
                    <Table.Tr key={label} fw={index === all.length - 1 ? 700 : 500}>
                      <Table.Td colSpan={hasSurcharge ? 6 : 5} ta="right">
                        {label}
                      </Table.Td>
                      <Table.Td ta="right">{formatCents(cents)}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tfoot>
              </Table>
            </Table.ScrollContainer>
          </Paper>
        </Stack>
      )}
    </>
  );
}
