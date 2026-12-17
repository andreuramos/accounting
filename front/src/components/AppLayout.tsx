import { AppShell, Burger, Group, Menu, NavLink, Text, ThemeIcon, UnstyledButton } from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import {
  IconBuildingStore,
  IconChevronDown,
  IconFileInvoice,
  IconLogout,
  IconReceipt,
  IconUsers,
} from '@tabler/icons-react';
import { useTranslation } from 'react-i18next';
import { NavLink as RouterLink, Outlet } from 'react-router-dom';
import { useUser } from '../api/queries';
import { useAuth } from '../auth/AuthContext';

const navigation = [
  { to: '/invoices', label: 'nav.invoices', icon: IconFileInvoice },
  { to: '/expenses', label: 'nav.expenses', icon: IconReceipt },
  { to: '/businesses', label: 'nav.businesses', icon: IconUsers },
  { to: '/settings', label: 'nav.settings', icon: IconBuildingStore },
] as const;

export function AppLayout() {
  const { t } = useTranslation();
  const { logout } = useAuth();
  const { data: user } = useUser();
  const [opened, { toggle, close }] = useDisclosure();

  return (
    <AppShell
      header={{ height: 56 }}
      navbar={{ width: 240, breakpoint: 'sm', collapsed: { mobile: !opened } }}
      padding="lg"
    >
      <AppShell.Header>
        <Group h="100%" px="md" justify="space-between">
          <Group gap="sm">
            <Burger opened={opened} onClick={toggle} hiddenFrom="sm" size="sm" aria-label="Toggle navigation" />
            <ThemeIcon size="md" radius="md" variant="filled">
              <IconFileInvoice size={18} />
            </ThemeIcon>
            <Text fw={600}>{t('app.name')}</Text>
          </Group>
          <Menu position="bottom-end" withinPortal>
            <Menu.Target>
              <UnstyledButton aria-label={user?.email}>
                <Group gap={6}>
                  <Text size="sm" c="dimmed">
                    {user?.tax_data?.tax_name ?? user?.email}
                  </Text>
                  <IconChevronDown size={14} />
                </Group>
              </UnstyledButton>
            </Menu.Target>
            <Menu.Dropdown>
              <Menu.Label>{user?.email}</Menu.Label>
              <Menu.Item leftSection={<IconLogout size={16} />} onClick={logout}>
                {t('nav.logout')}
              </Menu.Item>
            </Menu.Dropdown>
          </Menu>
        </Group>
      </AppShell.Header>

      <AppShell.Navbar p="sm">
        {navigation.map(({ to, label, icon: Icon }) => (
          <NavLink
            key={to}
            component={RouterLink}
            to={to}
            label={t(label)}
            leftSection={<Icon size={18} stroke={1.6} />}
            onClick={close}
            style={{ borderRadius: 'var(--mantine-radius-md)' }}
          />
        ))}
      </AppShell.Navbar>

      <AppShell.Main bg="var(--mantine-color-gray-0)">
        <Outlet />
      </AppShell.Main>
    </AppShell>
  );
}
