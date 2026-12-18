import { Alert, Button } from '@mantine/core';
import { IconInfoCircle } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';

export function MissingTaxDataAlert({ message }: { message?: string }) {
  const { t } = useTranslation();
  return (
    <Alert icon={<IconInfoCircle size={18} />} color="blue" mb="lg">
      {message ?? t('invoices.missingTaxData')}{' '}
      <Button component={Link} to="/settings" size="xs" variant="light" ml="xs">
        {t('invoices.addTaxData')}
      </Button>
    </Alert>
  );
}
