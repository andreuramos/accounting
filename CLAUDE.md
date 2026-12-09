# Accounting

Invoicing and tax bookkeeping for a small business (Spain): emit and receive invoices, incomes and
expenses, VAT form 303. Domain terms are in `Glossary.md`.

**Planned work lives in `BACKLOG.md`.** Read it at the start of a session; when something is done,
move it to *Done* with its commit hash, in the same commit as the change.

## Stack

- `api/`: PHP 8.1, no framework: Symfony Routing + HttpFoundation + Messenger, PHP-DI, Phinx
  migrations, MySQL, Predis, JWT auth (firebase/php-jwt). Dompdf + Plates templates render invoice
  PDFs.
- `worker` service (`api/config/worker.php`): consumes Redis events, e.g. renders the PDF after an
  invoice is emitted, so a PDF can be missing for a few seconds (the API answers 409).
- `front/`: Vite + React + TypeScript, Mantine UI, TanStack Query, react-router, i18next (English
  only, `front/src/i18n/locales/en.json`), Vitest + Testing Library.
- nginx serves the frontend at http://localhost:8080 and the API under `/api/`.

## Layout

`api/src` follows DDD / hexagonal layers:
- `Domain/`: entities, value objects (`Money` in integer cents, `Percentage`, `InvoiceNumber`),
  repository and service interfaces, domain exceptions.
- `Application/UseCase/<Name>/`: one `<Name>UseCase` (invokable) + `<Name>Command` per use case.
  `Application/DTO/` builds API responses (`ExposableInvoice`).
- `Infrastructure/`: controllers (extend `AuthorizedController` for logged-in endpoints), MySQL
  repositories, services. Interfaces are bound in `api/config/definitions/interfaces.php`.
- Routes: `api/config/routes.php`. Request dispatch and error-to-status mapping:
  `api/config/bootstrap.php`.

## Commands

Everything runs in Docker through the Makefile (it includes `api/.env`):

- `make up` / `make down`. First run: `make init-be && make migrate`.
- `make test` runs all of the following:
  - `make test-static`: phpcs PSR-12 on `api/src`.
  - `make test-unit`: PHPUnit unit suite.
  - `make test-front`: frontend typecheck + Vitest.
  - `make test-integration`: brings up a throwaway stack (`docker-compose.test.yml`, ENV=TEST),
    migrates, runs the integration suite, removes it. Takes about a minute.
- `make migration name=Foo`, `make migrate`.

## Conventions

- API: singular resources (`/invoice`, `/user`); one resource by path variable
  (`/invoice/{number}`, `/invoice/{number}/pdf`); filters in the query string. Amounts are integer
  cents (`*_cents`). Invoices are identified by number within the user's account.
- Tests come with every change: unit tests with Prophecy for use cases, integration tests through
  HTTP (`api/tests/Integration`, extending `EndpointTest`), and page tests on the frontend with a
  mocked API (`front/src/test/utils.tsx`).
- No comments or docblocks unless the code can't say it itself: clear names and types come first.
  Comment only non-obvious reasons (a workaround, a surprising constraint), never what the code does.
- Commits: conventional commit messages (`feat:`, `fix:`, `refactor:`, `test:`, `build:`). Split
  work into logical commits; each bug fix in its own commit, apart from features.
- Run `make test` after every change, and never propose a commit while any test fails: fix it
  first, or say plainly what fails and why before asking.
- Before committing, show the diff and the full changed code, propose the message and wait for the
  go-ahead.
- Don't stage changes before that review: leave them unstaged until the commit itself.
