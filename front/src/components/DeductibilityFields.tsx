import { Stack, Switch, TextInput } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import type { Deductibility } from '../api/expenses';

export interface DeductibilityValues {
  deductible: boolean;
  nonDeductibleReason: string;
}

export const toDeductibility = ({ deductible, nonDeductibleReason }: DeductibilityValues): Deductibility => ({
  deductible,
  non_deductible_reason: deductible ? null : nonDeductibleReason.trim() || null,
});

export const fromDeductibility = ({ deductible, non_deductible_reason }: Deductibility): DeductibilityValues => ({
  deductible,
  nonDeductibleReason: non_deductible_reason ?? '',
});

/** Whether an expense is deductible for income tax, and the reason, asked only when it is not. */
export function DeductibilityFields({
  value,
  onChange,
}: {
  value: DeductibilityValues;
  onChange: (value: DeductibilityValues) => void;
}) {
  const { t } = useTranslation();

  return (
    <Stack gap="xs">
      <Switch
        label={t('deductibility.label')}
        description={t('deductibility.hint')}
        checked={value.deductible}
        onChange={(event) => onChange({ ...value, deductible: event.currentTarget.checked })}
      />
      {!value.deductible && (
        <TextInput
          label={t('deductibility.reason')}
          placeholder={t('deductibility.reasonPlaceholder')}
          maxLength={255}
          value={value.nonDeductibleReason}
          onChange={(event) => onChange({ ...value, nonDeductibleReason: event.currentTarget.value })}
        />
      )}
    </Stack>
  );
}
