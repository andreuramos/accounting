import i18n from '../i18n';

export function formatCents(cents: number, locale = i18n.language): string {
  return new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(cents / 100);
}

/** Converts an amount typed in euros to integer cents, as the API expects. */
export function eurosToCents(euros: number): number {
  return Math.round(euros * 100);
}
