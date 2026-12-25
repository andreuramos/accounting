import { notifications } from '@mantine/notifications';
import type { TFunction } from 'i18next';
import { ApiError } from '../api/client';
import { getInvoicePdf } from '../api/invoices';
import { saveBlob } from './saveBlob';

/** Downloads an invoice PDF, or explains why it cannot yet. */
export async function downloadInvoicePdf(invoiceNumber: string, t: TFunction) {
  try {
    saveBlob(await getInvoicePdf(invoiceNumber), `invoice-${invoiceNumber}.pdf`);
  } catch (e) {
    const notReady = e instanceof ApiError && e.status === 409;
    notifications.show({
      color: notReady ? 'yellow' : 'red',
      message: notReady
        ? t('invoices.pdfNotReady', { number: invoiceNumber })
        : t('invoices.pdfFailed', { message: (e as Error).message }),
    });
  }
}
