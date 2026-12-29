# Private business workflow — local review

Prepared 29 December 2026. No staging or production database was accessed or migrated for this work. No deployment is included in this change.

## Scope and files

- `backend/app/Libraries/Business/`: fixed-point INR money, private clients/events/sessions/album links, document settings and logo versions, quote/invoice/receipt snapshots, payments and allocations, PDF rendering and schema definitions.
- `backend/app/Controllers/Api/Business.php`, `Config/Routes.php`, `Libraries/StaffPolicy.php`: authenticated private business APIs; named permissions are checked in the controller/library, including PDF access.
- `backend/app/Commands/InstallPrivateBusiness.php` and migrations ending `000006`, `000007`, `000008`: separate, targeted installation stages. No legacy migrations are run. No automatic grants.
- `backend/composer.json`, lockfile and corresponding tracked vendor files: Dompdf 3.1.6 plus dependencies. This repository already tracks vendor; the matching runtime files are included. Dompdf is LGPL-2.1; bundled dependencies retain their licences.
- `backend/app/Resources/business-fonts/`: existing Manrope and Cormorant fonts converted to static TTF for PDF embedding, with OFL licences.
- `components/business-workbench.tsx`, `app/admin/business/` and the clients, events, payments, business-documents and settings/business-documents pages: private Admin screens and A4 previews.
- `components/admin-sidebar.tsx`: capability-based links, with duplicate menu destinations suppressed. Existing navigation is preserved.
- `backend/tests/business/`, `phpunit-business.xml`, security test additions: isolated SQLite integration and concurrency tests. Test cleanup includes font cache files and releases PDF resources on Windows.
- `scripts/business-preview-server.cjs`, `scripts/test-business-browser.cjs`: localhost-only example fixtures and component checks. They do not implement real sign-in or forward requests to hosted services and are not deployed.
- `.hallmark/`: design provenance and review record. Screenshots and generated output are excluded.

## Behaviour and integrity

Client/event prices are independent of catalogue packages. Services and deliverables are text lists, with a single package amount; structured service prices are rejected. Quote previews/PDFs have one prominent total and no per-service pricing. Quote payment milestones show dates and labels without additional amounts. Issued documents store immutable snapshots and PDF bytes. Acceptance records history; revisions create a new draft. Later settings, logo, client or catalogue changes cannot rewrite issued documents.

Money is validated as decimal strings and stored/calculated in integer paise. A transaction holds the existing staff-security lock and the business lock, rechecks the actor's current permissions, reserves numbering and writes audit/idempotency records. Retrying the same actor/operation/key/body returns the original result; a changed body with that key is rejected. Payments are recorded once; allocation does not create another payment. Duplicate non-empty payment references and over-allocation are rejected. Audit-write failure rolls the transaction back. Database triggers protect issued document fields, payment records, operation records and audit/history rows.

Financial records and PDFs are private API data, not static page data or public uploads. PDFs disable PHP, JavaScript and remote resource loading. Logo uploads accept verified PNG/JPEG bytes and re-encode them into versioned private storage. Font registration must succeed before a PDF can be issued.

## Permissions

Existing Phase 0 Owner authority remains unchanged. No role is inferred from a name or assigned by this module. Review existing Owner membership before using financial data.

| Capability slug | Meaning | Suggested assignment, requiring explicit Owner review |
| --- | --- | --- |
| business-clients | Read/create/update private clients | Owner; Manager as needed |
| business-events | Read/create/update events, sessions, album links | Owner; Manager; Editor/Photographer read only as appropriate |
| business-quotes | Create/update quotes and record acceptance | Owner; explicitly authorized Manager |
| business-documents | Read private document amounts, snapshots and PDFs | Owner; authorized Manager/Accountant only |
| business-finance-read | Read payments, event amounts and balances | Owner; Accountant; explicitly authorized Manager |
| business-payments | Create payments and allocations | Owner; explicitly authorized Accountant |
| business-issue | Create invoice drafts, issue documents/receipts | Owner; explicitly authorized finance role |
| business-settings | Business details, logo, numbering, payment/tax settings | Owner only, regardless of grants |

Read/create/update use existing permission slugs. Issue and payment operations require CREATE and related document/finance read permissions where applicable. Editor/Photographer event responses omit agreed amounts and payment schedules. Do not grant document-read permission to someone who must not see document totals. This release has no internal cost or profit fields.

## Verification actually performed

| Check | Actual result |
| --- | --- |
| Next production compiler, type checks, static export | Passed; 280 pages, local API fixtures only. The generated `out/` embeds a fixture URL and MUST NOT be deployed. |
| Phase 0 security/regression suite | 72 tests / 735 assertions passed, isolated SQLite fixtures; existing guest/gallery/upload/QR tests included. |
| Business integration suite | 10 tests / 162 assertions passed, including permission denial, private PDFs, fixed-point amounts, snapshots, logo versions, advances/allocations, retries, rollback and database guards. |
| Concurrency | Two separate PHP processes against one temporary SQLite database: distinct numbers and duplicate payment delivered once. MySQL concurrency remains unverified. |
| Browser component checks | Passed at 390 and 1440 px: real component form requests and idempotency headers, confirmed fixture result, quote one-total/unpriced content, deep link/refresh, empty bank details, tax-unconfigured state, save-error feedback, focus, no horizontal overflow. These use mock API responses, not a live CI4/MySQL sign-in. |
| Hallmark rendered checks | Five routes (clients/events/documents/payments/settings), five screenshots per route: each reported 0 FAIL, 0 REFLEX, 0 WARN. In-thread visual review; existing Admin shell retained. Screenshot capture follows the inner scrolling Admin viewport, so it is not proof of every lower-page state. |
| Hostinger/MySQL/live finance operations | Not run. Required before approval for production. |

Existing Composer audit reported seven advisories across five pre-existing dependencies (firebase/php-jwt, phpunit/phpunit, predis/predis, symfony/filesystem and symfony/process). The new Dompdf dependency was not flagged. Resolve runtime exposure and plan a separate dependency update; do not treat a successful build as a security clearance.

## Deliberate first-release limits and business decisions

- Tax configuration starts unconfigured. Invoice issuance is blocked until the Owner explicitly chooses non-tax commercial documents. GST tax invoices are unsupported pending verified business/tax requirements; choosing non-tax mode is a business decision, not a tax determination by this app.
- Bank/UPI details start empty and appear only after Owner verification. Confirm the logo, default terms and document prefixes/next numbers before issuing anything. Numbering verification is required; counters cannot move backwards.
- One issued invoice per event. No credit notes, refunds, voiding or reversal flow yet. Do not record real financial transactions until this restriction and a correction process are accepted. Issued records cannot simply be edited/deleted to fix mistakes.
- Acceptance is recorded by authorized staff with a confirmation note; there is no public client-signature or email delivery portal.
- This release is quotes, receivables and receipts, not accounting: no expenses, vendors, GST calculations, profit reports or general ledger. No CSV export or automated payment gateway is added.
- Workspaces page each collection at 25 records; selectors use the current workspace page. Large-record lookup/search is a follow-up usability requirement.
- All business writes serialize behind a lock, including PDF generation. This prioritizes integrity over throughput; measure simultaneous issuance on MySQL before scaling.
- PDFs are stored base64 in the private database (maximum rendered PDF 8 MB). Verify database packet limits, backup size, PHP memory/time and font-cache disk capacity. Include the private logo store in backups; old logo versions must be retained for history.

## Controlled staging plan — only after review

1. Back up the staging database, backend files and private writable storage and prove restore on a disposable clone. Confirm staging uses its own database and an installed Phase 0 baseline. Never copy production `.env`, session keys, SMTP or bank details into fixtures.
2. On a disposable MySQL clone matching Hostinger, verify MySQL/MariaDB version, InnoDB, CREATE/ALTER/INDEX/REFERENCES/TRIGGER privileges, and the existing `albums.id` type. New linked IDs are signed INT: an unsigned or otherwise incompatible existing ID requires a reviewed targeted migration adjustment before installation. Do not convert existing tables automatically.
3. Verify private WRITEPATH is not web-accessible, with a direct HTTP denial check. Confirm existing protection for writable/logs/cache and business-logos/business-pdf-cache. Do not move private data into public uploads. Verify required PHP extensions (intl, mbstring, DOM, GD, fileinfo, MySQLi), trusted TLS and PHP 8.1+ compatibility.
4. Install the reviewed backend files and locked production dependencies on staging using the existing controlled backend release process. Preserve `.env`, uploads, writable data, old migrations and Phase 0 settings. Do not overwrite a whole backend directory from a development ZIP. GitHub Actions continues to exclude `/backend/` and is unchanged.
5. Check syntax and Composer platform requirements. In the staging backend directory run each check-only command, review its target, then explicitly apply that single stage:

   ```sh
   php spark business:install --stage clients
   php spark business:install --stage clients --apply
   php spark business:install --stage documents
   php spark business:install --stage documents --apply
   php spark business:install --stage payments
   php spark business:install --stage payments --apply
   php spark migrate:status
   ```

   Do not use `php spark migrate`, refresh or rollback. MySQL DDL is not transactionally rolled back: if a stage is partial, stop and reconcile/restore; the installer intentionally refuses to continue. It verifies table/history presence, not every column/trigger, so inspect the created schema and triggers explicitly.
6. Freshly sign in as Owner. Review/grant the named capabilities explicitly to test roles, not all staff. Set real verified business details, accepted terms, numbering and permitted document type. Omit payment details until verified.
7. Use fictional staging clients/events. Exercise anonymous/cross-role/revoked/disabled access on every private route and PDF. Verify no financial fields in gallery/public APIs. Recheck guest album login, direct URLs, QR, uploads and downloads unchanged.
8. Against MySQL, test parallel issuance, repeated keys and duplicate references, conflicting edits, over-allocation, audit failure rollback, partial installation recovery and immutable triggers. Issue/accept/revise a quote, issue an invoice, record an advance before the invoice and instalments after it, allocate once, download a receipt, and reconcile balance/credit manually. Check PDF output on Linux, multipage content, embedded fonts and retained logo versions.
9. After frontend review, push `develop` to build staging through existing Actions. The normal workflow build must use its configured staging URL; never upload this local fixture `out/`. Verify the generated routes, direct access, refresh, phone layout and authenticated data on staging.
10. Collect staging evidence and obtain a separate production review. No production command or automatic migration is authorized by this plan. Rollback requires a maintenance window and reviewed database/file restore; do not discard newly recorded financial entries.

The reviewed source may be committed to `develop` locally without running any installer. A push to `develop` automatically deploys frontend code; it does not install the private PHP module or its database tables.
