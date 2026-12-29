# Quote and receipt PDF layout review

Local review, 29 December 2026. No staging/production records, migrations, credentials or issued PDF files were modified. No deployment or push was performed.

## Reproduction and specific cause

No actual client PDFs were attached to this request or found in the project. The before cases were regenerated with the existing `Pdf.php` from local commit `6a09836`, using exactly the same fictional snapshots as the after cases. These are renderer regression cases, not a claim that a particular client's PDF was inspected.

The old renderer combined:

- `header` padding-bottom 16pt and margin-bottom 24pt;
- client/event table margins of 20pt above and below;
- section headings with 20pt/16pt top margins and large line boxes;
- a total with margin-top 24pt, 18pt vertical padding and `page-break-inside: avoid`;
- the receipt amount placed after the client/event and payment details.

`page-break-inside: avoid` was correct for protecting the amount block, but the preceding accumulated height moved it to the next page. Short service lists had no equivalent group protection and could split.

There was also a Dompdf-specific multiplier: `FrameDecorator/Text::get_margin_height()` multiplies CSS line-height by measured font height / font size. Manrope's ascender/descender span is 2732 units in a 2000-unit em. The default font-height ratio 1.1 therefore turns the original 16pt CSS leading into approximately 24pt line boxes. This was confirmed by inspecting the installed renderer and font metrics, and by rasterizing the baseline PDFs.

## Applied correction

- Shared, compact two-column letterhead: brand at left, contact details at right. Existing Manrope and Cormorant fonts and restrained champagne/charcoal palette remain.
- A4 portrait; 16mm top/side and 18mm bottom margins. Body stays readable at 10.5pt rather than shrinking everything to force a page. Amounts are 28pt for quotes and 34pt for receipts. Dompdf font-height ratio is calibrated to 0.8; this changes line boxes, not glyph size.
- Explicit, consistent print leading and compact section spacing in a dedicated CSS resource.
- Compact services and deliverables share a ruled editorial layout. Six to ten short services flow down two columns in their existing order. Short lists stay together. Long lists fall back to breakable full-width sections; no fixed-height clipping containers.
- Quotes contain unpriced inclusions and exactly one prominent package total. Payment milestones retain labels/dates without additional amounts. Empty/whitespace-only terms are omitted. Internal tax-setup messages are not rendered on quotes.
- Receipts put the amount immediately below their identity. Receipt number and receipt issue date are in separate labelled cells; the recorded payment date remains separately visible with method and purpose. Empty Reference is omitted. No outstanding balance is added.
- Long terms start an explicit continuation page; lengthy details use breakable blocks because Dompdf cannot paginate a table cell safely. Later pages identify the document as continued and all pages show a folio. No scale-to-fit or font reduction loop is used.
- Logos are fitted within a bounded area while preserving their intrinsic aspect ratio.
- CSS tokens are resolved only inside the stylesheet, so literal client text such as `var(--doc-accent)` is preserved.
- Only the explicit whole-word photography-label typos `Enagement` and `Live Steaming` are corrected on new list saves. No names, existing rows, issued snapshots or stored PDF bytes are rewritten. Existing drafts require a deliberate edit/save; an issued quote requires the existing new-version workflow.

## Actual results

51 identical fictional snapshots were rendered with each renderer. The normal matrix includes every service count from 1 to 10, short/long client addresses, optional fields present/absent, and supplementary escaped-text, long unbroken name and logo cases.

| Case | Before pages | After pages |
| --- | ---: | ---: |
| Short quote, one service | 2 | 1 |
| Long address, ten services, terms, milestone and session | 3 | 1 |
| Quote with logo and full optional fields | 3 | 1 |
| Short receipt, no reference | 2 | 1 |
| Long-address receipt, reference and terms | 2 | 1 |
| Receipt with logo | 2 | 1 |
| Extensive multi-paragraph quote terms | 5 | 3 |
| Exceptionally long receipt address | 5 | 2 |
| Ten lengthy service descriptions | 3 | 2 |

All **48 normal cases are exactly one A4 page**. All receipt amounts are on page 1, including the long continuation case.

Independent PyMuPDF inspection passed for page trees/counts, A4 dimensions, printable text bounds, retained client/event and service/deliverable text, short-list grouping, optional omissions, one amount, both receipt dates, continuation labels and no blank pages. All eighteen long-term paragraphs were retained. This tool is temporary local review tooling, not an application/Composer dependency.

PHP checks:

- Business and PDF suite: **62 tests / 529 assertions passed**.
- Phase 0 security/gallery/upload/QR regression suite: **72 tests / 735 assertions passed**, isolated SQLite fixtures.
- History regression explicitly checks that stored issued quote/receipt PDF bytes, original label spelling and audit history are returned unchanged. No financial calculation or issuance/authentication code was changed.

Hallmark principles were applied to the existing brand rather than introducing another theme. Its CSS source check reported **0 FAIL, 1 WARN**: browser `text-wrap: balance` is absent because Dompdf does not implement it. The warning is not a PDF defect; headings were inspected in the actual PDF output. The browser render tier reported no HTML target, so no browser-render pass is claimed. Actual PDF rasterization and visual inspection were used instead. In-thread finish review inspected the dense quote, receipt, logo and continuation outputs; no remaining clipping or normal-content page split was found.

## Review artifacts

Generated files are deliberately ignored by Git under `artifacts/pdf-layout/`:

- `before/` and `after/`: the 51 PDFs, corresponding HTML and identical `cases.json` inputs.
- `page-counts.json`: per-case before/after counts and pages containing the amount.
- `after/quote-long-full-10-page-1.png`: the dense normal quote.
- `after/receipt-long-full-page-1.png`: the full normal receipt.
- `after/quote-with-logo-page-1.png` and `receipt-with-logo-page-1.png`.
- `after/quote-continuation-page-2.png`, `quote-continuation-page-3.png`, and `receipt-continuation-page-2.png`.

Reproduce locally from the repository root:

```powershell
php -d extension=sqlite3 -d extension=gd scripts/render-business-pdf-cases.php before 6a09836
php -d extension=sqlite3 -d extension=gd scripts/render-business-pdf-cases.php after

# Point PYTHONPATH at your local review installation of PyMuPDF.
python scripts/check-business-pdf-layout.py

php -d extension=sqlite3 -d extension=gd backend/vendor/phpunit/phpunit/phpunit -c backend/phpunit-business.xml --no-progress
php -d extension=sqlite3 -d extension=gd backend/vendor/phpunit/phpunit/phpunit -c backend/phpunit-security.xml --no-progress
```

## Files changed for this review

Runtime:

- `backend/app/Libraries/Business/Pdf.php`
- `backend/app/Resources/business-documents/document.css` (new; must accompany Pdf.php)
- `backend/app/Libraries/Business/Records.php` (new-save label corrections only)

Tests and tooling:

- `backend/tests/business/BusinessFlowTest.php`
- `backend/tests/business/PdfCases.php` (new)
- `backend/tests/business/PdfLayoutTest.php` (new)
- `scripts/render-business-pdf-cases.php` (new)
- `scripts/check-business-pdf-layout.py` (new)
- `scripts/package-private-business.py` (includes the new required CSS directory; no archive regenerated)
- `.hallmark/log.json` and this report.

## Limits and deployment review

- Existing issued PDFs intentionally keep their old appearance and exact bytes. Updating this renderer affects draft downloads and newly issued documents only. Do not update issued database blobs to restyle an old document. Existing receipts have no reviewed replacement/void workflow; preserve them until that business process is designed.
- The one-page result is verified for these normal-content fixtures, not unlimited text. Numerous sessions, long business details, long verified payment instructions, large lists or extensive terms can legitimately continue. Font sizes and margins remain fixed, with no clipping fallback.
- Linux/Hostinger PHP 8.2 and the actual business logo/client examples remain to be checked on staging after review; the local tests used PHP 8.1.25 and Dompdf 3.1.6. No real client records were read for this task.
- No schema migration, Composer dependency update, route, API contract, authentication, financial amount, public gallery, Admin UI or deployment workflow change is needed for this layout patch.
- The packaging helper now includes `app/Resources/business-documents/`. The earlier uploaded `6a09836` archive remains unchanged and does not contain this fix. Do not deploy only Pdf.php without its CSS. Stop here for review before preparing a new release or deploying.
