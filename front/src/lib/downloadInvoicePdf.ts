import { notifications } from '@mantine/notifications';
import type { TFunction } from 'i18next';
import { ApiError } from '../api/client';
import { getInvoicePdf } from '../api/invoices';

/** Downloads an invoice PDF, or explains why it cannot yet. */
export async function downloadInvoicePdf(invoiceNumber: string, t: TFunction) {
  try {
    const blob = await getInvoicePdf(invoiceNumber);
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `invoice-${invoiceNumber}.pdf`;
    link.click();
    // revoking right away can cancel the download in some browsers
    setTimeout(() => URL.revokeObjectURL(url), 10_000);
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
