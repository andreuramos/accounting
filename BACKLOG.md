# Backlog

Most important first within each section. Each item: what and why, then open questions.

## Next

- **Hide stack traces from error responses outside DEV/TEST.** The catch-all in
  `api/config/bootstrap.php` returns the exception class, message and full stack trace as the
  response body, which exposes file paths and internals in production. Use
  `App\Infrastructure\Environment::current()` to keep the details in DEV/TEST and answer a plain
  "Internal server error" otherwise, logging the details instead. Changes how every unexpected
  error looks, so its own commit. Also: `getCode() ?? 500` never falls back for a code of 0.

## Later

- **Search invoices by line concept.** Answers "what did I charge customer X for product Y" without
  opening invoices one by one. Needs the lines in the search (backend filter or a dedicated
  endpoint).
- **"All years" in the invoice list.** The customer filter only searches the selected period
  (default: current quarter), so finding an old price means switching years.
- **Received invoices: their own detail page.** `/invoice/{number}` only finds emitted invoices.
  Received invoice numbers are chosen by each supplier and can collide, so they need another
  identifier (supplier + number, or an id).

## Ideas

- **Embedded PDF preview on the invoice page.** Works on desktop (blob in an iframe); iOS Safari
  shows only the first page and Android Chrome does not render it. Needs a "still generating" state
  (409).
- **Plural resource names (`/invoices`, `/users`).** What most API style guides ask for; only worth
  doing for the whole API at once.
- **`vat_percent` is serialized as `21.0`.** Fine for the frontend; integers would be cleaner for
  other clients.
- **Makefile tidy-up.** `make help` prints a placeholder, and `make render/<number>` has account id
  22 hard-coded. Question: is 22 your own account on purpose?

## Done

- `14b29268` fix: return 405 with the allowed methods instead of 500 for an unsupported method
- `f6bf7659` fix: round invoice line VAT to cents instead of truncating
- `49295321` fix: load invoice lines in the order they were invoiced
- `d349bd79` feat: invoice detail endpoint, moved to `/invoice/{number}` in `8fb6b1cc`
- `af6fc0fb` feat: invoice page with its lines
- `19011cff` feat: filter the invoice list by customer
- `e52a21d4` feat: search previous customers by business name in the invoice form
- `a8588f9e` feat: invoice PDF download endpoint
- `7535e9b2`, `7ff5c65c`, `0ec564ef` fix: 0% VAT accepted, income without VAT, tax data set once
