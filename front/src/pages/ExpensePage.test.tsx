import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import type { Attachment } from '../api/attachments';
import type { Expense, ExpenseDetail } from '../api/expenses';
import type { InvoiceDetail } from '../api/invoices';
import { invoice, json, mockApi, renderApp, taxData } from '../test/utils';

const receivedInvoice: InvoiceDetail = {
  ...invoice({
    invoice_number: 'F-233',
    invoice_date: '2026-12-02',
    paid_on: '2026-12-04',
    emitter_tax_name: 'Sullerica SL',
    emitter_tax_number: 'B07654654',
    counterparty_id: 8,
    counterparty_name: 'Sullerica',
    receiver_tax_name: taxData.tax_name,
    receiver_tax_number: taxData.tax_number,
    base_amount_cents: 25000,
    vat_amount_cents: 5250,
    total_amount_cents: 30250,
  }),
  emitter_tax_address: 'Camp Llarg 20, 07130',
  receiver_tax_address: 'C Major 1, 07001',
  lines: [
    {
      concept: 'Pale malt',
      quantity: 10,
      unit_price_cents: 2500,
      vat_percent: 21,
      base_amount_cents: 25000,
      vat_amount_cents: 5250,
      equivalence_surcharge_percent: 0,
      equivalence_surcharge_amount_cents: 0,
      total_amount_cents: 30250,
    },
  ],
};

const expense = (overrides: Partial<ExpenseDetail> = {}): ExpenseDetail => ({
  id: 2,
  amount_cents: 25000,
  description: 'Malt for batch 12',
  date: '2026-12-02',
  invoice: receivedInvoice,
  attachments: [],
  category: 'production',
  deductible: true,
  non_deductible_reason: null,
  ...overrides,
});

function setUpApi(
  getExpense: () => Response,
  patchExpense: (body: unknown) => Response = (body) => json({ ...expense(), ...(body as object) }),
  routes: Parameters<typeof mockApi>[0] = {},
) {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET expense': () => json([expense()]),
    'GET expense/2': getExpense,
    'PATCH expense/2': ({ body }) => patchExpense(body),
    ...routes,
  });
}

const pdf: Attachment = { id: 31, filename: 'F-233.pdf', mime_type: 'application/pdf', size_bytes: 52_000 };
const photo: Attachment = { id: 32, filename: 'ticket.jpg', mime_type: 'image/jpeg', size_bytes: 2_400_000 };
const fileResponse = (type: string) => new Response('file', { headers: { 'Content-Type': type } });

describe('ExpensePage', () => {
  it('is reached from the expenses list and shows the expense with its invoice', async () => {
    setUpApi(() => json(expense()));
    renderApp('/expenses');

    await userEvent.setup({ delay: null }).click(await screen.findByRole('link', { name: 'Malt for batch 12' }));

    expect(await screen.findByRole('heading', { name: 'Malt for batch 12' })).toBeInTheDocument();
    expect(screen.getByText('December 2, 2026')).toBeInTheDocument();
    expect(screen.getByText('Sullerica')).toBeInTheDocument();
    expect(screen.getByText('Invoice F-233')).toBeInTheDocument();
    expect(screen.getByText('Paid on December 4, 2026')).toBeInTheDocument();
    expect(screen.getByText('Deductible')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Category' })).toHaveValue('Production');
  });

  it('links the supplier to its page', async () => {
    setUpApi(() => json(expense()));
    renderApp('/expenses/2');

    expect(await screen.findByRole('link', { name: 'Sullerica' })).toHaveAttribute('href', '/businesses/8');
  });

  it('shows the lines of the invoice with its totals', async () => {
    setUpApi(() => json(expense()));
    renderApp('/expenses/2');

    const line = (await screen.findByText('Pale malt')).closest('tr')!;
    expect(within(line).getByText('€25.00')).toBeInTheDocument();
    expect(within(line).getByText('21%')).toBeInTheDocument();
    expect(within(line).getByText('€52.50')).toBeInTheDocument();
    const total = screen.getByRole('cell', { name: 'Total' }).closest('tr')!;
    expect(within(total).getByText('€302.50')).toBeInTheDocument();
  });

  it('keeps the invoice lines after changing the category', async () => {
    const { lines, ...summary } = receivedInvoice;
    const { attachments, ...shown } = expense({ attachments: [pdf] });
    const savedWithoutLines: Expense = { ...shown, category: 'material', invoice: summary };
    setUpApi(
      () => json(expense({ attachments })),
      () => json(savedWithoutLines),
    );
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    await screen.findByText(lines[0].concept);
    await user.click(screen.getByRole('textbox', { name: 'Category' }));
    await user.click(await screen.findByRole('option', { name: /^Material/ }));

    await waitFor(() => expect(screen.getByRole('textbox', { name: 'Category' })).toHaveValue('Material'));
    expect(screen.getByText('Pale malt')).toBeInTheDocument();
    expect(screen.getByText('F-233.pdf')).toBeInTheDocument();
  });

  it('shows an expense without an invoice, and why it is not deductible', async () => {
    setUpApi(() =>
      json(expense({ invoice: null, deductible: false, non_deductible_reason: 'Paid to an association' })),
    );
    renderApp('/expenses/2');

    expect(await screen.findByText('No invoice')).toBeInTheDocument();
    expect(screen.getByText('€250.00')).toBeInTheDocument();
    expect(screen.queryByText('Lines')).not.toBeInTheDocument();
    expect(screen.queryByText(/paid on/i)).not.toBeInTheDocument();
    expect(screen.getByText('Not deductible')).toBeInTheDocument();
    expect(screen.getByText('Paid to an association')).toBeInTheDocument();
  });

  it('shows an unpaid invoice', async () => {
    setUpApi(() =>
      json(expense({ invoice: { ...receivedInvoice, paid_on: null } })),
    );
    renderApp('/expenses/2');

    expect(await screen.findByText('Unpaid')).toBeInTheDocument();
  });

  it('changes the category', async () => {
    const calls = setUpApi(() => json(expense({ category: null })));
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    const category = await screen.findByRole('textbox', { name: 'Category' });
    expect(category).toHaveAttribute('placeholder', 'Uncategorized');
    await user.click(category);
    await user.click(await screen.findByRole('option', { name: /^Research & Innovation/ }));

    await waitFor(() => expect(category).toHaveValue('Research & Innovation'));
    const patch = calls.find((c) => c.method === 'PATCH');
    expect(patch?.path).toBe('expense/2');
    expect(patch?.body).toEqual({ category: 'research_innovation' });
  });

  it('shows why the category could not be saved', async () => {
    setUpApi(
      () => json(expense()),
      () => json({ error: 'Expense 2 not found' }, 404),
    );
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('textbox', { name: 'Category' }));
    await user.click(await screen.findByRole('option', { name: /^Material/ }));

    expect(await screen.findByText('Could not save the category: Expense 2 not found')).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: 'Category' })).toHaveValue('Production');
  });

  it('says when the expense does not exist', async () => {
    setUpApi(() => json({ error: 'Expense 2 not found' }, 404));
    renderApp('/expenses/2');

    expect(await screen.findByText('This expense does not exist, or it is not one of yours.')).toBeInTheDocument();
  });
});

describe('ExpensePage files', () => {
  it('shows the pictures and offers the PDFs to download', async () => {
    const calls = setUpApi(() => json(expense({ attachments: [pdf, photo] })), undefined, {
      'GET expense/2/attachment/31': () => fileResponse('application/pdf'),
      'GET expense/2/attachment/32': () => fileResponse('image/jpeg'),
    });
    renderApp('/expenses/2');

    expect(await screen.findByRole('img', { name: 'ticket.jpg' })).toHaveAttribute('src', 'blob:preview');
    expect(screen.getByText('F-233.pdf')).toBeInTheDocument();
    expect(screen.getByText('50.8 kB')).toBeInTheDocument();
    expect(screen.getByText('2.3 MB')).toBeInTheDocument();
    expect(calls.some((c) => c.path === 'expense/2/attachment/31')).toBe(false);

    await userEvent.setup({ delay: null }).click(screen.getByRole('button', { name: 'Download F-233.pdf' }));
    await waitFor(() => expect(calls.some((c) => c.path === 'expense/2/attachment/31')).toBe(true));
  });

  it('says when the expense has no files', async () => {
    setUpApi(() => json(expense()));
    renderApp('/expenses/2');

    expect(
      await screen.findByText('No files yet: add the invoice or ticket, as a PDF or a photo.'),
    ).toBeInTheDocument();
  });

  it('uploads the picked files and shows them', async () => {
    let attachments: Attachment[] = [];
    const calls = setUpApi(() => json(expense({ attachments })), undefined, {
      'POST expense/2/attachment': ({ body }) => {
        const file = (body as FormData).get('file') as File;
        const uploaded: Attachment = {
          id: 40 + attachments.length,
          filename: file.name,
          mime_type: 'application/pdf',
          size_bytes: 9,
        };
        attachments = [...attachments, uploaded];
        return json(uploaded, 201);
      },
    });
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    await screen.findByRole('button', { name: 'Add files' });
    await user.upload(document.querySelector<HTMLInputElement>('input[type="file"]')!, [
      new File(['%PDF'], 'invoice.pdf', { type: 'application/pdf' }),
      new File(['%PDF'], 'delivery note.pdf', { type: 'application/pdf' }),
    ]);

    expect(await screen.findByText('2 files added')).toBeInTheDocument();
    expect(await screen.findByText('delivery note.pdf')).toBeInTheDocument();
    expect(screen.getByText('invoice.pdf')).toBeInTheDocument();
    expect(calls.filter((c) => c.method === 'POST')).toHaveLength(2);
  });

  it('deletes a file once confirmed', async () => {
    let attachments = [pdf, photo];
    const calls = setUpApi(() => json(expense({ attachments })), undefined, {
      'GET expense/2/attachment/32': () => fileResponse('image/jpeg'),
      'DELETE expense/2/attachment/31': () => {
        attachments = [photo];
        return json([]);
      },
    });
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('button', { name: 'Delete F-233.pdf' }));
    expect(await screen.findByText('Delete F-233.pdf?')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'DELETE')).toBe(false);
    await user.click(screen.getByRole('button', { name: 'Delete' }));

    expect(await screen.findByText('F-233.pdf deleted')).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Delete F-233.pdf' })).not.toBeInTheDocument());
    expect(screen.getByText('ticket.jpg')).toBeInTheDocument();
  });

  it('says why a file could not be uploaded', async () => {
    setUpApi(() => json(expense()), undefined, {
      'POST expense/2/attachment': () => json({ error: 'file: must be a PDF, JPEG, PNG or HEIC file' }, 400),
    });
    renderApp('/expenses/2');
    const user = userEvent.setup({ delay: null });

    await screen.findByRole('button', { name: 'Add files' });
    await user.upload(
      document.querySelector<HTMLInputElement>('input[type="file"]')!,
      new File(['x'], 'scan.pdf', { type: 'application/pdf' }),
    );

    expect(
      await screen.findByText('Could not upload scan.pdf: file: must be a PDF, JPEG, PNG or HEIC file'),
    ).toBeInTheDocument();
  });
});
