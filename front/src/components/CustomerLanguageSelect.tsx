import { Select } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import { LANGUAGES, type Language } from '../api/account';
import { useAccount } from '../api/queries';

const ACCOUNT_DEFAULT = 'default';

interface Props {
  /** null: the account's default language */
  value: Language | null;
  onChange: (language: Language | null) => void;
}

export function CustomerLanguageSelect({ value, onChange }: Props) {
  const { t } = useTranslation();
  const defaultLanguage = useAccount().data?.default_language;

  return (
    <Select
      label={t('customerLanguage.label')}
      data={[
        {
          value: ACCOUNT_DEFAULT,
          label: defaultLanguage
            ? t('customerLanguage.defaultWithName', { language: t(`languages.${defaultLanguage}`) })
            : t('customerLanguage.default'),
        },
        ...LANGUAGES.map((language) => ({ value: language, label: t(`languages.${language}`) })),
      ]}
      allowDeselect={false}
      value={value ?? ACCOUNT_DEFAULT}
      onChange={(selected) => onChange(selected === ACCOUNT_DEFAULT ? null : (selected as Language))}
    />
  );
}
