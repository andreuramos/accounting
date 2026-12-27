# Backlog

Most important first within each section. Each item: what and why, then open questions.

## Next

- **Incomes without an invoice to a customer: simplified invoices.** Size: medium.
  Record sales that have no invoice with customer data: sales to end customers, or sales at
  events (markets, fairs), where nobody asks for an invoice. Today every income comes from an
  emitted invoice in the app; `POST /income` can create one without an invoice, but it has no VAT
  and no frontend. Needed before form 303: every sale and its VAT has to be in the app.
  Decided (2026-12-25):
  - One record per day or event with its total, not one per sale: the sales book (libro
    registro de facturas expedidas) allows a summary entry for a day's simplified invoices. No
    tickets are issued today, so the app numbers nothing and keeps no ticket range (decided
    2026-12-26: it waits until the app issues tickets, see the open questions).
  - They are invoices: a row in `invoice` of kind `simplified` (against `full`, every invoice
    today), with its lines in `invoice_line`, so all VAT stays in invoice lines and form 303
    reads one source. No customer (the receiver is null) and no number (null; the unique
    emitter and number index allows any number of nulls). Each line a total per VAT rate: a
    concept, the base and its VAT percent (quantity 1), VAT computed and rounded per line as on
    any invoice; no equivalence surcharge (sales to shops under it get a full invoice).
  - Like an emitted invoice, it creates its income of the base amount. Paid on the spot:
    `paid_on` is its date. No payment method for now.
  - Found by id, not by number: `GET /income/{id}`, as `GET /expense/{id}`, with its invoice
    lines. Emitting one takes no number from the series and renders no PDF.
  - Rename "Invoices" to "Incomes" in the app (asked 2026-12-24): menu, titles, the list at
    `/incomes` and the new invoice form at `/incomes/new` (the old links redirect); an invoice's
    page stays at `/invoices/{number}`, since it is an invoice. The list shows every income,
    full and simplified invoices, the way the expenses list shows expenses with and without an
    invoice. The API keeps `/invoice` for invoices; the code is renamed only where it is about
    incomes.
  Steps:
  1. Done: the rename, nothing else.
  2. Done: API: the `kind`, receiver and number nullable; the invoice queries with
     left joins so simplified invoices are not lost; `POST /invoice` with
     `kind: simplified` (`full` by default; one endpoint for one collection, a use case per kind
     behind it, returning the `income_id`); `GET /invoice` lists them with their kind, and
     `GET /income/{id}` returns one.
  3. Done: frontend: the incomes list with both kinds ("—" for the number, the concept for the
     customer, paid on its date, no PDF), the form for a day's or event's sales from "New income",
     and the page of a simplified invoice.
  Open questions:
  - A simplified invoice the app issues and numbers itself (its own series, e.g. `T2026-00001`,
    a printable ticket), for a single sale: the same kind with a number, later if needed. Then
    also the range of tickets a summary entry covers (first and last number), which the sales book
    asks for when tickets exist.
  - A customer's tax number on a simplified invoice, when they ask for it: allowed by law, not
    needed now.

- **Refactor: full and simplified invoices as kinds of an abstract invoice, and a read model for
  lists.** Size: medium. After the incomes item, with no change in behaviour.
  Simplified invoices left `Invoice` and `InvoiceAggregate` carrying too much (asked 2026-12-26):
  a number and a receiver that are null on one kind, a `guardKind()` that checks at runtime what
  types could say, and fields that only the API's lists use.
  - An abstract `Invoice` with what every invoice has (id, emitter, date, lines, payment, totals),
    and `final` `FullInvoice` (number and receiver, both required) and `SimplifiedInvoice`. No kind
    is the core: wrapping a simplified invoice in a full one would make the summary the base of
    the real invoice. What only a full invoice has (PDF, numbering, marking paid) takes a
    `FullInvoice`. Stored as today, one `invoice` table whose `kind` says which class to build
    (single table inheritance).
  - A read model for listing: an `InvoiceSummary` built by the list query, carrying the
    counterparty, and the transaction's id and description, which leave the aggregate.
  - Rework or merge `Invoice` and `InvoiceAggregate` while at it: the split between them is
    mostly historical.

- **Consistent invoice writes: transaction, outbox, idempotent consumers.** Size: medium to large.
  Emitting or receiving an invoice writes several things: business, invoice, lines, income or
  expense, and the `InvoiceEmitted` event to Redis. Idea: create the income or expense
  asynchronously from the event, and make sure nothing is left half done if a step fails.
  Problems found today, even before going async:
  - No database transaction anywhere (`beginTransaction` is never called). The invoice row and its
    lines are separate statements, so a failure in between leaves an invoice without lines. That
    invoice then cannot be loaded: `InvoiceAggregate` throws on empty lines. The same goes for an
    invoice without its income.
  - Dual write: the event goes to Redis after the MySQL writes. If Redis is down, or the process
    dies in between, the invoice exists but its PDF is never rendered. The other way round is not
    possible today, but it would be with a transaction (event published, then rollback).
  - Redis has no volume or persistence configured in `docker-compose.yml`, so queued events are lost
    when its container is recreated.
  - `POST /invoice` has no protection against a double click or a retried request: it emits two
    invoices.
  Proposal, in steps:
  1. Done: unique `(emitter_id, number)` on `invoice`, and the numbering retried on conflict.
  2. One database transaction per use case: invoice, lines and income or expense commit together
     or not at all. This alone solves the inconsistency, because they all live in one database.
  3. Transactional outbox: the event is written to an `outbox` table inside that same transaction,
     and a relay in the worker moves it to Redis and marks it sent. The event is published if and
     only if the invoice was committed, and is delivered at least once.
  4. Idempotent consumers: at-least-once means an event can arrive twice. Each consumer must give
     the same result when run twice: a unique `income.invoice_id`, an "already rendered" check, or
     an inbox table of processed event ids.
  5. Optional, mainly for learning: move the income or expense creation to a consumer of the event,
     now safe thanks to 3 and 4. The trade-off is eventual consistency: right after emitting, the
     income can take a moment to show up.
  6. Idempotency keys on `POST /invoice` and `POST /invoice/receive`: the client sends a key per
     attempt; a repeated key returns the first result instead of emitting again.
  7. Safety nets: retries with exponential backoff (today a failed event is re-queued at once), a
     reconciliation command that finds invoices without income or PDF and fixes them, and Redis
     persistence (AOF and a volume).
  Note: compensating by deleting the invoice when a later step fails is not an option here.
  Spanish invoices must be numbered without gaps, and an emitted invoice is corrected with a
  rectifying invoice, not deleted. Recovery has to go forward (retry until done), not backward.
  Open question: is step 5 worth it for this app, or is the transaction (step 2) enough, keeping
  the queue for side effects outside the database (PDFs, emails)?

- **Business page: data shown read-only, edited on demand.** Size: small. Today `BusinessPage`
  opens straight into an editable form, so a stray keystroke and a save change a customer's tax
  data (which adds a new `TaxIdentity`). Show the data as a static card (name, tax name, tax
  number, address, language) with an edit icon; the icon switches the card to the current form,
  with Save and Cancel, and back to the card after saving. Frontend only.
  Open question: the same treatment for the own tax data in the settings page (`TaxDataForm`)?

- **Customers list: invoicing summary per business.** Size: small to medium. In
  `BusinessesPage`, three more columns: date of the last invoice, number of invoices and total
  invoiced. Today `GET /business` returns only the business and its current tax identity.
  Computed in the query (invoices belong to a business through the `TaxIdentity` they were issued
  with, so every tax identity of the business counts), added to each item as `last_invoice_date`,
  `invoice_count` and `invoiced_cents`, not stored. Sortable columns would make it useful to find
  the best or the dormant customers.
  Open questions:
  - Total with VAT (what the customer paid) or the base (what counts as income)? Proposal: the
    base, as incomes are.
  - The list mixes customers and suppliers: for a supplier, count the invoices received from it
    (total spent), or show the columns only for emitted invoices? Possibly a customers / suppliers
    filter.
  - All time, or the selected period (year)?
  Shares its numbers with the customer stats below: compute them in one place.

- **Customer stats and last invoices on the customer page.** Size: medium. Asked 2026-12-24.
  On `BusinessPage`, for a customer:
  - Stats: total invoiced this year, total invoiced all time, mean invoice amount, invoice
    frequency, and mean time from emission to payment.
  - The customer's last invoices (number, date, amount, payment status), each linking to its
    invoice page, and a link to all of them in the incomes list filtered by that customer.
  Today `GET /business/{id}` returns only the business and its current tax identity, and the
  incomes list filters by customer only within the selected period. Computed from the invoices,
  not stored, counting every tax identity of the business (as in the customers list item
  above). Probably `GET /business/{id}/stats` and `GET /invoice?customer={id}&limit=10`,
  following the one-resource-per-path and filters-in-the-query conventions.
  Open questions:
  - Base or total with VAT? Proposal: the base, as incomes and the customers list item.
  - Invoice frequency: mean days between consecutive invoices, or invoices per month? Over all
    time, or the last 12 months, so an old pattern does not hide a recent change?
  - Time to payment: only paid invoices count, from invoice date to `paid_on`, in days. Show the
    unpaid ones apart (how many, how much, the oldest), which says more about a slow payer than
    the mean does.
  - How many last invoices: 5, or 10?
  - For a supplier, the same from received invoices (spent this year, all time, …), or nothing
    for now?

- **Emitted invoice PDFs stored as attachments.** Size: medium. Asked 2026-12-24. A received
  invoice's PDF is an attachment of its expense; the PDF of an emitted invoice is the same kind of
  file, but the worker writes it to `FILE_DIRECTORY` (`api/tmp/<account>-<number>.pdf`, 146 files
  in dev) and `GET /invoice/{number}/pdf` reads it from there. Instead: the worker saves it as an
  attachment of the invoice's income (emitting creates one), and the endpoint serves that
  attachment, still answering 409 until it is rendered. Also takes the PDFs out of `api/` (see
  the `ops/prod.conf` item in *Later*). Needs: incomes taking attachments (the code already
  works on transactions; only routes are missing), and a one-off command that moves the existing
  files into the attachments volume with their rows, and is safe to run twice.
  A new render replaces the existing PDF instead of adding another (decided 2026-12-25), so the
  rendered PDF has to be told apart from uploaded files (e.g. a `source` column, rendered or
  uploaded).
  The account logo and other documents that belong to no transaction are a different thing and
  stay out of this (decided 2026-12-25): handled on their own, reusing what fits (type checked
  from the content, the storage) once that is evaluated.
  Open questions:
  - The rendered PDF kept from being deleted on the page, since nothing would render it again?
  - Its name: `<number>.pdf` as today's download, or the custom filename item?

## Later

- **`ops/prod.conf` serves every file under `api/`.** Size: small. Not urgent: nothing is deployed
  with it (production is a local laptop running the Docker stack). It sets `root /api` with
  `try_files $uri`, so any existing file is served as-is: `/.env` (database password, JWT signing
  key), `/tmp/<account>-<number>.pdf` (any account's invoice, without logging in), uploaded logos,
  `composer.json`. Fix: an empty public root, or route everything to `index.php`.
  Where it comes from: `user_data.sh` (December 2022, `9a9e0697`) set up an AWS Ubuntu instance,
  installing nginx and PHP-FPM and downloading this file from GitHub as nginx's default site.
  Open question: is that setup still wanted? If not, delete both files instead of fixing the
  config.

- **Income categories (B2B, B2C, events, …).** Size: medium. To see how each area of sales grows,
  like expense categories do for costs (expense tracking, part 5). The list is not settled yet.
  Plan: an `IncomeCategory` enum next to `ExpenseCategory`, in the same `category` column (values
  unique across both); `Transaction` takes either and checks it matches its direction (today it
  refuses any category on an income); `PATCH /income/{id}` like the expense one; `GET /income`
  already returns `category`.
  Open question: required, with older incomes shown as uncategorized like expenses?

- **Orders and their delivery.** Size: large. Split off the payment status item: delivery belongs
  to what the customer ordered, not to the invoice. Record customer orders (customer, products,
  quantities, date), follow them until delivered (`delivered_on`), and emit the invoice from a
  delivered order instead of typing its lines again.
  Open questions:
  - One invoice per order, or several orders in one invoice (e.g. a monthly invoice per customer)?
  - Partial deliveries?
  - Services have nothing to deliver: are orders only for goods?
  - A delivery note (albarán) PDF, signed by the customer on delivery?
  - Stock: should orders and deliveries track it, or is that a separate concern?

- **Customer invoicing channel: how each customer gets their invoices.** Size: large, in three
  parts.
  Each customer has a preferred channel (email, WhatsApp, Telegram, Instagram, other) and the
  contact for it: an email address, a phone number (stored as `+34…`, E.164), or a username.
  Several contacts per customer are possible; one is the preferred one. Depends on customers per
  account (done: `business` table), where this data lives, with its fields on the customer page and
  in the invoice form when creating a customer.
  What each channel allows; the apps' rules limit what can be automated:
  - **Email:** can be fully automated (send the PDF attached from the invoice page, or on
    emitting). Needs a sending service (SMTP or a provider) and a sender domain set up so mail is
    not marked as spam (SPF, DKIM).
  - **WhatsApp:** sending automatically needs the WhatsApp Business Platform (Meta business
    verification, pre-approved message templates, a cost per conversation). Without it: a
    "Send via WhatsApp" button opening a chat with the customer (`wa.me/<number>`) with the text
    filled in, and the user attaches the PDF or sends a link to it.
  - **Telegram:** a bot can only message people who started a chat with it first, so the customer
    would have to opt in once. Otherwise the same "open the chat" approach (`t.me/<username>`).
  - **Instagram:** the messaging API only answers people who wrote first, within 24 hours, so in
    practice it is manual: open the profile, send it yourself.
  - On phones, the browser's share sheet (Web Share API) can hand the PDF file itself to any app
    (WhatsApp, Telegram, Instagram…). Probably the most useful option for the non-email channels.
  Proposed parts:
  1. **Contact data:** channel and contacts per customer, validated (email format, phone number).
  2. **Sending helpers:** on the invoice page, a "Send" action for the customer's channel: email
     sent by the app, a share sheet or "open chat" for the rest. Message text in the customer's
     language (done: `business.language`).
  3. **Sent record:** when and how each invoice was sent ("sent by email on 2026-12-01"), shown
     with the payment status.
  Open questions:
  - Should the app send emails itself (needs the sending setup above), or is opening the mail app
    with everything filled in (`mailto:`) enough to start?
  - Sharing a link instead of the file needs a public link to the PDF: a signed link that expires,
    since invoices hold personal data. OK, or files only?
  - Which channels besides these four?
  - Customers' emails and phone numbers are personal data (GDPR) when the customer is a person:
    only what is needed, and deleted with the customer.

- **Business contact details on the invoice PDF.** Size: small to medium. Email, phone and website
  as account settings, like the IBAN: edited in the settings page, read from the account when
  rendering (not stored on the invoice), each printed only when set.
  Comes with a refactor: the renderer already takes the IBAN and the logo next to the invoice
  (`InvoiceRendererInterface`), so instead of a fourth argument, group what the account adds to
  the document in one value object (e.g. `Letterhead(?Iban, ?Logo, ...)`), built in
  `RenderInvoiceUseCase`. Not in the aggregate: these are account data read at render time, not
  part of the invoice. Do the same with whatever other parameter reaches the renderer first.
  Open questions: which details (email, phone, website, social media)? Printed in the emitter
  block or in a footer?

- **Custom invoice PDF filename.** Size: small to medium.
  The downloaded PDF is always `invoice-<number>.pdf`; people file invoices with their own naming
  (e.g. `2026-11-28-Atomic Garden-2026-00087.pdf`, or just the number). The account sets a filename
  pattern in its settings, with placeholders, and a preview of the result for a sample invoice.
  Today the name is built twice: the API's `Content-Disposition` (`GetInvoicePdfController`) and
  the frontend's `link.download` (`downloadInvoicePdf.ts`), and the frontend one wins. Build it
  only in the backend, and have the frontend use the name from `Content-Disposition`. The file
  stored on disk keeps its internal name (`<account>-<number>.pdf`).
  Placeholders: `{number}`, `{date}` (invoice date, `YYYY-MM-DD`, so files sort by date),
  `{customer}` (business name), `{customer_tax_name}`, `{year}`, `{quarter}`. Default pattern:
  `invoice-{number}`, the current name.
  Filenames must be safe on every system: remove `/ \ : * ? " < > |`, trim spaces and dots, cap
  the length, and keep accents (sent with `filename*`, RFC 6266) with an ASCII fallback.
  Open questions:
  - "Timestamp": the invoice date, or the moment of the download? (Proposal: the invoice date; a
    download time changes every time you download the same invoice.)
  - "Business name": the customer's, or your own business's (useful if you run several)?
  - Should the word "invoice" follow the customer's language (`factura-…`) once the customer
    language feature exists? It would be a `{doc}` placeholder.

- **Search invoices by line concept.** Answers "what did I charge customer X for product Y" without
  opening invoices one by one. Needs the lines in the search (backend filter or a dedicated
  endpoint).
- **"All years" in the invoice list.** The customer filter only searches the selected period
  (default: current quarter), so finding an old price means switching years.
- **Received invoice data read from its PDF.** Size: medium to large. Received invoices often
  have many lines, all in a PDF (or a photo of a ticket); typing them is slow. Read the supplier's
  tax ID and name, the invoice number and date, and the lines or the base and VAT per rate from the
  file, and pre-fill the received invoice form with them, always for review: nothing is saved
  without the user checking it. Two ways: the PDF's text with rules (private and cheap, but each
  supplier's layout differs, so it breaks easily), or an AI model that reads PDFs and pictures
  (e.g. the Claude API; any layout, photos too, a small cost per invoice). First step, before any
  interface: a CLI command that reads one PDF and prints the extracted data, run on a handful of
  real invoices to see how often it gets everything right. Shares the upload with part 3 of
  expense tracking (attachments).
  Open questions: whether sending supplier invoices to an outside service is acceptable; the API
  key (who provides it, kept in `api/.env`); lines as on the invoice or one per VAT rate (see the
  totals by VAT rate idea).
- **Received invoices: their own detail page.** `/invoice/{number}` only finds emitted invoices.
  Received invoice numbers are chosen by each supplier and can collide, so they need another
  identifier (supplier + number, or an id). With it, a received invoice can be marked paid or
  unpaid after it is recorded: today `paid_on` can only be given when receiving it.

- **Income tax withholding (retención de IRPF) on invoices.** Size: medium to large. A
  withholding rate per invoice, applied to the base and subtracted from the total paid: total =
  base + VAT + surcharge − withholding. Per invoice, not per line. Same shape as the equivalence
  surcharge item; worth designing both together.
  - Received invoices: the business sometimes pays professionals whose invoices carry a
    withholding (usually 15%, or 7% in their first years). It pays them base + VAT − withholding,
    and owes the withheld amount to the Tax Agency: forms 111 (quarterly) and 190 (annual).
  - Emitted invoices: customers who withhold from the business; reduces the form 130 payments.
  - A type next to the rate, since it decides the form: professional services (111, 190) or rent
    (115, 180). Rent does not apply today (no premises rented), so only professional services
    for now.
  - The expense stays the base amount: the withholding is owed to the Tax Agency, not a lower cost.

### Tax Agency forms

A page per form and period that lists every box (casilla) the user has to fill in on the Tax
Agency's website: its number, its official label, the value, and how the value was obtained (which
invoices and transactions add up to it, with links). It is a guide for filling the forms in, not a
filing: nothing is sent to the Tax Agency.

Open questions for all of them:
- Decided (2026-12-11): **the business is a self-employed person (autónomo) in normal direct
  estimation (estimación directa normal)**, filing form 130 quarterly. Not a company, so corporate
  tax (forms 200 and 202) does not apply; not in modules, so no form 131. Fixture data still uses
  "Moixa Brewing SL".
  - Hard-to-justify expenses (gastos de difícil justificación) do not apply: that allowance is
    only for simplified direct estimation. It is a flat percentage of the net profit with a yearly
    cap (5% and €2,000 for years; reported as 10% and €3,000 for 2026, not verified in the BOE),
    with no expenses behind it. If the business ever moves to simplified direct estimation, it
    goes into the form 130 and annual return guides, with the rate and cap kept per year.
- Should the page also produce the Tax Agency's import file where one exists (as the 303 code
  tried), or is the guide enough?
- Each form's boxes are checked against the Tax Agency's instructions for the year before it is
  built, and kept per year, since box numbers and rules change.

- **Tax forms foundation.** Size: medium. Everything the form pages share: period selector
  (quarter or year), totals by period, by VAT rate and by contact from invoices and transactions, a
  "box" component (number, label, value, copy button, "where does this come from"), per-year box
  definitions, and warnings when data is missing (e.g. an invoice without VAT rate).
  Today: `POST /form/303` exists, but its value inputs are typed by hand (`Manual303FormUseCase`,
  accrued VAT fixed at 21%), and `TA303FormRenderer` has no implementation or DI binding, so the
  endpoint cannot work. Replaced by this.
- **Form 303: quarterly VAT return.** Size: medium. Accrued VAT from emitted invoices, by rate
  (21%, 10%, 4%, plus 0%/exempt), equivalence surcharge collected, deductible VAT from received
  invoices (as far as known, a total base and VAT split by current purchases and capital goods,
  not by rate; the split by rate is for the received invoices record book and form 390); result,
  compensation of previous periods' credit. Needs: received invoices with VAT per
  line (expenses item), equivalence surcharge item. The only form with all its basic data almost
  available today.
  Capital goods (bienes de inversión): received invoices need a flag for them against current
  purchases. Likely per line, next to the VAT percent, since one invoice can mix a machine with
  ordinary supplies, and editable after receiving the invoice. Invoices received before the flag
  exists will need a review.
- **Form 390: annual VAT summary.** Size: medium, once 303 exists. The four quarters of 303 added
  up, by rate, plus the year's total operations. Mostly the 303 totals for the whole year. Open:
  check whether this taxpayer is exempt from filing it.
- **Form 130: quarterly income tax prepayment (self-employed).** Size: medium. Year-to-date income
  minus deductible expenses, 20% of the result, minus income tax withheld by customers, minus the
  previous quarters' payments. Needs: deductible expenses (expenses item, likely with categories),
  income tax withholding on emitted invoices (see below). Filed quarterly today. Only deductible expenses count: the
  deductible flag of expenses (expense tracking, part 6).
- **Form 111: quarterly income tax withheld from others.** Size: medium to large. Income tax the
  business withheld when paying professionals (their invoices carry a withholding, e.g. 15%) and
  employees' wages, to be paid to the Tax Agency. Needs: withholding on received invoices; payroll
  is not in the app at all. Open: are there employees, or only professionals' invoices?
- **Form 190: annual summary of withholdings.** Size: medium, once 111 exists. Every person the
  business withheld income tax from during the year, with their tax ID, amounts paid and withheld,
  and key. Needs: per-contact totals (contacts per account) and the 111 data.
- **Form 347: annual operations with third parties.** Size: medium. Every customer and supplier
  with whom the year's operations exceed €3,005.06 VAT included, with their tax ID and the total per
  quarter. Excludes operations already reported elsewhere (e.g. with withholding, in form 190).
  Needs: contacts per account (customers and suppliers), received invoices.

New dependency found: **income tax withholding (retención de IRPF) on invoices**, emitted (if the
customer withholds, common for professionals) and received (professionals you pay). Forms 130, 111
and 190 need it; no invoice has it today. It is its own item, next to the equivalence surcharge
one, and works the same way (a rate per invoice, subtracted from the total instead of added).

## Ideas

- **Bilingual invoices.** Invoices may be issued in Catalan or English, but the tax agency can ask
  for a translation. Check whether Spanish plus the customer's language is preferable.
- **The app's own interface in other languages.** English only today; i18next is already in place.
- **Embedded PDF preview on the invoice page.** Works on desktop (blob in an iframe); iOS Safari
  shows only the first page and Android Chrome does not render it. Needs a "still generating" state
  (409).
- **Plural resource names (`/invoices`, `/users`).** What most API style guides ask for; only worth
  doing for the whole API at once.
- **`vat_percent` is serialized as `21.0`.** Fine for the frontend; integers would be cleaner for
  other clients.
- **Received invoice by totals per VAT rate.** A mode of the received invoice form for invoices
  with many lines: one overall concept and a base for each rate (21%, 10%, 4%, 0%), saved as one
  line per rate. No model change: form 303 and the received invoices record book need base and
  VAT per rate, not the supplier's lines. Caveat: VAT is computed from the base, so it can differ
  by a cent or two from a supplier that rounds per line. Kept as an idea for now: lines are
  entered one by one (decided 2026-12-18).
- **Makefile tidy-up.** `make help` prints a placeholder, and `make render/<number>` has account id
  22 hard-coded. Question: is 22 your own account on purpose?

## Done

- feat: sales without an invoice in the app: "New income" offers an invoice to a customer or a
  day's or event's sales (a base per VAT rate, VAT and total shown as you type); the incomes list
  shows them next to the invoices, found by concept too, and opens them at `/incomes/{id}`, with
  their lines per VAT rate. Step 3 of incomes without an invoice to a customer
- `37dcfc3d` feat: simplified invoices in the API: `POST /invoice` with `kind: simplified` records a day's or
  an event's sales (lines per VAT rate, no customer nor number) and its
  income, paid on its date; `GET /invoice` lists them with their kind, income and concept, and
  `GET /income/{id}` returns an income with its invoice. Step 2 of incomes without an invoice to a
  customer
- `6f2f390c` feat: "Invoices" is "Incomes" in the app: the menu, the list at `/incomes` and the new invoice
  form at `/incomes/new`, the old links redirecting; an invoice's page stays at
  `/invoices/{number}`. Step 1 of incomes without an invoice to a customer
- `ac2c8e37` docs: **expense tracking closed** (2026-12-25): all seven parts done, their entries below
  (merge into `transaction`, received invoices like emitted ones, attachments, frontend,
  categories, deductible flag, usability fixes). Decisions later items rely on:
  - Incomes and expenses are rows of one `transaction` table with a `direction`, amounts VAT
    excluded (the base), never signed; the invoice behind one, if any, by `invoice_id`.
  - VAT lives only in invoice lines, emitted and received alike; the breakdown per rate is
    computed by grouping them. An expense without an invoice has no VAT (only deductible with
    an invoice); a ticket with the account's tax number is a simplified invoice, recorded as a
    received invoice with its supplier.
  - Every received invoice is domestic: EU suppliers charge Spanish VAT, so no VAT regime per
    invoice and no form 349. All VAT on expenses is fully deductible: no percentage per line.
  - Categories (production, fixed, material, research & innovation), one per expense, required;
    business categories, not tax ones (capital goods and fixed assets are separate flags).
  - Deductible for income tax: a flag per expense with an optional reason, chosen by the user;
    tax form totals leave non-deductible expenses out, the real profit counts them.
  - Attachments belong to a transaction (only expenses have routes so far), stored in the
    `attachments` volume.
- `92f2d925` feat: a paperclip in the expenses list on the expenses with files, saying how many on hover
  (`attachment_count` in `GET /expense` and `GET /income`). Asked 2026-12-25
- `5d7da51c` feat: files picked in both new expense forms, uploaded right after the expense is saved; when
  some fail, the expense's page opens to add them again (`POST /invoice/receive` returns the
  `expense_id`). Part 3 of expense tracking
- `0fc7caea` feat: attachments: PDFs and pictures (JPEG, PNG, HEIC) on each expense, up to 10 MB each, shown
  or downloaded, added and deleted on its page. Part 3 of expense tracking
- `65ac65f2` feat: the expense page shows the lines of its received invoice with its totals (`GET /expense/{id}`
  returns the whole invoice), and links its supplier to the business page; the invoice page links
  its customer the same way (`counterparty_id` on invoices). Asked 2026-12-24
- `da95862c` feat: VAT and total of each expense in the expenses list (no VAT without an invoice), and the
  totals of the expenses shown below it, as in the invoices list. Asked 2026-12-24
- `bf74adb3` feat: expenses list filters: the period (year and quarter, sent to `GET /expense` as `from`
  and `to`, the current quarter by default), supplier, category, deductible or not, and a search
  by concept. The period picker is shared with the invoices list. Part 4 of expense tracking
- `d7c419cc` feat: a page for each expense, opened from its row in the expenses list, with its supplier
  and invoice number, amount, payment status and deductibility, where the category is changed
  (`GET /expense/{id}`). The list shows the category as text, uncategorized in red. Part 4 of
  expense tracking
- `5c3054f5` feat: a concept of its own for an expense with a received invoice, required by
  `POST /invoice/receive` and the received invoice form, and saved as the expense's description
  instead of the generated "invoice <number> from <supplier>". Part 7 of expense tracking
- `cb88899b` feat: the new expense page opens on "With an invoice", the usual case. Part 7 of
  expense tracking
- `413fa87a` feat: expenses list columns in the order of the invoices list: date, supplier, concept,
  category, deductible, amount and status. Part 7 of expense tracking
- `3d2bddc9` feat: deductible flag of expenses for income tax, with an optional reason when not
  deductible: deductible by default with an invoice and not without one (also for the expenses
  recorded before, which need a review), accepted by `POST /expense`, `POST /invoice/receive` and
  `PATCH /expense/{id}`, asked by both expense forms and changed from the expenses list. Part 6 of
  expense tracking
- `e3e0112e` feat: expense categories (Production, Fixed, Material, Research & Innovation), required by
  `POST /expense`, `POST /invoice/receive` and both expense forms, returned by `GET /expense`
  (null for older expenses and for incomes), and set from the expenses list with
  `PATCH /expense/{id}`. Part 5 of expense tracking
- `0643a1a5` feat: form for an expense with a received invoice ("With an invoice" on `/expenses/new`):
  supplier picked from the saved ones or typed in, invoice number, date, payment date if paid,
  and lines with their VAT, like the emit form. Part 4 of expense tracking, third slice
- `ceb378a8` fix: a date typed into a date field (invoice and expense dates) is read as DD/MM/YYYY, as the
  field shows it, instead of month first: "05/12/2026" was saved as May 12
- `6e81ed20` feat: form for an expense without an invoice (`/expenses/new`: concept, amount paid, date),
  from a "New expense" button on the expenses page. Part 4 of expense tracking, second slice
- `a4b56978` fix: `POST /expense` and `POST /income` answer 400 to an amount that is not a whole number of
  cents greater than 0, a blank description or a date that is not YYYY-MM-DD, instead of saving
  it or failing with a 500
- `b0dc61d7` feat: expenses page in the frontend: date, concept, supplier, amount and payment status. `GET
  /expense` and `GET /income` return the latest first, each with its `invoice` (number,
  counterparty and payment date) or null. Part 4 of expense tracking, first slice
- `4e038c5e` feat: received invoices with several lines, each with its VAT percent, instead of one amount
  and a VAT amount (`POST /invoice/receive` takes `lines` like `POST /invoice`); the expense is
  the base of all lines, described as "invoice <number> from <supplier>". Part 2 of expense
  tracking
- `8fb3a20c` refactor: incomes and expenses merged into one `transaction` table with a `direction`, and one
  entity, repository, pair of use cases and pair of controllers instead of two of each; `/income`
  and `/expense` unchanged, except that `POST /expense` now answers the created id like
  `POST /income`. Part 1 of expense tracking
- fix: the PHP image takes the host's uid (`UID` build arg, exported by the Makefile), so
  the API can write to `api/tmp` on hosts whose user isn't 1000, such as the GitHub Actions runner
- `8160c344` feat: invoice PDF in the customer's language, or else the account's default
  (Spanish, Catalan, English): texts in `InvoiceTemplate/translations`, dates and amounts in
  `LocalizedFormatter`. The language is read when rendering, not stored on the invoice: changing
  it leaves the PDFs already rendered as they are, unless the CLI command renders them again
- `5e32a388`, `9f3adefb` feat: default invoice language in the account settings, and an optional one
  per customer (business page, and the invoice form when the customer is new, because the PDF is
  rendered right after emitting)
- `ebbeec4d`, `af8b800c`, `6f6c9455`, `ef2d2145`, `880ec04e`, `3928ccb5`, `34bec7e4`, `f3f64820`,
  `64a1d4d4` feat: customers and suppliers as businesses of the account, editable, the own one
  included. Their tax data are `TaxIdentity` rows that are never edited: a change adds a row, the
  latest is the current one, and invoices keep the one they were issued with
- `fb2432c4` feat: payment status in the frontend (paid / unpaid badge and an all / unpaid /
  paid filter in the invoice list; payment section on the invoice page to mark it paid on a
  date, today by default, or unpaid)
- `55901eee` feat: payment status in the API (`paid_on` on `invoice`; `PATCH /invoice/{number}`
  marks an emitted invoice paid or unpaid; `paid=true|false` filter on the list; optional
  `paid_on` when receiving an invoice; a payment before the invoice date is rejected)
- `567a2bdc` fix: the invoice list (`GET /invoice`) returns only the invoices of the caller's
  account, emitted or received; it ignored the account and listed every account's invoices
- `b64cb142` fix: `api/index.php` only loads the bootstrap, which sends the response itself; it
  no longer calls `send()` on its return value, and no longer echoes an exception's message with
  a 200
- `c753be2c` fix: PHP warnings and notices become an `ErrorException` (`PhpErrorHandler`),
  answered as a 500 by `ErrorResponseFactory` instead of printed before the JSON;
  `display_errors` off for the API; in the worker they fail the event, which is retried and
  logged
- `1644fec9`, `03953e21`, `7cd50483` feat: equivalence surcharge per invoice line (rate
  matching the line's VAT, checked by the API; form switch and per-line dropdown, totals on the
  invoice page and the list; rate per line and total on the PDF, shown only when the invoice has
  any)
- `132794dd` fix: invoice numbers are unique per emitter (index, numbering retried on
  conflict, a received invoice saved twice at once answers 400)
- `487a4b18` fix: the invoice numbering restarts each year from the last number's year, not
  its date
- `f9997e97` fix: hide error details from responses outside DEV/TEST (`ErrorResponseFactory`),
  log them instead, and answer 500 when the exception code is not an HTTP error status
- `85c2827d` feat: business logo as an account setting (`PUT`/`GET`/`DELETE /account/logo`,
  settings page), printed on the invoice PDF from the account when rendering
- `483d24fd` feat: IBAN as an account setting (`GET`/`PATCH /account`, settings page), printed
  on the invoice PDF from the account when rendering, instead of hard-coded
- `1695d6b6` fix: GitHub Actions pipeline works with Compose v2 (Makefile detects
  `docker compose` or `docker-compose`), runs the whole test suite
- `14b29268` fix: return 405 with the allowed methods instead of 500 for an unsupported method
- `f6bf7659` fix: round invoice line VAT to cents instead of truncating
- `49295321` fix: load invoice lines in the order they were invoiced
- `d349bd79` feat: invoice detail endpoint, moved to `/invoice/{number}` in `8fb6b1cc`
- `af6fc0fb` feat: invoice page with its lines
- `19011cff` feat: filter the invoice list by customer
- `e52a21d4` feat: search previous customers by business name in the invoice form
- `a8588f9e` feat: invoice PDF download endpoint
- `7535e9b2`, `7ff5c65c`, `0ec564ef` fix: 0% VAT accepted, income without VAT, tax data set once
