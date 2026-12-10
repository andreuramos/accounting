import {
  Alert,
  Button,
  FileButton,
  Group,
  Image,
  Paper,
  Select,
  SimpleGrid,
  Stack,
  Text,
  TextInput,
  Title,
} from '@mantine/core';
import { useForm } from '@mantine/form';
import { notifications } from '@mantine/notifications';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { IconInfoCircle } from '@tabler/icons-react';
import { useEffect, useState } from 'react';
import { useTranslation } from 'react-i18next';
import {
  deleteLogo,
  formatIban,
  LANGUAGES,
  LOGO_MAX_BYTES,
  LOGO_TYPES,
  updateAccount,
  uploadLogo,
  type Account,
} from '../api/account';
import { updateBusiness } from '../api/businesses';
import { ApiError } from '../api/client';
import { queryKeys, useAccount, useLogo, useUser } from '../api/queries';
import { setTaxData, type TaxData, type TaxDataInput } from '../api/user';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';

export function SettingsPage() {
  const { t } = useTranslation();
  const user = useUser();

  return (
    <>
      <PageHeader title={t('settings.title')} subtitle={t('settings.subtitle')} />
      {user.isError && <QueryError error={user.error} onRetry={() => user.refetch()} />}
      {user.isSuccess && <TaxDataForm taxData={user.data.tax_data} />}
      <LogoSection />
      <LanguageSection />
      <BankAccountSection />
    </>
  );
}

function LogoSection() {
  const { t } = useTranslation();
  const logo = useLogo();

  return (
    <Stack maw={720} mt="xl">
      <Title order={3}>{t('settings.logo.title')}</Title>
      {logo.isError && <QueryError error={logo.error} onRetry={() => logo.refetch()} />}
      {logo.isSuccess && <LogoForm logo={logo.data} />}
    </Stack>
  );
}

function LogoForm({ logo }: { logo: Blob | null }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const previewUrl = useObjectUrl(logo);
  const [rejection, setRejection] = useState<string | null>(null);
  const notifySuccess = (message: string) => async () => {
    await queryClient.invalidateQueries({ queryKey: queryKeys.logo });
    notifications.show({ color: 'green', message });
  };
  const upload = useMutation({ mutationFn: uploadLogo, onSuccess: notifySuccess(t('settings.logo.saved')) });
  const remove = useMutation({ mutationFn: deleteLogo, onSuccess: notifySuccess(t('settings.logo.removed')) });
  const failure = upload.error ?? remove.error;

  const pick = (file: File | null) => {
    if (!file) return;
    if (!LOGO_TYPES.includes(file.type)) return setRejection(t('settings.logo.wrongType'));
    if (file.size > LOGO_MAX_BYTES) return setRejection(t('settings.logo.tooLarge'));
    setRejection(null);
    upload.mutate(file);
  };

  return (
    <Stack>
      {rejection && <Alert color="red">{rejection}</Alert>}
      {failure && <Alert color="red">{t('settings.failed', { message: failure.message })}</Alert>}
      <Paper withBorder radius="md" p="lg">
        {previewUrl ? (
          <Image src={previewUrl} alt={t('settings.logo.preview')} h={80} w="auto" fit="contain" />
        ) : (
          <Text c="dimmed">{t('settings.logo.none')}</Text>
        )}
        <Text size="sm" c="dimmed" mt="sm">
          {t('settings.logo.hint')}
        </Text>
      </Paper>
      <Group justify="flex-end">
        {logo && (
          <Button variant="default" onClick={() => remove.mutate()} loading={remove.isPending}>
            {t('settings.logo.remove')}
          </Button>
        )}
        <FileButton onChange={pick} accept={LOGO_TYPES.join(',')}>
          {(props) => (
            <Button {...props} loading={upload.isPending}>
              {logo ? t('settings.logo.replace') : t('settings.logo.upload')}
            </Button>
          )}
        </FileButton>
      </Group>
    </Stack>
  );
}

function useObjectUrl(blob: Blob | null) {
  const [url, setUrl] = useState<string | null>(null);
  useEffect(() => {
    if (!blob) return setUrl(null);
    const objectUrl = URL.createObjectURL(blob);
    setUrl(objectUrl);
    return () => URL.revokeObjectURL(objectUrl);
  }, [blob]);

  return url;
}

function LanguageSection() {
  const { t } = useTranslation();
  const account = useAccount();

  return (
    <Stack maw={720} mt="xl">
      <Title order={3}>{t('settings.language.title')}</Title>
      {account.isError && <QueryError error={account.error} onRetry={() => account.refetch()} />}
      {account.isSuccess && <LanguageForm account={account.data} />}
    </Stack>
  );
}

function LanguageForm({ account }: { account: Account }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const form = useForm({ initialValues: { default_language: account.default_language } });
  const mutation = useMutation({
    mutationFn: updateAccount,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.account });
      notifications.show({ color: 'green', message: t('settings.language.saved') });
    },
  });

  return (
    <form onSubmit={form.onSubmit((values) => mutation.mutate(values))} noValidate>
      <Stack>
        {mutation.isError && <Alert color="red">{t('settings.failed', { message: mutation.error.message })}</Alert>}
        <Paper withBorder radius="md" p="lg">
          <Select
            label={t('settings.language.default')}
            description={t('settings.language.hint')}
            data={LANGUAGES.map((language) => ({ value: language, label: t(`languages.${language}`) }))}
            allowDeselect={false}
            {...form.getInputProps('default_language')}
          />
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

function BankAccountSection() {
  const { t } = useTranslation();
  const account = useAccount();

  return (
    <Stack maw={720} mt="xl">
      <Title order={3}>{t('settings.bankAccount.title')}</Title>
      {account.isError && <QueryError error={account.error} onRetry={() => account.refetch()} />}
      {account.isSuccess && <BankAccountForm account={account.data} />}
    </Stack>
  );
}

function BankAccountForm({ account }: { account: Account }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const form = useForm({ initialValues: { iban: account.iban ? formatIban(account.iban) : '' } });
  const mutation = useMutation({
    mutationFn: updateAccount,
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.account });
      notifications.show({ color: 'green', message: t('settings.bankAccount.saved') });
    },
  });

  const submit = form.onSubmit((values) => mutation.mutate({ iban: values.iban.trim() || null }));

  return (
    <form onSubmit={submit} noValidate>
      <Stack>
        {mutation.isError && <Alert color="red">{t('settings.failed', { message: mutation.error.message })}</Alert>}
        <Paper withBorder radius="md" p="lg">
          <TextInput
            label={t('settings.bankAccount.iban')}
            description={t('settings.bankAccount.ibanHint')}
            placeholder="ES91 2100 0418 4502 0005 1332"
            {...form.getInputProps('iban')}
          />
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

const saveTaxData = (current: TaxData | null, values: TaxDataInput): Promise<unknown> =>
  current
    ? updateBusiness(current.business_id, {
        tax_name: values.tax_name,
        tax_number: values.tax_number,
        tax_address: values.tax_address_street,
        tax_zip_code: values.tax_address_zip_code,
      })
    : setTaxData(values);

function TaxDataForm({ taxData }: { taxData: TaxData | null }) {
  const { t } = useTranslation();
  const queryClient = useQueryClient();
  const required = (value: string) => (value.trim() ? null : t('common.required'));
  const form = useForm<TaxDataInput>({
    initialValues: {
      tax_name: taxData?.tax_name ?? '',
      tax_number: taxData?.tax_number ?? '',
      tax_address_street: taxData?.tax_address_street ?? '',
      tax_address_zip_code: taxData?.tax_address_zip_code ?? '',
    },
    validate: {
      tax_name: required,
      tax_number: required,
      tax_address_street: required,
      tax_address_zip_code: required,
    },
  });
  const mutation = useMutation({
    mutationFn: (values: TaxDataInput) => saveTaxData(taxData, values),
    onSuccess: async () => {
      await queryClient.invalidateQueries({ queryKey: queryKeys.user });
      notifications.show({ color: 'green', message: t('settings.saved') });
    },
  });
  const taxNumberTaken = taxData && mutation.error instanceof ApiError && mutation.error.status === 409;

  const submit = form.onSubmit((values) =>
    mutation.mutate({
      tax_name: values.tax_name.trim(),
      tax_number: values.tax_number.trim(),
      tax_address_street: values.tax_address_street.trim(),
      tax_address_zip_code: values.tax_address_zip_code.trim(),
    }),
  );

  return (
    <form onSubmit={submit} noValidate>
      <Stack maw={720}>
        <Alert variant="light" icon={<IconInfoCircle size={18} />}>
          {taxData ? t('settings.editHint') : t('settings.setupHint')}
        </Alert>
        {mutation.isError && (
          <Alert color="red">
            {taxNumberTaken
              ? t('settings.taxNumberTaken')
              : t('settings.failed', { message: mutation.error.message })}
          </Alert>
        )}
        <Paper withBorder radius="md" p="lg">
          <SimpleGrid cols={{ base: 1, sm: 2 }}>
            <TextInput label={t('settings.taxName')} withAsterisk {...form.getInputProps('tax_name')} />
            <TextInput label={t('settings.taxNumber')} withAsterisk {...form.getInputProps('tax_number')} />
            <TextInput label={t('settings.street')} withAsterisk {...form.getInputProps('tax_address_street')} />
            <TextInput label={t('settings.zipCode')} withAsterisk {...form.getInputProps('tax_address_zip_code')} />
          </SimpleGrid>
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
