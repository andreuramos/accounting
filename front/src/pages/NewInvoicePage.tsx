import { Alert, Anchor, Button, Group, Paper, SimpleGrid, Stack, TextInput, Title } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconArrowLeft } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import type { Language } from '../api/account';
import type { Business } from '../api/businesses';
import { emitInvoice, type EmitInvoiceInput } from '../api/invoices';
import { queryKeys, useBusinesses, useUser } from '../api/queries';
import { CustomerLanguageSelect } from '../components/CustomerLanguageSelect';
import {
  emptyLine,
  InvoiceLinesEditor,
  type InvoiceLinesValues,
  invoiceLinesValidation,
  toLineInputs,
} from '../components/InvoiceLinesEditor';
import { MissingTaxDataAlert } from '../components/MissingTaxDataAlert';
import { PageHeader } from '../components/PageHeader';
import { ExistingBusinessAlert, findByTaxNumber, SavedBusinessSelect } from '../components/SavedBusinessSelect';
import { toIsoDate } from '../lib/periods';

const noBusinesses: Business[] = [];

interface FormValues extends InvoiceLinesValues {
  customerName: string;
  customerTaxName: string;
  customerTaxNumber: string;
  customerAddress: string;
  customerZipCode: string;
  customerLanguage: Language | null;
  date: Date | null;
}

export function toEmitInvoiceInput(values: FormValues): EmitInvoiceInput {
  return {
    customer_name: values.customerName.trim(),
    customer_tax_name: values.customerTaxName.trim(),
    customer_tax_number: values.customerTaxNumber.trim(),
    customer_tax_address: values.customerAddress.trim(),
    customer_tax_zip_code: values.customerZipCode.trim(),
    customer_language: values.customerLanguage,
    date: toIsoDate(values.date as Date),
    lines: toLineInputs(values),
  };
}

export function NewInvoicePage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const user = useUser();
  const businesses = useBusinesses().data ?? noBusinesses;

  const required = (value: string) => (value.trim() ? null : t('common.required'));
  const form = useForm<FormValues>({
    initialValues: {
      customerName: '',
      customerTaxName: '',
      customerTaxNumber: '',
      customerAddress: '',
      customerZipCode: '',
      customerLanguage: null,
      date: new Date(),
      equivalenceSurcharge: false,
      lines: [emptyLine()],
    },
    validate: {
      customerName: required,
      customerTaxName: required,
      customerTaxNumber: required,
      customerAddress: required,
      customerZipCode: required,
      date: (value) => (value ? null : t('common.required')),
      lines: invoiceLinesValidation(t),
    },
  });

  const mutation = useMutation({
    mutationFn: emitInvoice,
    onSuccess: async ({ invoice_number }) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: queryKeys.allInvoices }),
        // a new customer is saved with its first invoice
        queryClient.invalidateQueries({ queryKey: queryKeys.businesses }),
      ]);
      notifications.show({ color: 'green', message: t('newInvoice.emitted', { number: invoice_number }) });
      navigate('/invoices');
    },
  });

  if (user.isSuccess && !user.data.tax_data) {
    return (
      <>
        <PageHeader title={t('newInvoice.title')} />
        <MissingTaxDataAlert />
      </>
    );
  }
  if (!user.isSuccess) return null;

  const existingBusiness = findByTaxNumber(businesses, form.values.customerTaxNumber);
  const fillCustomer = (business: Business) =>
    form.setValues({
      customerName: business.name,
      customerTaxName: business.tax_name,
      customerTaxNumber: business.tax_number,
      customerAddress: business.tax_address,
      customerZipCode: business.tax_zip_code,
    });

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(toEmitInvoiceInput(values)))} noValidate>
      <Anchor component={Link} to="/invoices" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('newInvoice.back')}
        </Group>
      </Anchor>
      <PageHeader title={t('newInvoice.title')} />

      <Stack gap="lg" maw={960}>
        {mutation.isError && (
          <Alert color="red">{t('newInvoice.failed', { message: mutation.error.message })}</Alert>
        )}

        <Paper withBorder radius="md" p="lg">
          <Group justify="space-between" align="flex-end" mb="md">
            <Title order={4}>{t('newInvoice.customer')}</Title>
            <SavedBusinessSelect businesses={businesses} onPick={fillCustomer} />
          </Group>
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label={t('newInvoice.customerName')} withAsterisk {...form.getInputProps('customerName')} />
            <TextInput label={t('newInvoice.customerTaxName')} withAsterisk {...form.getInputProps('customerTaxName')} />
            <TextInput label={t('newInvoice.customerTaxNumber')} withAsterisk {...form.getInputProps('customerTaxNumber')} />
            <DateInput
              label={t('newInvoice.date')}
              withAsterisk
              valueFormat="DD/MM/YYYY"
              {...form.getInputProps('date')}
            />
            <TextInput label={t('newInvoice.customerAddress')} withAsterisk {...form.getInputProps('customerAddress')} />
            <TextInput label={t('newInvoice.customerZipCode')} withAsterisk {...form.getInputProps('customerZipCode')} />
            {!existingBusiness && (
              <CustomerLanguageSelect
                value={form.values.customerLanguage}
                onChange={(language) => form.setFieldValue('customerLanguage', language)}
              />
            )}
          </SimpleGrid>
          {existingBusiness && <ExistingBusinessAlert business={existingBusiness} />}
        </Paper>

        <InvoiceLinesEditor form={form} withSurchargeSwitch />

        <Group justify="flex-end">
          <Button component={Link} to="/invoices" variant="default">
            {t('common.cancel')}
          </Button>
          <Button type="submit" loading={mutation.isPending}>
            {t('newInvoice.submit')}
          </Button>
        </Group>
      </Stack>
    </form>
  );
}
