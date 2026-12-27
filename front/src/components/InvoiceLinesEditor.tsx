import {
  ActionIcon,
  Button,
  Divider,
  Group,
  NumberInput,
  Paper,
  Select,
  Stack,
  Switch,
  Text,
  TextInput,
  Title,
  Tooltip,
} from '@mantine/core';
import type { UseFormReturnType } from '@mantine/form';
import { IconPlus, IconTrash } from '@tabler/icons-react';
import type { TFunction } from 'i18next';
import { useTranslation } from 'react-i18next';
import type { InvoiceLineInput } from '../api/invoices';
import { allowedSurchargeRates, surchargeRateForNewVat, usualSurchargeRate } from '../lib/equivalenceSurcharge';
import { computeTotals, lineBaseCents } from '../lib/invoiceTotals';
import { eurosToCents, formatCents } from '../lib/money';

export interface LineValues {
  key: number;
  concept: string;
  quantity: number | string;
  unitPrice: number | string;
  vatPercent: number | string;
  /** one of the allowed rates, as the dropdown's value */
  surchargePercent: string;
}

export interface InvoiceLinesValues {
  equivalenceSurcharge: boolean;
  lines: LineValues[];
}

const DEFAULT_VAT_PERCENT = 21;
let nextLineKey = 1;
export const emptyLine = (equivalenceSurcharge = false): LineValues => ({
  key: nextLineKey++,
  concept: '',
  quantity: 1,
  unitPrice: '',
  vatPercent: DEFAULT_VAT_PERCENT,
  surchargePercent: String(equivalenceSurcharge ? usualSurchargeRate(DEFAULT_VAT_PERCENT) : 0),
});

const toNumber = (value: number | string) => (value === '' ? NaN : Number(value));
const lineSurchargePercent = (values: InvoiceLinesValues, line: LineValues) =>
  values.equivalenceSurcharge ? Number(line.surchargePercent) : 0;

export function toLineInputs(values: InvoiceLinesValues): InvoiceLineInput[] {
  return values.lines.map((line) => ({
    concept: line.concept.trim(),
    quantity: toNumber(line.quantity),
    amount: eurosToCents(toNumber(line.unitPrice)),
    vat_percent: toNumber(line.vatPercent),
    equivalence_surcharge_percent: lineSurchargePercent(values, line),
  }));
}

export function invoiceLinesValidation(t: TFunction) {
  return {
    concept: (value: string) => (value.trim() ? null : t('common.required')),
    quantity: (value: number | string) => {
      const n = toNumber(value);
      if (!(n > 0)) return t('invoiceLines.mustBePositive');
      return Number.isInteger(n) ? null : t('invoiceLines.wholeNumber');
    },
    unitPrice: (value: number | string) =>
      eurosToCents(toNumber(value)) > 0 ? null : t('invoiceLines.mustBePositive'),
    // 0 % is valid: VAT exempt lines
    vatPercent: (value: number | string) => {
      const n = toNumber(value);
      return n >= 0 && n <= 100 ? null : t('invoiceLines.vatRange');
    },
    surchargePercent: (_value: string, values: InvoiceLinesValues, path: string) => {
      const line = values.lines[Number(path.split('.')[1])];
      return allowedSurchargeRates(toNumber(line.vatPercent)).includes(lineSurchargePercent(values, line))
        ? null
        : t('invoiceLines.surchargeNotForVat');
    },
  };
}

/** Lines of an invoice with their totals. The equivalence surcharge switch is shown only when `withSurchargeSwitch`. */
export function InvoiceLinesEditor<Values extends InvoiceLinesValues>({
  form: typedForm,
  withSurchargeSwitch = false,
}: {
  form: UseFormReturnType<Values>;
  withSurchargeSwitch?: boolean;
}) {
  const { t } = useTranslation();
  // the paths used here exist in every form with lines, but TypeScript cannot tell for a generic form
  const form = typedForm as unknown as UseFormReturnType<InvoiceLinesValues>;
  const withSurcharge = form.values.equivalenceSurcharge;
  const draftLines = form.values.lines.map((line) => ({
    quantity: toNumber(line.quantity),
    unitCents: eurosToCents(toNumber(line.unitPrice)),
    vatPercent: toNumber(line.vatPercent),
    surchargePercent: lineSurchargePercent(form.values, line),
  }));
  const totals = computeTotals(draftLines);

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

  return (
    <Paper withBorder radius="md" p="lg">
      <Group justify="space-between" align="flex-start" mb="md">
        <Title order={4}>{t('invoiceLines.lines')}</Title>
        {withSurchargeSwitch && (
          <Switch
            label={t('invoiceLines.equivalenceSurcharge')}
            description={t('invoiceLines.equivalenceSurchargeHint')}
            checked={withSurcharge}
            onChange={(event) => toggleSurcharge(event.currentTarget.checked)}
            maw={360}
          />
        )}
      </Group>
      <Stack gap="sm">
        {form.values.lines.map((line, index) => (
          <Group key={line.key} align="flex-start" gap="sm" wrap="nowrap">
            <TextInput
              label={index === 0 ? t('invoiceLines.concept') : undefined}
              aria-label={t('invoiceLines.concept')}
              style={{ flex: 1 }}
              {...form.getInputProps(`lines.${index}.concept`)}
            />
            <NumberInput
              label={index === 0 ? t('invoiceLines.quantity') : undefined}
              aria-label={t('invoiceLines.quantity')}
              w={80}
              min={1}
              allowDecimal={false}
              {...form.getInputProps(`lines.${index}.quantity`)}
            />
            <NumberInput
              label={index === 0 ? t('invoiceLines.unitPrice') : undefined}
              aria-label={t('invoiceLines.unitPrice')}
              w={130}
              min={0}
              decimalScale={2}
              suffix=" €"
              {...form.getInputProps(`lines.${index}.unitPrice`)}
            />
            <NumberInput
              label={index === 0 ? t('invoiceLines.vatPercent') : undefined}
              aria-label={t('invoiceLines.vatPercent')}
              w={90}
              min={0}
              max={100}
              decimalScale={2}
              {...form.getInputProps(`lines.${index}.vatPercent`)}
              onChange={(value) => changeVat(index, value)}
            />
            {withSurcharge && (
              <Select
                label={index === 0 ? t('invoiceLines.surchargePercent') : undefined}
                aria-label={t('invoiceLines.surchargePercent')}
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
                  {t('invoiceLines.lineTotal')}
                </Text>
              )}
              <Text h={36} lh="36px" size="sm">
                {formatCents(lineBaseCents(draftLines[index]))}
              </Text>
            </Stack>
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
        onClick={() => form.insertListItem('lines', emptyLine(withSurcharge))}
      >
        {t('invoiceLines.addLine')}
      </Button>

      <Divider my="md" />
      <Stack gap={4} align="flex-end">
        <TotalRow label={t('invoiceLines.base')} cents={totals.baseCents} />
        <TotalRow label={t('invoiceLines.vat')} cents={totals.vatCents} />
        {withSurcharge && <TotalRow label={t('invoiceLines.surcharge')} cents={totals.surchargeCents} />}
        <TotalRow label={t('invoiceLines.total')} cents={totals.totalCents} strong />
      </Stack>
    </Paper>
  );
}

export function TotalRow({ label, cents, strong }: { label: string; cents: number; strong?: boolean }) {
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
