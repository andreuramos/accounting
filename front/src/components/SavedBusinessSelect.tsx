import { Alert, Anchor, type ComboboxItem, type OptionsFilter, Select, Text } from '@mantine/core';
import { IconInfoCircle } from '@tabler/icons-react';
import { useMemo } from 'react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import type { Business } from '../api/businesses';
import { matchesQuery } from '../lib/search';

/** Business option: searchable by business name, tax name and tax ID. */
type BusinessOption = ComboboxItem & { name: string; taxName: string; taxNumber: string };

const filterBusinesses: OptionsFilter = ({ options, search }) => {
  return (options as BusinessOption[]).filter((option) =>
    matchesQuery(search, [option.name, option.taxName, option.taxNumber]),
  );
};

/** Picks one of the saved customers and suppliers, to fill in a form with its details. */
export function SavedBusinessSelect({
  businesses,
  onPick,
}: {
  businesses: Business[];
  onPick: (business: Business) => void;
}) {
  const { t } = useTranslation();
  const options = useMemo(
    () =>
      [...businesses]
        .sort((a, b) => a.tax_name.localeCompare(b.tax_name))
        .map(
          (b): BusinessOption => ({
            value: String(b.id),
            label: `${b.tax_name} · ${b.tax_number}`,
            name: b.name,
            taxName: b.tax_name,
            taxNumber: b.tax_number,
          }),
        ),
    [businesses],
  );
  if (businesses.length === 0) return null;

  return (
    <Select
      label={t('savedBusiness.label')}
      placeholder={t('savedBusiness.placeholder')}
      data={options}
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
      onChange={(id) => {
        const business = businesses.find((b) => String(b.id) === id);
        if (business) onPick(business);
      }}
      searchable
      clearable
      w={{ base: '100%', sm: 380 }}
    />
  );
}

/** The saved business with this tax ID, if any: the API uses its saved details, not the typed ones. */
export function findByTaxNumber(businesses: Business[], taxNumber: string): Business | undefined {
  const typed = taxNumber.trim().toUpperCase();
  return businesses.find((b) => b.tax_number.toUpperCase() === typed);
}

export function ExistingBusinessAlert({ business }: { business: Business }) {
  const { t } = useTranslation();
  return (
    <Alert mt="md" variant="light" icon={<IconInfoCircle size={18} />}>
      {t('savedBusiness.existing')}{' '}
      <Anchor component={Link} to={`/businesses/${business.id}`} target="_blank" inherit>
        {t('savedBusiness.edit')}
      </Anchor>
    </Alert>
  );
}
