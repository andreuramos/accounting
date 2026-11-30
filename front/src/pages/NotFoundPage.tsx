import { Button, Center, Stack, Title } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';

export function NotFoundPage() {
  const { t } = useTranslation();
  return (
    <Center py={80}>
      <Stack align="center">
        <Title order={3}>{t('notFound.title')}</Title>
        <Button component={Link} to="/invoices" variant="light">
          {t('notFound.back')}
        </Button>
      </Stack>
    </Center>
  );
}
