import { Select, type SelectProps, Text } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import { EXPENSE_CATEGORIES, type ExpenseCategory } from '../api/expenses';

/** One of the expense categories, each shown with what it is for. */
export function ExpenseCategorySelect({
  value,
  onChange,
  ...props
}: Omit<SelectProps, 'data' | 'value' | 'onChange'> & {
  value: ExpenseCategory | null;
  onChange: (category: ExpenseCategory) => void;
}) {
  const { t } = useTranslation();

  return (
    <Select
      label={t('expenseCategories.label')}
      data={EXPENSE_CATEGORIES.map((category) => ({
        value: category,
        label: t(`expenseCategories.${category}.label`),
      }))}
      renderOption={({ option }) => (
        <div>
          <Text size="sm">{option.label}</Text>
          <Text size="xs" c="dimmed">
            {t(`expenseCategories.${option.value as ExpenseCategory}.hint`)}
          </Text>
        </div>
      )}
      value={value}
      onChange={(category) => category && onChange(category as ExpenseCategory)}
      allowDeselect={false}
      {...props}
    />
  );
}
