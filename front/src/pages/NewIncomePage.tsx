import {
  ActionIcon,
  Alert,
  Anchor,
  Button,
  Divider,
  Group,
  NumberInput,
  Paper,
  SegmentedControl,
  SimpleGrid,
  Stack,
  Text,
  TextInput,
  Title,
  Tooltip,
} from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconArrowLeft, IconInfoCircle, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { recordSales, type RecordSalesInput } from '../api/invoices';
import { queryKeys, useUser } from '../api/queries';
import { EmittedInvoiceForm } from '../components/EmittedInvoiceForm';
import { TotalRow } from '../components/InvoiceLinesEditor';
import { MissingTaxDataAlert } from '../components/MissingTaxDataAlert';
import { PageHeader } from '../components/PageHeader';
import { computeTotals } from '../lib/invoiceTotals';
import { eurosToCents } from '../lib/money';
import { toIsoDate } from '../lib/periods';

export function NewIncomePage() {
  const { t } = useTranslation();
  const user = useUser();
  const [withInvoice, setWithInvoice] = useState(true);

  return (
    <>
      <Anchor component={Link} to="/incomes" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('newIncome.back')}
        </Group>
      </Anchor>
      <PageHeader title={t('newIncome.title')} />

      {user.isSuccess && !user.data.tax_data && <MissingTaxDataAlert />}
      {user.isSuccess && user.data.tax_data && (
        <>
          <SegmentedControl
            mb="lg"
            value={withInvoice ? 'invoice' : 'sales'}
            onChange={(value) => setWithInvoice(value === 'invoice')}
            data={[
              { value: 'invoice', label: t('newIncome.invoice') },
              { value: 'sales', label: t('newIncome.sales') },
            ]}
          />
          {withInvoice ? <EmittedInvoiceForm /> : <SalesForm />}
        </>
      )}
    </>
  );
}

interface SalesLineValues {
  key: number;
  base: number | string;
  vatPercent: number | string;
}

interface SalesValues {
  date: Date | null;
  concept: string;
  lines: SalesLineValues[];
}

let nextLineKey = 1;
const emptySalesLine = (): SalesLineValues => ({ key: nextLineKey++, base: '', vatPercent: 21 });

const toNumber = (value: number | string) => (value === '' ? NaN : Number(value));

const toRecordSalesInput = (values: SalesValues): RecordSalesInput => ({
  date: toIsoDate(values.date as Date),
  concept: values.concept.trim(),
  lines: values.lines.map((line) => ({
    amount: eurosToCents(toNumber(line.base)),
    vat_percent: toNumber(line.vatPercent),
  })),
});

/** A day's or an event's sales nobody asked an invoice for: a simplified invoice, with a total per VAT rate. */
function SalesForm() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const form = useForm<SalesValues>({
    initialValues: { date: new Date(), concept: '', lines: [emptySalesLine()] },
    validate: {
      date: (value) => (value ? null : t('common.required')),
      concept: (value) => (value.trim() ? null : t('common.required')),
      lines: {
        base: (value) => (eurosToCents(toNumber(value)) > 0 ? null : t('invoiceLines.mustBePositive')),
        // 0 % is valid: VAT exempt sales
        vatPercent: (value) => {
          const n = toNumber(value);
          return n >= 0 && n <= 100 ? null : t('invoiceLines.vatRange');
        },
      },
    },
  });
  const totals = computeTotals(
    form.values.lines.map((line) => ({
      quantity: 1,
      unitCents: eurosToCents(toNumber(line.base)),
      vatPercent: toNumber(line.vatPercent),
      surchargePercent: 0,
    })),
  );
  const mutation = useMutation({
    mutationFn: recordSales,
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: queryKeys.allInvoices }),
        queryClient.invalidateQueries({ queryKey: queryKeys.incomes }),
      ]);
      notifications.show({ color: 'green', message: t('newIncome.salesRecorded') });
      navigate('/incomes');
    },
  });

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(toRecordSalesInput(values)))} noValidate>
      <Stack maw={720}>
        <Alert variant="light" icon={<IconInfoCircle size={18} />}>
          {t('newIncome.salesHint')}
        </Alert>
        {mutation.isError && <Alert color="red">{t('newIncome.failed', { message: mutation.error.message })}</Alert>}
        <Paper withBorder radius="md" p="lg">
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput
              label={t('newIncome.concept')}
              placeholder={t('newIncome.conceptPlaceholder')}
              withAsterisk
              {...form.getInputProps('concept')}
            />
            <DateInput
              label={t('newIncome.date')}
              withAsterisk
              valueFormat="DD/MM/YYYY"
              {...form.getInputProps('date')}
            />
          </SimpleGrid>
        </Paper>

        <Paper withBorder radius="md" p="lg">
          <Title order={4}>{t('newIncome.salesLines')}</Title>
          <Text size="sm" c="dimmed" mb="md">
            {t('newIncome.salesLinesHint')}
          </Text>
          <Stack gap="sm">
            {form.values.lines.map((line, index) => (
              <Group key={line.key} align="flex-start" gap="sm" wrap="nowrap">
                <NumberInput
                  label={index === 0 ? t('newIncome.base') : undefined}
                  aria-label={t('newIncome.base')}
                  style={{ flex: 1 }}
                  min={0}
                  decimalScale={2}
                  suffix=" €"
                  {...form.getInputProps(`lines.${index}.base`)}
                />
                <NumberInput
                  label={index === 0 ? t('invoiceLines.vatPercent') : undefined}
                  aria-label={t('invoiceLines.vatPercent')}
                  w={90}
                  min={0}
                  max={100}
                  decimalScale={2}
                  {...form.getInputProps(`lines.${index}.vatPercent`)}
                />
                <Tooltip label={t('invoiceLines.removeLine')}>
                  <ActionIcon
                    variant="subtle"
                    color="gray"
                    mt={index === 0 ? 28 : 4}
                    aria-label={t('invoiceLines.removeLine')}
                    disabled={form.values.lines.length === 1}
                    onClick={() => form.removeListItem('lines', index)}
                  >
                    <IconTrash size={16} />
                  </ActionIcon>
                </Tooltip>
              </Group>
            ))}
          </Stack>
          <Button
            variant="subtle"
            leftSection={<IconPlus size={16} />}
            mt="sm"
            onClick={() => form.insertListItem('lines', emptySalesLine())}
          >
            {t('newIncome.addRate')}
          </Button>

          <Divider my="md" />
          <Stack gap={4} align="flex-end">
            <TotalRow label={t('invoiceLines.base')} cents={totals.baseCents} />
            <TotalRow label={t('invoiceLines.vat')} cents={totals.vatCents} />
            <TotalRow label={t('invoiceLines.total')} cents={totals.totalCents} strong />
          </Stack>
        </Paper>

        <Group justify="flex-end">
          <Button component={Link} to="/incomes" variant="default">
            {t('common.cancel')}
          </Button>
          <Button type="submit" loading={mutation.isPending}>
            {t('newIncome.recordSales')}
          </Button>
        </Group>
      </Stack>
    </form>
  );
}
