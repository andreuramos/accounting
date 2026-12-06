import { Alert, Badge, Button, Group, Paper, Popover, Stack, Text } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconCheck } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { type InvoiceDetail, updateInvoicePayment } from '../api/invoices';
import { queryKeys } from '../api/queries';
import { toIsoDate } from '../lib/periods';

const toDate = (isoDate: string) => new Date(`${isoDate}T00:00:00`);

export function InvoicePayment({ invoice }: { invoice: InvoiceDetail }) {
  const { t, i18n } = useTranslation();
  const queryClient = useQueryClient();
  const invoiceDate = toDate(invoice.invoice_date);
  const [pickingDate, setPickingDate] = useState(false);
  const [paidOn, setPaidOn] = useState<Date | null>(null);
  const dateFormat = new Intl.DateTimeFormat(i18n.language, { dateStyle: 'long' });

  const mutation = useMutation({
    mutationFn: (date: string | null) => updateInvoicePayment(invoice.invoice_number, date),
    onSuccess: async (updated) => {
      queryClient.setQueryData(queryKeys.invoice(invoice.invoice_number), updated);
      setPickingDate(false);
      notifications.show({
        color: 'green',
        message: t(updated.paid_on ? 'invoice.markedPaid' : 'invoice.markedUnpaid', {
          number: invoice.invoice_number,
        }),
      });
      await queryClient.invalidateQueries({ queryKey: queryKeys.invoiceLists });
    },
  });

  const error = mutation.isError && (
    <Alert color="red" mt="md">
      {t('invoice.paymentFailed', { message: mutation.error.message })}
    </Alert>
  );

  const openDatePicker = () => {
    const today = new Date();
    setPaidOn(today < invoiceDate ? invoiceDate : today);
    mutation.reset();
    setPickingDate(true);
  };

  return (
    <Paper withBorder radius="md" p="lg">
      <Group justify="space-between">
        <Stack gap={4}>
          <Text size="xs" c="dimmed" tt="uppercase" fw={600}>
            {t('invoice.payment')}
          </Text>
          {invoice.paid_on ? (
            <Badge color="green" variant="light" size="lg" leftSection={<IconCheck size={14} />}>
              {t('invoice.paidOn', { date: dateFormat.format(toDate(invoice.paid_on)) })}
            </Badge>
          ) : (
            <Badge color="orange" variant="light" size="lg">
              {t('invoice.unpaid')}
            </Badge>
          )}
        </Stack>

        {invoice.paid_on ? (
          <Button variant="default" onClick={() => mutation.mutate(null)} loading={mutation.isPending}>
            {t('invoice.markUnpaid')}
          </Button>
        ) : (
          <Popover opened={pickingDate} onChange={setPickingDate} position="bottom-end" trapFocus withArrow>
            <Popover.Target>
              <Button onClick={openDatePicker}>{t('invoice.markPaid')}</Button>
            </Popover.Target>
            <Popover.Dropdown>
              <Stack>
                <DateInput
                  label={t('invoice.paymentDate')}
                  valueFormat="DD/MM/YYYY"
                  minDate={invoiceDate}
                  value={paidOn}
                  onChange={setPaidOn}
                  popoverProps={{ withinPortal: false }}
                />
                {error}
                <Group justify="flex-end">
                  <Button variant="default" onClick={() => setPickingDate(false)}>
                    {t('common.cancel')}
                  </Button>
                  <Button
                    onClick={() => paidOn && mutation.mutate(toIsoDate(paidOn))}
                    disabled={!paidOn}
                    loading={mutation.isPending}
                  >
                    {t('invoice.markPaid')}
                  </Button>
                </Group>
              </Stack>
            </Popover.Dropdown>
          </Popover>
        )}
      </Group>

      {!pickingDate && error}
    </Paper>
  );
}
