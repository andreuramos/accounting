import { Group, SegmentedControl, Select } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import type { Period, Quarter } from '../lib/periods';

const YEARS_SHOWN = 6;

/** A year, and one of its quarters or the whole year. */
export function PeriodFilter({ value, onChange }: { value: Period; onChange: (period: Period) => void }) {
  const { t } = useTranslation();
  const thisYear = new Date().getFullYear();
  const years = Array.from({ length: YEARS_SHOWN }, (_, i) => String(thisYear - i));

  return (
    <Group gap="sm">
      <Select
        aria-label={t('periods.year')}
        data={years}
        value={String(value.year)}
        onChange={(year) => year && onChange({ ...value, year: Number(year) })}
        allowDeselect={false}
        w={110}
      />
      <SegmentedControl
        value={value.quarter === null ? 'year' : String(value.quarter)}
        onChange={(quarter) =>
          onChange({ ...value, quarter: quarter === 'year' ? null : (Number(quarter) as Quarter) })
        }
        data={[
          { value: 'year', label: t('periods.wholeYear') },
          ...[1, 2, 3, 4].map((q) => ({ value: String(q), label: t('periods.quarter', { quarter: q }) })),
        ]}
      />
    </Group>
  );
}
