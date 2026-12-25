import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { UserEvent } from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { toIsoDate } from '../lib/periods';
import { business, json, mockApi, renderApp, taxData } from '../test/utils';

async function pickCategory(user: UserEvent, category: RegExp) {
  await user.click(screen.getByRole('textbox', { name: /^Category/ }));
  await user.click(await screen.findByRole('option', { name: category }));
}

async function openWithoutInvoice(user: UserEvent) {
  await user.click(await screen.findByRole('radio', { name: 'Without an invoice' }));
}

function setUpApi({
  postExpense = () => json({ id: 7 }),
  routes = {},
}: { postExpense?: () => Response; routes?: Parameters<typeof mockApi>[0] } = {}) {
  return mockApi({
    'GET user': () => json({ email: 'me@moixa.com', tax_data: taxData }),
    'GET business': () => json([]),
    'GET expense': () => json([]),
    'POST expense': postExpense,
    ...routes,
  });
}

const fileInput = () => document.querySelector<HTMLInputElement>('input[type="file"]')!;

const uploadedNames = (calls: ReturnType<typeof mockApi>, expenseId: number) =>
  calls
    .filter((c) => c.method === 'POST' && c.path === `expense/${expenseId}/attachment`)
    .map((c) => ((c.body as FormData).get('file') as File).name);

const attachment = (id: number, filename: string) =>
  json({ id, filename, mime_type: 'application/pdf', size_bytes: 120 }, 201);

describe('NewExpensePage', () => {
  it('is reached from the expenses list and saves the expense in cents, dated today by default', async () => {
    const calls = setUpApi();
    renderApp('/expenses');
    const user = userEvent.setup({ delay: null });

    await user.click(await screen.findByRole('link', { name: 'New expense' }));
    await openWithoutInvoice(user);
    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), ' Fair fee ');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40.5');
    await pickCategory(user, /^Fixed/);
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'expense');
    expect(post?.body).toEqual({
      description: 'Fair fee',
      amount: 4050,
      date: toIsoDate(new Date()),
      category: 'fixed',
      deductible: false,
      non_deductible_reason: null,
    });
    expect(await screen.findByText('Expense saved')).toBeInTheDocument();
    expect(calls.filter((c) => c.method === 'GET' && c.path === 'expense')).toHaveLength(2);
  });

  it('saves an expense without an invoice not deductible by default, with the reason given', async () => {
    const calls = setUpApi();
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await openWithoutInvoice(user);

    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), 'Fair fee');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40');
    await pickCategory(user, /^Fixed/);
    expect(screen.getByRole('switch', { name: /^Deductible for income tax/ })).not.toBeChecked();
    await user.type(screen.getByRole('textbox', { name: 'Why not deductible' }), 'Association, no invoice');
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    expect(calls.find((c) => c.method === 'POST')?.body).toMatchObject({
      deductible: false,
      non_deductible_reason: 'Association, no invoice',
    });
  });

  it('saves an expense without an invoice as deductible when told so', async () => {
    const calls = setUpApi();
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await openWithoutInvoice(user);

    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), 'Fair fee');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40');
    await pickCategory(user, /^Fixed/);
    await user.type(screen.getByRole('textbox', { name: 'Why not deductible' }), 'No invoice');
    await user.click(screen.getByRole('switch', { name: /^Deductible for income tax/ }));
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    expect(calls.find((c) => c.method === 'POST')?.body).toMatchObject({
      deductible: true,
      non_deductible_reason: null,
    });
  });

  it('asks for a concept, a category and an amount greater than 0', async () => {
    const calls = setUpApi();
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await openWithoutInvoice(user);

    await user.type(await screen.findByRole('textbox', { name: /^Amount paid/ }), '0');
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(screen.getAllByText('Required')).toHaveLength(2);
    expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
  });

  it('shows why the expense could not be saved', async () => {
    setUpApi({ postExpense: () => json({ error: 'date: must be a date as YYYY-MM-DD' }, 400) });
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await openWithoutInvoice(user);

    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), 'Fair fee');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40');
    await pickCategory(user, /^Fixed/);
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(
      await screen.findByText('Could not save the expense: date: must be a date as YYYY-MM-DD'),
    ).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'New expense' })).toBeInTheDocument();
  });
});

describe('NewExpensePage files', () => {
  async function fillExpense(user: UserEvent) {
    await openWithoutInvoice(user);
    await user.type(await screen.findByRole('textbox', { name: /^Concept/ }), 'Fair fee');
    await user.type(screen.getByRole('textbox', { name: /^Amount paid/ }), '40');
    await pickCategory(user, /^Fixed/);
  }

  it('uploads the picked files once the expense is saved, one by one', async () => {
    const calls = setUpApi({ routes: { 'POST expense/7/attachment': () => attachment(1, 'ticket.pdf') } });
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await fillExpense(user);

    await user.upload(fileInput(), [
      new File(['%PDF-1.4'], 'ticket.pdf', { type: 'application/pdf' }),
      new File(['jpeg'], 'photo.jpg', { type: 'image/jpeg' }),
    ]);
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    expect(uploadedNames(calls, 7)).toEqual(['ticket.pdf', 'photo.jpg']);
    const saved = calls.findIndex((c) => c.method === 'POST' && c.path === 'expense');
    const firstUpload = calls.findIndex((c) => c.path === 'expense/7/attachment');
    expect(saved).toBeLessThan(firstUpload);
  });

  it('opens the saved expense when a file could not be uploaded, to add it there', async () => {
    setUpApi({
      routes: {
        'POST expense/7/attachment': () => json({ error: 'file: must be a PDF, JPEG, PNG or HEIC file' }, 400),
        'GET expense/7': () =>
          json({
            id: 7,
            amount_cents: 4000,
            description: 'Fair fee',
            date: '2026-12-03',
            invoice: null,
            attachments: [],
            category: 'fixed',
            deductible: false,
            non_deductible_reason: null,
          }),
      },
    });
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await fillExpense(user);

    await user.upload(fileInput(), new File(['x'], 'scan.pdf', { type: 'application/pdf' }));
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(await screen.findByRole('heading', { name: 'Fair fee' })).toBeInTheDocument();
    expect(
      screen.getByText('Could not upload scan.pdf: file: must be a PDF, JPEG, PNG or HEIC file'),
    ).toBeInTheDocument();
    expect(screen.getByText("Add the files that are missing from the expense's page")).toBeInTheDocument();
  });

  it('does not send a file over 10 MB', async () => {
    const calls = setUpApi({ routes: { 'POST expense/7/attachment': () => attachment(1, 'small.pdf') } });
    renderApp('/expenses/new');
    const user = userEvent.setup({ delay: null });
    await fillExpense(user);
    const big = new File(['x'], 'big.pdf', { type: 'application/pdf' });
    Object.defineProperty(big, 'size', { value: 10 * 1024 * 1024 + 1 });

    await user.upload(fileInput(), [big, new File(['x'], 'small.pdf', { type: 'application/pdf' })]);
    await user.click(screen.getByRole('button', { name: 'Save expense' }));

    expect(await screen.findByText('big.pdf is larger than 10 MB, the most a file can be')).toBeInTheDocument();
    await waitFor(() => expect(uploadedNames(calls, 7)).toEqual(['small.pdf']));
  });
});

describe('NewExpensePage with an invoice', () => {
  function setUpInvoiceApi({
    taxDataSet = true,
    postInvoice = () => json({ expense_id: 9 }, 201),
    routes = {},
  }: { taxDataSet?: boolean; postInvoice?: () => Response; routes?: Parameters<typeof mockApi>[0] } = {}) {
    return mockApi({
      'GET user': () => json({ email: 'me@moixa.com', tax_data: taxDataSet ? taxData : null }),
      'GET business': () =>
        json([business({ id: 8, name: 'Sullerica', tax_name: 'Sullerica SL', tax_number: 'B07654654' })]),
      'GET expense': () => json([]),
      'POST invoice/receive': postInvoice,
      ...routes,
    });
  }

  async function openInvoiceForm() {
    renderApp('/expenses/new');
    await screen.findByRole('radio', { name: 'With an invoice' });
    return userEvent.setup({ delay: null });
  }

  it('is the form the page opens on, since most expenses come with an invoice', async () => {
    setUpInvoiceApi();
    renderApp('/expenses/new');

    expect(await screen.findByRole('radio', { name: 'With an invoice' })).toBeChecked();
    expect(await screen.findByRole('textbox', { name: /^Invoice number/ })).toBeInTheDocument();
  });

  it('saves a received invoice from a saved supplier, with its lines and payment date', async () => {
    const calls = setUpInvoiceApi();
    const user = await openInvoiceForm();

    await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
    await user.click(await screen.findByRole('option', { name: /Sullerica SL/ }));
    await user.type(screen.getByRole('textbox', { name: /^Invoice number/ }), 'F-233');
    await user.type(screen.getByRole('textbox', { name: /^Paid on/ }), '05/12/2026');
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Malt');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '250');
    await user.type(screen.getByRole('textbox', { name: /^Expense concept/ }), ' Malt for batch 12 ');
    await pickCategory(user, /^Production/);
    await user.click(screen.getByRole('button', { name: 'Save invoice' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice/receive');
    expect(post?.body).toEqual({
      provider_name: 'Sullerica',
      provider_tax_name: 'Sullerica SL',
      provider_tax_number: 'B07654654',
      provider_tax_address: 'C Major 23',
      provider_tax_zip_code: '07001',
      invoice_number: 'F-233',
      date: toIsoDate(new Date()),
      paid_on: '2026-12-05',
      lines: [{ concept: 'Malt', quantity: 1, amount: 25000, vat_percent: 21, equivalence_surcharge_percent: 0 }],
      category: 'production',
      concept: 'Malt for batch 12',
      deductible: true,
      non_deductible_reason: null,
    });
    expect(await screen.findByText('Invoice F-233 from Sullerica saved')).toBeInTheDocument();
  });

  it('uploads the picked files to the expense of the invoice once it is saved', async () => {
    const calls = setUpInvoiceApi({ routes: { 'POST expense/9/attachment': () => attachment(1, 'F-233.pdf') } });
    const user = await openInvoiceForm();

    await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
    await user.click(await screen.findByRole('option', { name: /Sullerica SL/ }));
    await user.type(screen.getByRole('textbox', { name: /^Invoice number/ }), 'F-233');
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Malt');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '250');
    await user.type(screen.getByRole('textbox', { name: /^Expense concept/ }), 'Malt for batch 12');
    await pickCategory(user, /^Production/);
    await user.upload(fileInput(), new File(['%PDF-1.4'], 'F-233.pdf', { type: 'application/pdf' }));
    await user.click(screen.getByRole('button', { name: 'Save invoice' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    expect(uploadedNames(calls, 9)).toEqual(['F-233.pdf']);
  });

  it('saves the invoice of a new supplier, unpaid and not deductible', async () => {
    const calls = setUpInvoiceApi();
    const user = await openInvoiceForm();
    const fill = async (name: RegExp, text: string) => {
      await user.click(screen.getByRole('textbox', { name }));
      await user.paste(text);
    };

    await screen.findByRole('textbox', { name: 'Saved customer or supplier' });
    await fill(/^Name/, 'Etiquetes Mallorca');
    await fill(/^Legal name/, 'Etiquetes Mallorca SL');
    await fill(/^Tax ID/, 'B07111222');
    await fill(/^Address/, 'Gremi Fusters 8');
    await fill(/^ZIP code/, '07009');
    await fill(/^Invoice number/, '2026/118');
    await fill(/^Concept$/, 'Labels');
    const quantity = screen.getByRole('textbox', { name: 'Qty' });
    await user.clear(quantity);
    await user.type(quantity, '2');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '30');
    const vat = screen.getByRole('textbox', { name: 'VAT %' });
    await user.clear(vat);
    await user.type(vat, '10');

    // base 2 x 30.00 €, VAT 10 %
    expect(screen.getAllByText('€60.00')).toHaveLength(2);
    expect(screen.getByText('€66.00')).toBeInTheDocument();
    expect(screen.queryByRole('switch', { name: /Equivalence surcharge/ })).not.toBeInTheDocument();

    await fill(/^Expense concept/, 'Labels for the Christmas beer');
    await pickCategory(user, /^Material/);
    await user.click(screen.getByRole('switch', { name: /^Deductible for income tax/ }));
    await fill(/^Why not deductible/, 'Personal use');
    await user.click(screen.getByRole('button', { name: 'Save invoice' }));

    await screen.findByRole('heading', { name: 'Expenses' });
    const post = calls.find((c) => c.method === 'POST' && c.path === 'invoice/receive');
    expect(post?.body).toMatchObject({
      provider_name: 'Etiquetes Mallorca',
      provider_tax_name: 'Etiquetes Mallorca SL',
      provider_tax_number: 'B07111222',
      provider_tax_address: 'Gremi Fusters 8',
      provider_tax_zip_code: '07009',
      invoice_number: '2026/118',
      paid_on: null,
      lines: [{ concept: 'Labels', quantity: 2, amount: 3000, vat_percent: 10, equivalence_surcharge_percent: 0 }],
      category: 'material',
      concept: 'Labels for the Christmas beer',
      deductible: false,
      non_deductible_reason: 'Personal use',
    });
  });

  it('warns that a saved supplier keeps its saved details', async () => {
    setUpInvoiceApi();
    const user = await openInvoiceForm();

    await user.type(await screen.findByRole('textbox', { name: /^Tax ID/ }), 'b07654654');

    expect(screen.getByText(/their saved details will be used/)).toBeInTheDocument();
  });

  it('asks for the supplier, the invoice number, the concept, the category and the lines', async () => {
    const calls = setUpInvoiceApi();
    const user = await openInvoiceForm();

    await user.click(await screen.findByRole('button', { name: 'Save invoice' }));

    // 5 supplier fields, invoice number, expense concept, category and line concept
    expect(screen.getAllByText('Required')).toHaveLength(9);
    expect(screen.getByText('Must be greater than 0')).toBeInTheDocument();
    expect(calls.some((c) => c.method === 'POST')).toBe(false);
  });

  it('asks for the business details first, since they are the receiver', async () => {
    setUpInvoiceApi({ taxDataSet: false });
    await openInvoiceForm();

    expect(await screen.findByText(/Add your business details before entering received invoices/)).toBeVisible();
    expect(screen.queryByRole('button', { name: 'Save invoice' })).not.toBeInTheDocument();
  });

  it('shows why the invoice could not be saved', async () => {
    const duplicate = 'Invoice with invoice number F-233 emitted by B07654654 already exists';
    setUpInvoiceApi({ postInvoice: () => new Response(duplicate, { status: 400 }) });
    const user = await openInvoiceForm();

    await user.click(await screen.findByRole('textbox', { name: 'Saved customer or supplier' }));
    await user.click(await screen.findByRole('option', { name: /Sullerica SL/ }));
    await user.type(screen.getByRole('textbox', { name: /^Invoice number/ }), 'F-233');
    await user.type(screen.getByRole('textbox', { name: 'Concept' }), 'Malt');
    await user.type(screen.getByRole('textbox', { name: 'Unit price' }), '250');
    await user.type(screen.getByRole('textbox', { name: /^Expense concept/ }), ' Malt for batch 12 ');
    await pickCategory(user, /^Production/);
    await user.click(screen.getByRole('button', { name: 'Save invoice' }));

    expect(await screen.findByText(`Could not save the invoice: ${duplicate}`)).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'New expense' })).toBeInTheDocument();
  });
});
