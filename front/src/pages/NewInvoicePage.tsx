import {
  ActionIcon,
  Alert,
  Anchor,
  Button,
  type ComboboxItem,
  Divider,
  Group,
  type OptionsFilter,
  NumberInput,
  Paper,
  Select,
  SimpleGrid,
  Stack,
  Switch,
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
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import type { Language } from '../api/account';
import { emitInvoice, type EmitInvoiceInput } from '../api/invoices';
import { queryKeys, useBusinesses, useUser } from '../api/queries';
import { CustomerLanguageSelect } from '../components/CustomerLanguageSelect';
import { MissingTaxDataAlert } from '../components/MissingTaxDataAlert';
import { PageHeader } from '../components/PageHeader';
import { allowedSurchargeRates, surchargeRateForNewVat, usualSurchargeRate } from '../lib/equivalenceSurcharge';
import { computeTotals, lineBaseCents } from '../lib/invoiceTotals';
import { eurosToCents, formatCents } from '../lib/money';
import { toIsoDate } from '../lib/periods';
import { matchesQuery } from '../lib/search';

interface LineValues {
  key: number;
  concept: string;
  quantity: number | string;
  unitPrice: number | string;
  vatPercent: number | string;
  /** one of the allowed rates, as the dropdown's value */
  surchargePercent: string;
}

interface FormValues {
  customerName: string;
  customerTaxName: string;
  customerTaxNumber: string;
  customerAddress: string;
  customerZipCode: string;
  customerLanguage: Language | null;
  date: Date | null;
  equivalenceSurcharge: boolean;
  lines: LineValues[];
}

const DEFAULT_VAT_PERCENT = 21;
let nextLineKey = 1;
const emptyLine = (equivalenceSurcharge: boolean): LineValues => ({
  key: nextLineKey++,
  concept: '',
  quantity: 1,
  unitPrice: '',
  vatPercent: DEFAULT_VAT_PERCENT,
  surchargePercent: String(equivalenceSurcharge ? usualSurchargeRate(DEFAULT_VAT_PERCENT) : 0),
});

const toNumber = (value: number | string) => (value === '' ? NaN : Number(value));
const lineSurchargePercent = (values: FormValues, line: LineValues) =>
  values.equivalenceSurcharge ? Number(line.surchargePercent) : 0;

/** Business option: searchable by business name, tax name and tax ID. */
type BusinessOption = ComboboxItem & { name: string; taxName: string; taxNumber: string };

const filterBusinesses: OptionsFilter = ({ options, search }) => {
  return (options as BusinessOption[]).filter((option) =>
    matchesQuery(search, [option.name, option.taxName, option.taxNumber]),
  );
};

export function toEmitInvoiceInput(values: FormValues): EmitInvoiceInput {
  return {
    customer_name: values.customerName.trim(),
    customer_tax_name: values.customerTaxName.trim(),
    customer_tax_number: values.customerTaxNumber.trim(),
    customer_tax_address: values.customerAddress.trim(),
    customer_tax_zip_code: values.customerZipCode.trim(),
    customer_language: values.customerLanguage,
    date: toIsoDate(values.date as Date),
    lines: values.lines.map((line) => ({
      concept: line.concept.trim(),
      quantity: toNumber(line.quantity),
      amount: eurosToCents(toNumber(line.unitPrice)),
      vat_percent: toNumber(line.vatPercent),
      equivalence_surcharge_percent: lineSurchargePercent(values, line),
    })),
  };
}

export function NewInvoicePage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const queryClient = useQueryClient();
  const user = useUser();
  const savedBusinesses = useBusinesses();
  const businesses = useMemo(
    () => [...(savedBusinesses.data ?? [])].sort((a, b) => a.tax_name.localeCompare(b.tax_name)),
    [savedBusinesses.data],
  );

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
      lines: [emptyLine(false)],
    },
    validate: {
      customerName: required,
      customerTaxName: required,
      customerTaxNumber: required,
      customerAddress: required,
      customerZipCode: required,
      date: (value) => (value ? null : t('common.required')),
      lines: {
        concept: required,
        quantity: (value) => {
          const n = toNumber(value);
          if (!(n > 0)) return t('newInvoice.mustBePositive');
          return Number.isInteger(n) ? null : t('newInvoice.wholeNumber');
        },
        unitPrice: (value) => (eurosToCents(toNumber(value)) > 0 ? null : t('newInvoice.mustBePositive')),
        // 0 % is valid: VAT exempt lines
        vatPercent: (value) => {
          const n = toNumber(value);
          return n >= 0 && n <= 100 ? null : t('newInvoice.vatRange');
        },
        surchargePercent: (_value, values, path) => {
          const line = values.lines[Number(path.split('.')[1])];
          return allowedSurchargeRates(toNumber(line.vatPercent)).includes(lineSurchargePercent(values, line))
            ? null
            : t('newInvoice.surchargeNotForVat');
        },
      },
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

  const draftLines = form.values.lines.map((line) => ({
    quantity: toNumber(line.quantity),
    unitCents: eurosToCents(toNumber(line.unitPrice)),
    vatPercent: toNumber(line.vatPercent),
    surchargePercent: lineSurchargePercent(form.values, line),
  }));
  const totals = computeTotals(draftLines);
  const typedTaxNumber = form.values.customerTaxNumber.trim().toUpperCase();
  const existingBusiness = businesses.find((b) => b.tax_number.toUpperCase() === typedTaxNumber);

  const withSurcharge = form.values.equivalenceSurcharge;
  const toggleSurcharge = (checked: boolean) =>
    form.setValues({
      equivalenceSurcharge: checked,
      lines: form.values.lines.map((line) => ({
        ...line,
        surchargePercent: String(checked ? usualSurchargeRate(toNumber(line.vatPercent)) : 0),
      })),
    });
  const changeVat = (index: number, vatPercent: number | string) => {
    const line = form.values.lines[index];
    const surchargePercent = withSurcharge
      ? String(surchargeRateForNewVat(Number(line.surchargePercent), toNumber(vatPercent)))
      : line.surchargePercent;
    form.setFieldValue(`lines.${index}`, { ...line, vatPercent, surchargePercent });
  };

  const fillCustomer = (businessId: string | null) => {
    const business = businesses.find((b) => String(b.id) === businessId);
    if (!business) return;
    form.setValues({
      customerName: business.name,
      customerTaxName: business.tax_name,
      customerTaxNumber: business.tax_number,
      customerAddress: business.tax_address,
      customerZipCode: business.tax_zip_code,
    });
  };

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
            {businesses.length > 0 && (
              <Select
                label={t('newInvoice.savedBusiness')}
                placeholder={t('newInvoice.savedBusinessPlaceholder')}
                data={businesses.map(
                  (b): BusinessOption => ({
                    value: String(b.id),
                    label: `${b.tax_name} · ${b.tax_number}`,
                    name: b.name,
                    taxName: b.tax_name,
                    taxNumber: b.tax_number,
                  }),
                )}
                filter={filterBusinesses}
                renderOption={({ option }) => {
                  const { name, label } = option as BusinessOption;
                  return (
                    <div>
                      <Text size="sm">{label}</Text>
                      {name && (
                        <Text size="xs" c="dimmed">
                          {name}
                        </Text>
                      )}
                    </div>
                  );
                }}
                onChange={fillCustomer}
                searchable
                clearable
                w={{ base: '100%', sm: 380 }}
              />
            )}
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
          {existingBusiness && (
            <Alert mt="md" variant="light" icon={<IconInfoCircle size={18} />}>
              {t('newInvoice.existingBusiness')}{' '}
              <Anchor component={Link} to={`/businesses/${existingBusiness.id}`} target="_blank" inherit>
                {t('newInvoice.editBusiness')}
              </Anchor>
            </Alert>
          )}
        </Paper>

        <Paper withBorder radius="md" p="lg">
          <Group justify="space-between" align="flex-start" mb="md">
            <Title order={4}>{t('newInvoice.lines')}</Title>
            <Switch
              label={t('newInvoice.equivalenceSurcharge')}
              description={t('newInvoice.equivalenceSurchargeHint')}
              checked={withSurcharge}
              onChange={(event) => toggleSurcharge(event.currentTarget.checked)}
              maw={360}
            />
          </Group>
          <Stack gap="sm">
            {form.values.lines.map((line, index) => (
              <Group key={line.key} align="flex-start" gap="sm" wrap="nowrap">
                <TextInput
                  label={index === 0 ? t('newInvoice.concept') : undefined}
                  aria-label={t('newInvoice.concept')}
                  style={{ flex: 1 }}
                  {...form.getInputProps(`lines.${index}.concept`)}
                />
                <NumberInput
                  label={index === 0 ? t('newInvoice.quantity') : undefined}
                  aria-label={t('newInvoice.quantity')}
                  w={80}
                  min={1}
                  allowDecimal={false}
                  {...form.getInputProps(`lines.${index}.quantity`)}
                />
                <NumberInput
                  label={index === 0 ? t('newInvoice.unitPrice') : undefined}
                  aria-label={t('newInvoice.unitPrice')}
                  w={130}
                  min={0}
                  decimalScale={2}
                  suffix=" €"
                  {...form.getInputProps(`lines.${index}.unitPrice`)}
                />
                <NumberInput
                  label={index === 0 ? t('newInvoice.vatPercent') : undefined}
                  aria-label={t('newInvoice.vatPercent')}
                  w={90}
                  min={0}
                  max={100}
                  decimalScale={2}
                  {...form.getInputProps(`lines.${index}.vatPercent`)}
                  onChange={(value) => changeVat(index, value)}
                />
                {withSurcharge && (
                  <Select
                    label={index === 0 ? t('newInvoice.surchargePercent') : undefined}
                    aria-label={t('newInvoice.surchargePercent')}
                    w={100}
                    data={allowedSurchargeRates(toNumber(line.vatPercent)).map((rate) => ({
                      value: String(rate),
                      label: `${rate}%`,
                    }))}
                    allowDeselect={false}
                    {...form.getInputProps(`lines.${index}.surchargePercent`)}
                  />
                )}
                <Stack gap={0} w={110} align="flex-end">
                  {index === 0 && (
                    <Text size="sm" fw={500} mb={4}>
                      {t('newInvoice.lineTotal')}
                    </Text>
                  )}
                  <Text h={36} lh="36px" size="sm">
                    {formatCents(lineBaseCents(draftLines[index]))}
                  </Text>
                </Stack>
                <Tooltip label={t('newInvoice.removeLine')}>
                  <ActionIcon
                    variant="subtle"
                    color="gray"
                    mt={index === 0 ? 28 : 4}
                    aria-label={t('newInvoice.removeLine')}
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
            onClick={() => form.insertListItem('lines', emptyLine(withSurcharge))}
          >
            {t('newInvoice.addLine')}
          </Button>

          <Divider my="md" />
          <Stack gap={4} align="flex-end">
            <TotalRow label={t('newInvoice.base')} cents={totals.baseCents} />
            <TotalRow label={t('newInvoice.vat')} cents={totals.vatCents} />
            {withSurcharge && <TotalRow label={t('newInvoice.surcharge')} cents={totals.surchargeCents} />}
            <TotalRow label={t('newInvoice.total')} cents={totals.totalCents} strong />
          </Stack>
        </Paper>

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

function TotalRow({ label, cents, strong }: { label: string; cents: number; strong?: boolean }) {
  return (
    <Group gap="xl" justify="flex-end">
      <Text size={strong ? 'md' : 'sm'} c={strong ? undefined : 'dimmed'} fw={strong ? 600 : 400}>
        {label}
      </Text>
      <Text size={strong ? 'lg' : 'sm'} fw={strong ? 700 : 500} miw={110} ta="right">
        {formatCents(cents)}
      </Text>
    </Group>
  );
}
