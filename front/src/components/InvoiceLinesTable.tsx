import { Paper, Table, Text, Title } from '@mantine/core';
import { useTranslation } from 'react-i18next';
import type { InvoiceDetail } from '../api/invoices';
import { formatCents } from '../lib/money';

/** The lines of an invoice, emitted or received, with its totals below. */
export function InvoiceLinesTable({ invoice }: { invoice: InvoiceDetail }) {
  const { t, i18n } = useTranslation();
  const percentFormat = new Intl.NumberFormat(i18n.language, { maximumFractionDigits: 2 });
  const hasSurcharge = invoice.equivalence_surcharge_amount_cents > 0;

  return (
    <Paper withBorder radius="md">
      <Title order={4} p="lg" pb={0}>
        {t('invoice.lines')}
      </Title>
      <Table.ScrollContainer minWidth={640}>
        <Table verticalSpacing="sm">
          <Table.Thead>
            <Table.Tr>
              <Table.Th>{t('invoice.concept')}</Table.Th>
              <Table.Th ta="right">{t('invoice.quantity')}</Table.Th>
              <Table.Th ta="right">{t('invoice.unitPrice')}</Table.Th>
              <Table.Th ta="right">{t('invoice.base')}</Table.Th>
              <Table.Th ta="right">{t('invoice.vat')}</Table.Th>
              {hasSurcharge && <Table.Th ta="right">{t('invoice.surcharge')}</Table.Th>}
              <Table.Th ta="right">{t('invoice.total')}</Table.Th>
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {invoice.lines.map((line, index) => (
              <Table.Tr key={index}>
                <Table.Td>{line.concept}</Table.Td>
                <Table.Td ta="right">{line.quantity}</Table.Td>
                <Table.Td ta="right">{formatCents(line.unit_price_cents)}</Table.Td>
                <Table.Td ta="right">{formatCents(line.base_amount_cents)}</Table.Td>
                <Table.Td ta="right">
                  <Text size="sm">{formatCents(line.vat_amount_cents)}</Text>
                  <Text size="xs" c="dimmed">
                    {percentFormat.format(line.vat_percent)}%
                  </Text>
                </Table.Td>
                {hasSurcharge && (
                  <Table.Td ta="right">
                    <Text size="sm">{formatCents(line.equivalence_surcharge_amount_cents)}</Text>
                    <Text size="xs" c="dimmed">
                      {percentFormat.format(line.equivalence_surcharge_percent)}%
                    </Text>
                  </Table.Td>
                )}
                <Table.Td ta="right">{formatCents(line.total_amount_cents)}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
          <Table.Tfoot>
            {(
              [
                [t('invoice.base'), invoice.base_amount_cents],
                [t('invoice.vat'), invoice.vat_amount_cents],
                ...(hasSurcharge ? [[t('invoice.surchargeTotal'), invoice.equivalence_surcharge_amount_cents]] : []),
                [t('invoice.total'), invoice.total_amount_cents],
              ] as [string, number][]
            ).map(([label, cents], index, all) => (
              <Table.Tr key={label} fw={index === all.length - 1 ? 700 : 500}>
                <Table.Td colSpan={hasSurcharge ? 6 : 5} ta="right">
                  {label}
                </Table.Td>
                <Table.Td ta="right">{formatCents(cents)}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tfoot>
        </Table>
      </Table.ScrollContainer>
    </Paper>
  );
}
