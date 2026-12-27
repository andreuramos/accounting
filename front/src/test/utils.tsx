import { render } from '@testing-library/react';
import type { ReactElement } from 'react';
import { MemoryRouter } from 'react-router-dom';
import { vi } from 'vitest';
import type { Account } from '../api/account';
import type { Business } from '../api/businesses';
import type { Invoice, SimplifiedInvoice } from '../api/invoices';
import { setSession } from '../api/session';
import { AppRoutes, createQueryClient, Providers } from '../App';

type Handler = (request: { method: string; url: URL; body: unknown }) => Response | Promise<Response>;

export const json = (body: unknown, status = 200) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

export interface ApiCall {
  method: string;
  path: string;
  search: URLSearchParams;
  body: unknown;
  authorization: string | null;
}

/**
 * Replaces fetch with a fake API. Routes are "METHOD path" (path without /api/).
 * Returns the list of calls made, for assertions.
 */
export function mockApi(routes: Record<string, Handler>) {
  const calls: ApiCall[] = [];
  const fetchMock = vi.fn(async (input: RequestInfo | URL, init: RequestInit = {}) => {
    const url = new URL(String(input), 'http://localhost');
    const method = init.method ?? 'GET';
    const path = url.pathname.replace(/^\/api\//, '');
    const raw = init.body instanceof Blob || init.body instanceof FormData;
    const body = raw ? init.body : init.body ? JSON.parse(String(init.body)) : undefined;
    const headers = new Headers(init.headers);
    calls.push({ method, path, search: url.searchParams, body, authorization: headers.get('Authorization') });
    const handler = routes[`${method} ${path}`];
    if (!handler) return new Response(`no mock for ${method} ${path}`, { status: 404 });
    return handler({ method, url, body });
  });
  vi.stubGlobal('fetch', fetchMock);
  return calls;
}

export const taxData = {
  business_id: 1,
  name: 'Moixa',
  tax_name: 'Moixa Brewing SL',
  tax_number: 'B12345678',
  tax_address_street: 'C Major 1',
  tax_address_zip_code: '07001',
};

export function renderApp(path: string, { loggedIn = true }: { loggedIn?: boolean } = {}) {
  if (loggedIn) setSession({ token: 'token-1', refresh: 'refresh-1' });
  return render(
    <Providers queryClient={createQueryClient()}>
      <MemoryRouter initialEntries={[path]}>
        <AppRoutes />
      </MemoryRouter>
    </Providers>,
  );
}

export function renderWithProviders(ui: ReactElement) {
  return render(
    <Providers queryClient={createQueryClient()}>
      <MemoryRouter>{ui}</MemoryRouter>
    </Providers>,
  );
}

export const account = (overrides: Partial<Account> = {}): Account => ({
  iban: null,
  default_language: 'es',
  ...overrides,
});

export const business = (overrides: Partial<Business> = {}): Business => ({
  id: 5,
  name: 'Atomic Garden',
  tax_name: 'Jaume Pons',
  tax_number: '43186666T',
  tax_address: 'C Major 23',
  tax_zip_code: '07001',
  language: null,
  ...overrides,
});

export const invoice = (overrides: Partial<Invoice> = {}): Invoice => ({
  kind: 'full',
  invoice_number: '2026-00087',
  invoice_date: '2026-11-28',
  paid_on: null,
  emitter_tax_name: taxData.tax_name,
  emitter_tax_number: taxData.tax_number,
  counterparty_id: 5,
  counterparty_name: 'Atomic Garden',
  receiver_tax_name: 'Jaume Pons',
  receiver_tax_number: '43186666T',
  receiver_tax_address_street: 'C Major 23',
  receiver_tax_address_zip_code: '07001',
  base_amount_cents: 5000,
  vat_amount_cents: 756,
  equivalence_surcharge_amount_cents: 0,
  total_amount_cents: 5756,
  transaction_id: 87,
  concept: 'invoice 2026-00087',
  ...overrides,
});

/** A day at a market: 413.22 € at 21 % and 181.82 € at 10 % */
export const simplifiedInvoice = (overrides: Partial<SimplifiedInvoice> = {}): SimplifiedInvoice => ({
  kind: 'simplified',
  invoice_number: null,
  invoice_date: '2026-11-29',
  paid_on: '2026-11-29',
  emitter_tax_name: taxData.tax_name,
  emitter_tax_number: taxData.tax_number,
  counterparty_id: null,
  counterparty_name: null,
  receiver_tax_name: null,
  receiver_tax_number: null,
  receiver_tax_address_street: null,
  receiver_tax_address_zip_code: null,
  base_amount_cents: 59504,
  vat_amount_cents: 10496,
  equivalence_surcharge_amount_cents: 0,
  total_amount_cents: 70000,
  transaction_id: 58,
  concept: 'Christmas market',
  ...overrides,
});

