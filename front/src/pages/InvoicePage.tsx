import { Anchor, Button, Group, Paper, SimpleGrid, Skeleton, Stack, Text } from '@mantine/core';
import { IconArrowLeft, IconDownload } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { ApiError } from '../api/client';
import { useInvoice } from '../api/queries';
import { InvoiceLinesTable } from '../components/InvoiceLinesTable';
import { InvoicePayment } from '../components/InvoicePayment';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { downloadInvoicePdf } from '../lib/downloadInvoicePdf';

interface PartyProps {
  label: string;
  taxName: string;
  taxNumber: string;
  address: string;
  /** business name, shown when it differs from the tax name */
  name?: string;
  /** links the tax name to the business page */
  businessId?: number;
}

function Party({ label, name, taxName, taxNumber, address, businessId }: PartyProps) {
  return (
    <Stack gap={2}>
      <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
        {label}
      </Text>
      {businessId === undefined ? (
        <Text fw={500}>{taxName}</Text>
      ) : (
        <Anchor component={Link} to={`/businesses/${businessId}`} fw={500}>
          {taxName}
        </Anchor>
      )}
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
  const notFound = invoice.error instanceof ApiError && invoice.error.status === 404;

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
                businessId={invoice.data.counterparty_id}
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

          <InvoiceLinesTable invoice={invoice.data} />
        </Stack>
      )}
    </>
  );
}
