import { Alert, Anchor, Button, Group, Paper, SimpleGrid, Skeleton, Stack, Text, TextInput } from '@mantine/core';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconArrowLeft, IconInfoCircle } from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { Link, useParams } from 'react-router-dom';
import { updateBusiness, type Business, type BusinessInput } from '../api/businesses';
import { ApiError } from '../api/client';
import { queryKeys, useBusiness } from '../api/queries';
import { CustomerLanguageSelect } from '../components/CustomerLanguageSelect';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';

export function BusinessPage() {
  const { t } = useTranslation();
  const id = useParams<{ id: string }>().id ?? '';
  const business = useBusiness(id);
  const notFound = business.error instanceof ApiError && business.error.status === 404;

  return (
    <>
      <Anchor component={Link} to="/businesses" size="sm" c="dimmed">
        <Group gap={4} mb="xs">
          <IconArrowLeft size={14} />
          {t('business.back')}
        </Group>
      </Anchor>

      {notFound && <Text>{t('business.notFound')}</Text>}
      {business.isError && !notFound && <QueryError error={business.error} onRetry={() => business.refetch()} />}
      {business.isPending && <Skeleton h={240} radius="md" />}
      {business.data && (
        <>
          <PageHeader title={business.data.name} />
          <BusinessForm key={business.data.id} business={business.data} />
        </>
      )}
    </>
  );
}

function BusinessForm({ business }: { business: Business }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const required = (value: string) => (value.trim() ? null : t('common.required'));
  const form = useForm<BusinessInput>({
    initialValues: {
      name: business.name,
      tax_name: business.tax_name,
      tax_number: business.tax_number,
      tax_address: business.tax_address,
      tax_zip_code: business.tax_zip_code,
      language: business.language,
    },
    validate: {
      name: required,
      tax_name: required,
      tax_number: required,
      tax_address: required,
      tax_zip_code: required,
    },
  });
  const mutation = useMutation({
    mutationFn: (values: BusinessInput) => updateBusiness(business.id, values),
    onSuccess: async () => {
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: queryKeys.businesses }),
        // invoices are listed by the current name of the business
        queryClient.invalidateQueries({ queryKey: queryKeys.allInvoices }),
      ]);
      notifications.show({ color: 'green', message: t('business.saved') });
    },
  });
  const taxNumberTaken = mutation.error instanceof ApiError && mutation.error.status === 409;

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(values))} noValidate>
      <Stack maw={720}>
        <Alert variant="light" icon={<IconInfoCircle size={18} />}>
          {t('business.issuedInvoicesHint')}
        </Alert>
        {mutation.isError && (
          <Alert color="red">
            {taxNumberTaken ? t('business.taxNumberTaken') : t('business.failed', { message: mutation.error.message })}
          </Alert>
        )}
        <Paper withBorder radius="md" p="lg">
          <Stack>
            <TextInput
              label={t('business.name')}
              description={t('business.nameHint')}
              withAsterisk
              {...form.getInputProps('name')}
            />
            <SimpleGrid cols={{ base: 1, sm: 2 }}>
              <TextInput label={t('business.taxName')} withAsterisk {...form.getInputProps('tax_name')} />
              <TextInput label={t('business.taxNumber')} withAsterisk {...form.getInputProps('tax_number')} />
              <TextInput label={t('business.address')} withAsterisk {...form.getInputProps('tax_address')} />
              <TextInput label={t('business.zipCode')} withAsterisk {...form.getInputProps('tax_zip_code')} />
              <CustomerLanguageSelect
                value={form.values.language}
                onChange={(language) => form.setFieldValue('language', language)}
              />
            </SimpleGrid>
          </Stack>
        </Paper>
        <Group justify="flex-end">
          <Button type="submit" loading={mutation.isPending}>
            {t('common.save')}
          </Button>
        </Group>
      </Stack>
    </form>
  );
}
