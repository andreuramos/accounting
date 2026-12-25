import { Alert, Button, Group, Paper, SimpleGrid, Stack, TextInput, Title } from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import type { Business } from '../api/businesses';
import type { ExpenseCategory } from '../api/expenses';
import { receiveInvoice, type ReceiveInvoiceInput } from '../api/invoices';
import { queryKeys, useBusinesses, useUser } from '../api/queries';
import { toIsoDate } from '../lib/periods';
import { DeductibilityFields, type DeductibilityValues, toDeductibility } from './DeductibilityFields';
import { ExpenseCategorySelect } from './ExpenseCategorySelect';
import { NewExpenseFilesInput, useFinishNewExpense } from './NewExpenseFiles';
import {
  emptyLine,
  InvoiceLinesEditor,
  type InvoiceLinesValues,
  invoiceLinesValidation,
  toLineInputs,
} from './InvoiceLinesEditor';
import { MissingTaxDataAlert } from './MissingTaxDataAlert';
import { ExistingBusinessAlert, findByTaxNumber, SavedBusinessSelect } from './SavedBusinessSelect';

const noBusinesses: Business[] = [];

interface FormValues extends InvoiceLinesValues, DeductibilityValues {
  supplierName: string;
  supplierTaxName: string;
  supplierTaxNumber: string;
  supplierAddress: string;
  supplierZipCode: string;
  invoiceNumber: string;
  date: Date | null;
  paidOn: Date | null;
  concept: string;
  category: ExpenseCategory | null;
}

const toReceiveInvoiceInput = (values: FormValues): ReceiveInvoiceInput => ({
  provider_name: values.supplierName.trim(),
  provider_tax_name: values.supplierTaxName.trim(),
  provider_tax_number: values.supplierTaxNumber.trim(),
  provider_tax_address: values.supplierAddress.trim(),
  provider_tax_zip_code: values.supplierZipCode.trim(),
  invoice_number: values.invoiceNumber.trim(),
  date: toIsoDate(values.date as Date),
  paid_on: values.paidOn ? toIsoDate(values.paidOn) : null,
  lines: toLineInputs(values),
  category: values.category as ExpenseCategory,
  concept: values.concept.trim(),
  ...toDeductibility(values),
});

/** A received invoice, saved with its expense. */
export function ReceivedInvoiceForm() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [files, setFiles] = useState<File[]>([]);
  const finish = useFinishNewExpense();
  const user = useUser();
  const businesses = useBusinesses().data ?? noBusinesses;

  const required = (value: string) => (value.trim() ? null : t('common.required'));
  const form = useForm<FormValues>({
    initialValues: {
      supplierName: '',
      supplierTaxName: '',
      supplierTaxNumber: '',
      supplierAddress: '',
      supplierZipCode: '',
      invoiceNumber: '',
      date: new Date(),
      paidOn: null,
      concept: '',
      category: null,
      deductible: true,
      nonDeductibleReason: '',
      // suppliers charge it only to retailers under that regime
      equivalenceSurcharge: false,
      lines: [emptyLine()],
    },
    validate: {
      supplierName: required,
      supplierTaxName: required,
      supplierTaxNumber: required,
      supplierAddress: required,
      supplierZipCode: required,
      invoiceNumber: required,
      concept: required,
      date: (value) => (value ? null : t('common.required')),
      category: (value) => (value ? null : t('common.required')),
      lines: invoiceLinesValidation(t),
    },
  });

  const mutation = useMutation({
    mutationFn: receiveInvoice,
    onSuccess: async ({ expense_id }, invoice) => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: queryKeys.expenses }),
        queryClient.invalidateQueries({ queryKey: queryKeys.allInvoices }),
        // a new supplier is saved with its first invoice
        queryClient.invalidateQueries({ queryKey: queryKeys.businesses }),
      ]);
      notifications.show({
        color: 'green',
        message: t('receivedInvoice.saved', { number: invoice.invoice_number, supplier: invoice.provider_name }),
      });
      await finish(expense_id, files);
    },
  });

  if (user.isSuccess && !user.data.tax_data) {
    return <MissingTaxDataAlert message={t('receivedInvoice.missingTaxData')} />;
  }
  if (!user.isSuccess) return null;

  const existingBusiness = findByTaxNumber(businesses, form.values.supplierTaxNumber);
  const fillSupplier = (business: Business) =>
    form.setValues({
      supplierName: business.name,
      supplierTaxName: business.tax_name,
      supplierTaxNumber: business.tax_number,
      supplierAddress: business.tax_address,
      supplierZipCode: business.tax_zip_code,
    });

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(toReceiveInvoiceInput(values)))} noValidate>
      <Stack gap="lg" maw={960}>
        {mutation.isError && (
          <Alert color="red">{t('receivedInvoice.failed', { message: mutation.error.message })}</Alert>
        )}

        <Paper withBorder radius="md" p="lg">
          <Group justify="space-between" align="flex-end" mb="md">
            <Title order={4}>{t('receivedInvoice.supplier')}</Title>
            <SavedBusinessSelect businesses={businesses} onPick={fillSupplier} />
          </Group>
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label={t('receivedInvoice.supplierName')} withAsterisk {...form.getInputProps('supplierName')} />
            <TextInput
              label={t('receivedInvoice.supplierTaxName')}
              withAsterisk
              {...form.getInputProps('supplierTaxName')}
            />
            <TextInput
              label={t('receivedInvoice.supplierTaxNumber')}
              withAsterisk
              {...form.getInputProps('supplierTaxNumber')}
            />
            <TextInput
              label={t('receivedInvoice.supplierAddress')}
              withAsterisk
              {...form.getInputProps('supplierAddress')}
            />
            <TextInput
              label={t('receivedInvoice.supplierZipCode')}
              withAsterisk
              {...form.getInputProps('supplierZipCode')}
            />
          </SimpleGrid>
          {existingBusiness && <ExistingBusinessAlert business={existingBusiness} />}
        </Paper>

        <Paper withBorder radius="md" p="lg">
          <Title order={4} mb="md">
            {t('receivedInvoice.invoice')}
          </Title>
          <TextInput
            mb="md"
            label={t('receivedInvoice.concept')}
            description={t('receivedInvoice.conceptHint')}
            withAsterisk
            {...form.getInputProps('concept')}
          />
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label={t('receivedInvoice.number')} withAsterisk {...form.getInputProps('invoiceNumber')} />
            <DateInput
              label={t('receivedInvoice.date')}
              withAsterisk
              valueFormat="DD/MM/YYYY"
              {...form.getInputProps('date')}
            />
            <DateInput
              label={t('receivedInvoice.paidOn')}
              description={t('receivedInvoice.paidOnHint')}
              valueFormat="DD/MM/YYYY"
              clearable
              {...form.getInputProps('paidOn')}
            />
            <ExpenseCategorySelect
              description={t('receivedInvoice.categoryHint')}
              withAsterisk
              value={form.values.category}
              onChange={(category) => form.setFieldValue('category', category)}
              error={form.errors.category}
            />
          </SimpleGrid>
          <Stack mt="md">
            <DeductibilityFields
              value={form.values}
              onChange={({ deductible, nonDeductibleReason }) => form.setValues({ deductible, nonDeductibleReason })}
            />
          </Stack>
        </Paper>

        <InvoiceLinesEditor form={form} />

        <Paper withBorder radius="md" p="lg">
          <NewExpenseFilesInput value={files} onChange={setFiles} />
        </Paper>

        <Group justify="flex-end">
          <Button component={Link} to="/expenses" variant="default">
            {t('common.cancel')}
          </Button>
          <Button type="submit" loading={mutation.isPending}>
            {t('receivedInvoice.submit')}
          </Button>
        </Group>
      </Stack>
    </form>
  );
}
