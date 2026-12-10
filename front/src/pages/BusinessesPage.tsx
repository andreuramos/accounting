import { Anchor, Center, CloseButton, Paper, Skeleton, Stack, Table, Text, TextInput } from '@mantine/core';
import { IconSearch, IconUsers } from '@tabler/icons-react';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useNavigate } from 'react-router-dom';
import { useBusinesses } from '../api/queries';
import { PageHeader } from '../components/PageHeader';
import { QueryError } from '../components/QueryError';
import { matchesQuery } from '../lib/search';

export function BusinessesPage() {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const businesses = useBusinesses();
  const [query, setQuery] = useState('');
  const isFiltered = query.trim() !== '';
  const rows = (businesses.data ?? []).filter((business) =>
    matchesQuery(query, [business.name, business.tax_name, business.tax_number]),
  );

  return (
    <>
      <PageHeader title={t('businesses.title')} subtitle={t('businesses.subtitle')} />

      <TextInput
        aria-label={t('businesses.filter')}
        placeholder={t('businesses.filter')}
        leftSection={<IconSearch size={16} />}
        rightSection={
          isFiltered && <CloseButton aria-label={t('businesses.clearFilter')} onClick={() => setQuery('')} size="sm" />
        }
        value={query}
        onChange={(event) => setQuery(event.currentTarget.value)}
        w={{ base: '100%', sm: 320 }}
        mb="md"
      />

      {businesses.isError && <QueryError error={businesses.error} onRetry={() => businesses.refetch()} />}

      <Paper withBorder radius="md">
        <Table.ScrollContainer minWidth={640}>
          <Table verticalSpacing="sm" highlightOnHover>
            <Table.Thead>
              <Table.Tr>
                <Table.Th>{t('businesses.name')}</Table.Th>
                <Table.Th>{t('businesses.taxName')}</Table.Th>
                <Table.Th>{t('businesses.taxNumber')}</Table.Th>
                <Table.Th>{t('businesses.address')}</Table.Th>
              </Table.Tr>
            </Table.Thead>
            <Table.Tbody>
              {businesses.isPending &&
                [0, 1, 2].map((i) => (
                  <Table.Tr key={i}>
                    <Table.Td colSpan={4}>
                      <Skeleton h={20} />
                    </Table.Td>
                  </Table.Tr>
                ))}
              {rows.map((business) => (
                <Table.Tr
                  key={business.id}
                  onClick={() => navigate(`/businesses/${business.id}`)}
                  style={{ cursor: 'pointer' }}
                >
                  <Table.Td fw={500}>
                    <Anchor
                      component={Link}
                      to={`/businesses/${business.id}`}
                      onClick={(event) => event.stopPropagation()}
                      inherit
                    >
                      {business.name}
                    </Anchor>
                  </Table.Td>
                  <Table.Td>{business.tax_name}</Table.Td>
                  <Table.Td>{business.tax_number}</Table.Td>
                  <Table.Td>
                    {business.tax_address}, {business.tax_zip_code}
                  </Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
        </Table.ScrollContainer>

        {businesses.isSuccess && rows.length === 0 && (
          <Center py={48}>
            <Stack align="center" gap={4}>
              <IconUsers size={32} color="var(--mantine-color-gray-5)" />
              <Text fw={500}>
                {isFiltered ? t('businesses.noMatches', { query: query.trim() }) : t('businesses.empty')}
              </Text>
              {!isFiltered && (
                <Text size="sm" c="dimmed">
                  {t('businesses.emptyHint')}
                </Text>
              )}
            </Stack>
          </Center>
        )}
      </Paper>
    </>
  );
}
