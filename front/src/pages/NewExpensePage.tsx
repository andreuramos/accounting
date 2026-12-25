import {
  Alert,
  Anchor,
  Button,
  Group,
  NumberInput,
  Paper,
  SegmentedControl,
  SimpleGrid,
  Stack,
  TextInput,
} from '@mantine/core';
import { DateInput } from '@mantine/dates';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconArrowLeft, IconInfoCircle } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { createExpense, type ExpenseCategory, type ExpenseInput } from '../api/expenses';
import { queryKeys } from '../api/queries';
import { DeductibilityFields, type DeductibilityValues, toDeductibility } from '../components/DeductibilityFields';
import { ExpenseCategorySelect } from '../components/ExpenseCategorySelect';
import { NewExpenseFilesInput, useFinishNewExpense } from '../components/NewExpenseFiles';
import { PageHeader } from '../components/PageHeader';
import { ReceivedInvoiceForm } from '../components/ReceivedInvoiceForm';
import { eurosToCents } from '../lib/money';
import { toIsoDate } from '../lib/periods';

interface FormValues extends DeductibilityValues {
  description: string;
  amount: number | string;
  date: Date | null;
  category: ExpenseCategory | null;
}

const toCents = (euros: number | string) => (euros === '' ? NaN : eurosToCents(Number(euros)));

const toExpenseInput = (values: FormValues): ExpenseInput => ({
  description: values.description.trim(),
  amount: toCents(values.amount),
  date: toIsoDate(values.date as Date),
  category: values.category as ExpenseCategory,
  ...toDeductibility(values),
});

export function NewExpensePage() {
  const { t } = useTranslation();
  const [withInvoice, setWithInvoice] = useState(true);

  return (
    <>
      <Anchor component={Link} to="/expenses" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('newExpense.back')}
        </Group>
      </Anchor>
      <PageHeader title={t('newExpense.title')} />

      <SegmentedControl
        mb="lg"
        value={withInvoice ? 'withInvoice' : 'withoutInvoice'}
        onChange={(value) => setWithInvoice(value === 'withInvoice')}
        data={[
          { value: 'withoutInvoice', label: t('newExpense.withoutInvoice') },
          { value: 'withInvoice', label: t('newExpense.withInvoice') },
        ]}
      />
      {withInvoice ? <ReceivedInvoiceForm /> : <ExpenseWithoutInvoiceForm />}
    </>
  );
}

function ExpenseWithoutInvoiceForm() {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const [files, setFiles] = useState<File[]>([]);
  const finish = useFinishNewExpense();
  const form = useForm<FormValues>({
    initialValues: {
      description: '',
      amount: '',
      date: new Date(),
      category: null,
      deductible: false,
      nonDeductibleReason: '',
    },
    validate: {
      description: (value) => (value.trim() ? null : t('common.required')),
      amount: (value) => (toCents(value) > 0 ? null : t('newExpense.mustBePositive')),
      date: (value) => (value ? null : t('common.required')),
      category: (value) => (value ? null : t('common.required')),
    },
  });
  const mutation = useMutation({
    mutationFn: createExpense,
    onSuccess: async ({ id }) => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.expenses });
      notifications.show({ color: 'green', message: t('newExpense.saved') });
      await finish(id, files);
    },
  });

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(toExpenseInput(values)))} noValidate>
      <Stack maw={720}>
        <Alert variant="light" icon={<IconInfoCircle size={18} />}>
          {t('newExpense.withoutInvoiceHint')}
        </Alert>
        {mutation.isError && <Alert color="red">{t('newExpense.failed', { message: mutation.error.message })}</Alert>}
        <Paper withBorder radius="md" p="lg">
          <Stack>
            <TextInput label={t('newExpense.concept')} withAsterisk {...form.getInputProps('description')} />
            <ExpenseCategorySelect
              withAsterisk
              value={form.values.category}
              onChange={(category) => form.setFieldValue('category', category)}
              error={form.errors.category}
            />
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
              <NumberInput
                label={t('newExpense.amount')}
                withAsterisk
                min={0}
                decimalScale={2}
                suffix=" €"
                {...form.getInputProps('amount')}
              />
              <DateInput
                label={t('newExpense.date')}
                withAsterisk
                valueFormat="DD/MM/YYYY"
                {...form.getInputProps('date')}
              />
            </SimpleGrid>
            <DeductibilityFields
              value={form.values}
              onChange={({ deductible, nonDeductibleReason }) => form.setValues({ deductible, nonDeductibleReason })}
            />
            <NewExpenseFilesInput value={files} onChange={setFiles} />
          </Stack>
        </Paper>
        <Group justify="flex-end">
          <Button component={Link} to="/expenses" variant="default">
            {t('common.cancel')}
          </Button>
          <Button type="submit" loading={mutation.isPending}>
            {t('newExpense.save')}
          </Button>
        </Group>
      </Stack>
    </form>
  );
}
