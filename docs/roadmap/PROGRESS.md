# Roadmap progress

Branch: `roadmap` (from `main`). Scope: P1–P19 (Phase 5, P20–P22, is out of scope).
Status values: todo, in progress, done, done (core; some deferred), blocked.

This file and `DECISIONS.md` are the working memory of the autonomous run: they are updated after every feature.

| # | Feature | Status | Notes |
|---|---|---|---|
| P1 | Regional settings and country pack | done (core; some deferred) | 253b2fa |
| P2 | Module toggles and editions | done (core; some deferred) | bc6823a |
| P3 | Configurable payroll rules | done | d035631 |
| P4 | Licensing, installer and safe updates | done (core; some deferred) | 5a77ce6 |
| P5 | Setup wizard and chart-of-accounts templates | done | a4f66a1 |
| P6 | Translation readiness (i18n) | done (core; some deferred) | 0cefd1b |
| P7 | Tax engine | done (core; some deferred) | 503c87f |
| P8 | Exchange rates and FX revaluation | done (core; some deferred) | ee7c4ab |
| P9 | Bank reconciliation and statement import | done | 85125c9 |
| P10 | Vendor debit notes, customer credit limits and credit hold | done | d575f23 |
| P11 | Cost centers / analytic dimensions | done (core; some deferred) | 1422c2e |
| P12 | Sales quotations converting to orders | done | 3aba0ee |
| P13 | General master-data import | done (core; some deferred) | cd19e7e |
| P14 | Barcode and label printing | done (core; some deferred) | a3cc398 |
| P15 | Optional email notifications and preferences | done (core; some deferred) | e2d4fdb |
| P16 | Security hardening | done (core; some deferred) | 32b7415 |
| P17 | Data retention and pruning | done | e4b7067 |
| P18 | Monitoring and self-diagnostics | done (core; some deferred) | de59c73 |
| P19 | Performance at scale | done (core; some deferred) | 5958382 |
| P23 | Tier 1: salary history and daily-wage workers | done (core; some deferred) | 02c7f0c |
| P24 | Tier 1: payroll income tax and EOBI / social security | done (core; some deferred) | 7d4fe8d |
| P25 | Tier 1: cheque management (incl. post-dated) | done (core; some deferred) | 0692539 |
| P26 | Tier 1: leave management and final settlement | done (core; some deferred) | d9c6664 |
| X1 | Phase 6: provident fund | done (core; some deferred) | 934d5c7 |
| X2 | Phase 6: bank salary transfer file and bank advice letter | done (core; some deferred) | 51c21a7 |
| X3 | Phase 6: approval limits by amount | done (core; some deferred) | 1b6bcc5 |
| X4 | Phase 6: purchase requisitions | done (core; some deferred) | a2df892 |
| X5 | Phase 6: quality inspection on goods receipts | done (core; some deferred) | 037df1e |
| X6 | Phase 6: budgets and budget vs actual | done (core; some deferred) | 00ebaac |
| Y1 | Phase 7: custom fields | done (core; some deferred) | 6ad095d |
| Y2 | Phase 7: print template designer | done (core; some deferred) | d85fa9f |
| Y3 | Phase 7: mobile approvals and owner dashboard | done (core; some deferred) | 871cf3b |
| Y4 | Phase 7: generic attendance-device import | done (core; some deferred) | e83ec02 |

## Details per feature

(Filled in as each feature is finished: what was built, deferred items, test results.)

### P1 Regional settings and country pack: done (core; some deferred)
- Built: `App\Support\Regional` (`Regional` service, `CountryPack` interface, `PackField`, packs `PK` and `GENERIC` auto-discovered from `Packs/`); helpers `regional()` and `base_currency()`; Settings > Company "Regional" card (pack, base currency, timezone, date format, separators, week start, fiscal year start); timezone applied at boot; date input, `Format` dates and numbers follow the settings; party and company tax IDs and invoice export fields are pack-defined JSON (old NTN/STRN/CNIC/FI/GD columns migrated); base currency locked once a journal exists; every hardcoded `PKR`/`Asia/Karachi` replaced (unit test guards it).
- Deferred: address format per country; `week_start` stored but not used; `__()` on new strings (P6).
- Tests: 322 passed (2649 assertions), parallel 4 processes, 583 s; Larastan level 6: 0 errors; Pint: passed.

### P2 Module toggles and editions: done (core; some deferred)
- Built: `ModuleServiceProvider::key()/dependencies()/required()`; `Support\Modules\Modules` service + `modules()` helper + `@module` Blade directive; `module:{key}` route middleware (404); `Gate::before` deny for disabled modules' permissions (Spatie check re-registered after it); menu, role editor and reports filter by module; `config/editions.php`; Settings > Modules screen (logged); planning degrades without production.
- Deferred: opening file types of disabled modules still listed; dashboard widgets not split per module. Licence-driven module list arrives with P4.
- Tests: 330 passed (2714 assertions), parallel, 505 s; Larastan 0 errors; Pint passed.

### P3 Configurable payroll rules: done
- Built: rule inventory in `plans/P3.md`; `Payroll\Support\PayrollPolicy` value object (company default from `payroll.*` settings) and `payroll_policies` + `employee_payroll_policies` tables; HR > Payroll Policies screen (permission `payroll_policies.*`, logged); Settings > Payroll edits the default with the same fields; attendance gains half days, late arrivals, rest-day and holiday overtime; lines store `policy` snapshot, `rounding`, `written_off`; salary slip names the policy; posting adds rounding and write-off to the pay cost and refuses a blocked negative net.
- Deferred: per-day attendance (grace is applied per late arrival from the monthly count).
- Tests: 337 passed (2770 assertions), parallel, 535 s; Larastan 0 errors; Pint passed.

### P4 Licensing, installer and safe updates: done (core; some deferred)
- Built: `Support\Licensing` (Ed25519 verify, `License`, `Licensing` service, installation id); licence decides modules and the active-user limit; support end blocks updates only; commands `iproduction:check`, `iproduction:install`, `license:install`, `license:show`, `iproduction:update` (signed zip, version order, min version, licence support, SHA-256 per file, protected paths, maintenance, backup + verify, rollback copies, migrate, cache clear, smoke check, printed restore steps); `VERSION`, `CHANGELOG.md`, Settings › About (version, licence upload, installation id, changelog), version in the sidebar; vendor tools `tools/license/{keygen,make-license,make-update}.php`; `docs/LICENSING.md` with a real dry run transcript. Only a test key pair is committed.
- Deferred: web setup screen (command-line installer only); automatic file rollback (restore steps printed, replaced files kept).
- **Action for you:** generate the real key pair (`php tools/license/keygen.php`), keep the private key offline, and set `LICENSE_PUBLIC_KEY` in installations.
- Tests: 345 passed (2831 assertions), parallel, 532 s; Larastan 0 errors; Pint passed.

### P5 Setup wizard and chart-of-accounts templates: done
- Built: `Finance\Services\CoaTemplates` + JSON templates (manufacturing, trading); `Core\Services\SetupWizard` (10 steps, detection + `setup.done`, read-only after go-live); Settings › Setup screen (company, regional, modules, editable chart in place; other steps link and are marked done); dashboard "Continue setup" banner.
- Notes: the tax codes step is a placeholder until P7.
- Tests: suite 348 passed + form harness re-run green after a fix for junk `step` values; Larastan 0; Pint passed.

### P6 Translation readiness (i18n): done (core; some deferred)
- Built: ~1,500 Blade strings and 87 PHP toast/flash/error literals wrapped in `__()`; menus, page titles, headers and status badges translated where printed; `lang/en.json` catalog + `lang:catalog` command; user language (Profile) and company default (Settings › Company); `SetLocale` middleware; `dir`/`lang` on layouts and logical Tailwind utilities (RTL sidebar); `TranslatableTextTest` check; test language test.
- Deferred: sentence-level keys for mixed text; enum/const labels, `DocumentException` and validation messages, export headings, report titles, Alpine JS strings; RTL print CSS.
- Tests: 355 passed (2909 assertions), parallel, 537 s; Larastan 0; Pint passed.

### P7 Tax engine: done (core; some deferred)
- Built: tax codes/groups/rules/lines; `TaxEngine` (exclusive/inclusive, compound, per-line or per-document rounding, defaults, withholding); invoice and credit note lines with tax groups (override permission), vendor bill input tax group, payment withholding, receipt withholding deductions; system accounts `withholding_receivable`/`withholding_payable`; party tax status, item tax category; Finance › Taxes screen (load country pack defaults from `Packs/data/PK-taxes.json`); reports Sales tax return, Purchase tax summary, Withholding by party; setup wizard step.
- Deferred: withholding at invoice time; tax on sales/purchase orders stays informational; debit notes come with P10.
- **Review:** the Pakistan rates in `PK-taxes.json` are a starting point, not tax advice.
- Tests: 364 passed (one heuristic-check failure fixed and re-run), parallel, 643 s; Larastan 0; Pint passed.

### P8 Exchange rates and FX revaluation: done (core; some deferred)
- Built: `exchange_rates` + `ExchangeRates` (lookup, manual, CSV import, backfill, enable); setting `finance.fx_accounting` (off by default); `JournalPoster` base amounts (`journals.exchange_rate`, `journal_lines.base_debit/base_credit`, explicit line base, realizeTo, baseOnly, reversal mirrors base); realized FX on receipts, advance applications and conversions (`fx_gain_loss`); `FxRevaluation` + `fx:revalue` (scheduled, auto-reversal, `fx_unrealized`); rate override on invoices/receipts (permission); Finance › Exchange Rates screen; Trial balance (base currency) report.
- Deferred: rate input fields on invoice/receipt screens (services accept them); base columns on other reports; realized difference on credit notes.
- Tests: 372 passed (3063 assertions), parallel, 661 s; Larastan 0; Pint passed.

### P9 Bank reconciliation and statement import: done
- Built: `bank_column_maps`, `bank_statements`, `bank_statement_lines`, `bank_matches`, `bank_reconciliations`, `journal_lines.bank_reconciliation_id`; `BankReconciliations` service (mapping, import with duplicate-file check and strict dates, suggestions, auto-match, manual match, unmatch, create entry, statement figures, finalize, unreconcile); reversal lock in `JournalPoster`; Finance › Bank Reconciliation screen; shared `App\Support\Imports\RowsImport`.
- Tests: 378 passed (3120 assertions), parallel, 709 s; Larastan 0; Pint passed.

### P10 Vendor debit notes, customer credit limits and credit hold: done
- Built: debit notes (model, `DebitNotes` service: save with tax groups, post, apply, refund; screens; `debit_notes.*`; prefix DBN; system account `purchase_returns`); customer `credit_limit`/`payment_days` (invoice due date default); `CreditControl` with modes and overrides; `DocumentWorkflow::beforeApprove()` hook; check on delivery allocation; credit status on customer and order screens; Settings › Credit control.
- Tests: suite 383 passed + 3 guard-test failures fixed (Blade slot syntax, duplicate prefix) and re-run green (numbering, demo screens, form harness); Larastan 0; Pint passed.

### P11 Cost centers / analytic dimensions: done (core; some deferred)
- Built: `dimensions`, `dimension_values`, line columns, required-account flags, party/item defaults; `Dimensions` resolver in `JournalPoster` (reversals keep values); invoice per-item split, payroll per employee; Finance › Dimensions; form fields; reports Profit and loss by dimension, Dimension comparison.
- Deferred: PTC/production-order defaults; dimension fields on expense/payment screens and the employee form.
- Tests: 390 passed (3227 assertions), parallel, 762 s; Larastan 0; Pint passed.

### P12 Sales quotations: done
- Built: `quotations`, `quotation_lines`, order links; `Quotations` service (save, send, accept, reject, expire, revise, convert); `quotations:expire` scheduled; Sales › Quotations screens and PDF; `quotations.*`, prefix QT; Quotation conversion report.
- Tests: 394 passed (3309 assertions), parallel, 763 s; Larastan 0; Pint passed.

### P13 General master-data import: done (core; some deferred)
- Built: `App\Support\Imports` (ImportType, BaseImportType, MasterImports dry run/commit), `master_imports` log; types units, items, item prices, BOM lines, customers, vendors, employees; Settings › Import Data with CSV/Excel templates; `imports.*`.
- Deferred: variant (attribute) import; chunked commits with resume for very large files.
- Tests: 399 passed (3350 assertions), parallel, 819 s; Larastan 0; Pint passed.

### P14 Barcode and label printing: done (core; some deferred)
- Built: `Support\Barcodes` (Barcodes, ScanLookup, Labels); `label_templates`; Settings › Labels; label print route (roll PDF sized to the label or A4 grid; `Printer` custom paper); label buttons on item, lot and PTC pages; `<x-scan-input>` on stock adjustments and goods receipts; `labels.*`.
- Manual check: rendered labels decoded with zbar (see plans/P14.md and the two PNGs).
- Deferred: scan fields on material issue and PTC stage movement screens.
- Tests: 402 passed + 1 translation-check fix re-run; label/unit/form-harness re-run green after the PDF layout fixes; Larastan 0; Pint passed.
- Follow-up 71e19a1: lot labels print the received date (Larastan found `created_at` was not a Lot column).

### P15 Optional email notifications and preferences: done (core; some deferred)
- Built: `MailSettings` (SMTP in settings, password encrypted, off by default), `NotificationPreferences` (per user and type: in_app, email, both, digest, off; keyed type registry), `QueuedMail` (queued, 3 tries, after commit), `notifications:digest` (daily 17:40), Settings › Email with a test button, Profile › Notifications. System alerts and "returned to draft" go through it.
- Deferred: more notification types (approval requests, low stock, overdue invoices); branded HTML mail templates.
- Tests: 409 passed + 1 translation-check failure (placeholder) fixed and re-run; form harness passed; Larastan 0; Pint passed.

### P16 Security hardening: done (core; some deferred)
- Built: enforced nonce-based CSP with report endpoint and setting (0 violations over 198 screens + 14 prints in a real browser: plans/P16-csp-pages.md); named rate limits (exports, report rebuilds, prints, imports, uploads, password, CSP reports); EXIF/GPS stripping of uploaded photos; private disk `serve` off; route authorization audit tests; optional mandatory 2FA by permission; password policy settings; account lockout with admin alert and unlock; other sessions ended on password change; Secure cookie over HTTPS and idle timeout; GRN export and contractor job print respect `cost.view`; Settings › Security; `docs/SECURITY.md`; Laravel 13.46 (composer audit clean).
- Also fixed (separate commits 4e55327, 8ed6b43): the profile language select (P6) used `@js` inside a component attribute.
- Deferred: offline breached-password list; Alpine CSP build (to drop 'unsafe-eval'); per-record ownership rules.
- Tests: 428 passed + 1 failure (print throttle keyed on path made ledger prints per account share a limit) fixed and the test re-run green; form harness passed; Larastan 0; Pint passed.

### P17 Data retention and pruning: done
- Built: `App\Models\Activity` (MassPrunable; entries about posted documents always kept), `housekeeping:run` daily (audit log, read notifications, failed jobs, expired sessions, temp upload/export files, own history) with keyed rules and a `housekeeping_runs` history; Settings › Housekeeping (retention values, history, Run now); backups never kept fewer than 7 days; index on `activity_log.created_at`.
- Deferred: archiving audit entries to a file before deletion.
- Tests: 437 passed; form harness passed; Larastan 0; Pint passed.

### P18 Monitoring and self-diagnostics: done (core; some deferred)
- Built: `system_heartbeats` (scheduler every minute, queue job every 5 min, backup, weekly restore check now scheduled), `SystemHealth` (PHP, DB, Redis when used, disk, scheduler, queue, failed jobs, backup age, restore check, DB size, last-24h log errors, version, licence), Settings › System health with thresholds and Check now, `system:monitor` every 10 min with keyed admin alerts (email too when P15 is on), scheduler-stopped detection from web requests, `/up` checks Redis/scheduler/queue, redacted support bundle (`system.view`, `system.export`).
- Deferred: automatic upload of the bundle (no outside service); Horizon queue metrics on the screen.
- Tests: 445 passed + 1 failure (DemoDataTest read `status()`, which file downloads lack; now `getStatusCode()`, same assertion) fixed and re-run green; form harness passed; Larastan 0; Pint passed.

### P19 Performance at scale: done (core; some deferred)
- Built: `perf:seed` (VolumeSeeder: 20k variants, 50k orders, 50k invoices, ~198k journal lines, 500k stock movements, 300 employees × 60 payroll months; only on `*_perf` databases) and `perf:measure` (median time + queries per screen); planning paged with batch loading, dashboard shortage count in SQL, indexed movement search, settled rows filtered in SQL in receivables/order progress, index `stock_movements(lot_id, movement_date)`; query-count regression tests. Before/after table in plans/P19.md: planning 34.8 s → 0.2 s, dashboard 20.7 s → 0.5 s, movement search 3.7 s → 0.1 s, receivables 4.6 s → 0.4 s; every measured page within target.
- Deferred: queued exports/reports with a downloads area; constant-time stock summary.
- Tests: 448 passed + 1 failure (hard-coded PKR in the volume seeder, caught by NoHardcodedRegionTest; now the base currency) fixed and re-run green; form harness passed; Larastan 0; Pint passed.

### P23 Salary history and daily-wage workers: done (core; some deferred)
- Already existed: one monthly salary column (changes only in the audit log), salary and piece-rate wage types, monthly attendance summary.
- Built: `salary_revisions` pay history with effective dates (existing salaries migrated), `SalaryHistory` service, `salaries:sync` daily, policy rule for mid-month changes (default next month, or split by days), Daily wage employee type (days present × daily rate, paid leave, half days, overtime, late rules), back-dated increases paid as arrears once, Pay history panel on the employee page (`salary.edit`), employee form/import support, Pay history report, demo daily worker.
- Deferred: automatic recovery of back-dated decreases; day-by-day attendance register.
- Tests: 461 passed (first run hit a duplicate test-helper name, renamed and re-run); form harness passed; Larastan 0; Pint passed.

### P24 Payroll income tax and EOBI / social security: done (core; some deferred)
- Already existed: nothing for salaries (P7 covers sales/purchase taxes and withholding on payments).
- Built: pack data (2025-26 slabs + surcharge, EOBI, PESSI; verify with a tax adviser), tax tables, generic contribution schemes with members and registration numbers, exemptions, monthly tax by annual projection, contributions (fixed or capped gross base, wage limit), posting to Salary Tax Payable / EOBI and Social Security Payable / Employer Contributions, Payroll › Taxes & Contributions screen, Salary tax withheld and Contributions reports. Switches off by default.
- Deferred: mid-year opening tax figures; tax credits, annual certificates and the FBR e-filing format.
- Tests: 458 passed + 9 TaxEngineTest failures (its fixture account code 2520 collided with the new system account; fixture moved to 2590) re-run green; form harness passed; Larastan 0; Pint passed.

### P25 Cheque management (incl. post-dated): done (core; some deferred)
- Already existed: a free-text reference on receipts/payments; `JournalPoster::reverse()`.
- Built: `cheques` register; cheque fields on receipts (with "keep as cheque in hand" → Cheques in Hand money account per currency) and payments; deposit, clear (moves in-hand to bank), bounce/return/cancel (reverse the journal, re-open invoices/bills with negative allocations, mark the document reversed, optional bank charges); Finance › Cheques screen with due/overdue summaries; `cheques:remind` notification; guards against duplicates and misuse.
- Deferred: re-presenting a bounced cheque; cheque printing and cheque-book register.
- Tests: 473 passed; form harness passed; Larastan 0; Pint passed.

### P26 Leave management and final settlement: done (core; some deferred)
- Already existed: paid/unpaid leave counts typed into monthly attendance; nothing else.
- Built: leave types (paid, days a year, carry-forward cap, encashable), leave year setting, leave requests (approve-only document, balance check with override), computed balances with adjustments, "Fill leave from approved requests" on attendance, final settlement document (exit-month pay, leave encashment, gratuity, additions; loans, advances, notice, deductions; posting, employee marked as left, payable, print), retirement-benefit (gratuity) settings, Gratuity account, demo leave types.
- Deferred: monthly gratuity provision; leave/holiday calendar; settling never-run months before the exit month.
- Tests: 479 passed; form harness passed; Larastan 0; Pint passed.

### X1 Provident fund: done (core; some deferred)
- Already existed: P26 final settlement and gratuity setting (extended, not duplicated).
- Built: PF settings (on/off, employee/employer %, basic or gross basis, vesting schedule, loan limit), members, payroll deduction and posting of both shares to Provident Fund Payable per member, settlement payout of own share + vested employer share with forfeiture, PF loans (flagged employee loans with a limit), PF statement report, accounts 2540/6140.
- Deferred: profit credited by the fund; separate PF trust books; tax on contributions above the exempt limit.
- Tests: 484 passed; form harness passed; Larastan 0; Pint passed.

### X2 Bank salary transfer file and bank advice letter: done (core; some deferred)
- Already existed: employee bank name, account title, account number, IBAN (unchecked) and payment method; company bank details on money accounts.
- Built: bank branch; IBAN check (country length + mod-97) and normalising; bank file layouts as data (ordered whitelisted fields, headers, CSV/Excel, delimiter, header row, date format, decimals and decimal mark, narration, bank filter) on HR › Bank File Layouts; "Pay by bank" card on posted payrolls with per-bank advice letter PDF, transfer files per layout, and a cash list PDF; downloads logged; SafeCell on every cell.
- Deferred: fixed-width and encrypted host-to-host formats; marking lines paid from the file (payments still recorded normally).
- Tests: 491 passed; form harness passed; Larastan 0; Pint passed.

### X3 Approval limits by amount: done (core; some deferred)
- Already existed: yes/no approval per document type, separation of duties, approvals inbox, exchange rates.
- Built: extra approval levels per document type above a base-currency amount, each with its own permission (new `high_value_documents.approve`) on Settings › Approvals; per-level approval records with the amount approved; different user per level, never the creator; history on the document and in the activity log; documents whose amount rises after approval return to draft; inbox and Approve buttons follow the next level; foreign currency converted at the latest rate (all levels without a rate). Existing settings unchanged (level 1).
- Deferred: conditions other than amount; approver groups; delegation.
- Tests: 498 passed; form harness passed; Larastan 0; Pint passed.

### X4 Purchase requisitions: done (core; some deferred)
- Already existed: purchase orders, departments, sales orders, PTCs, X3 approval levels (reused).
- Built: requisition document (REQ) with department, reason, required dates, optional sales order / PTC link, suggested vendor and estimated rate (cost permission); approval incl. amount levels; reject and close with reasons; statuses open / partly ordered / ordered / closed / rejected; "Order approved items" makes one draft PO per vendor keeping the PO line → requisition line link (also through PO edits); ordered quantities recomputed from linked PO lines (cancel / close short / delete reopen); open requisitions report with who raised them.
- Deferred: quotations and comparison (conversion already takes vendor and rate per line); stock-transfer fulfilment; requisition printout.
- Tests: 505 passed (first full run caught a public computed method on the order screen in the form harness; fixed and the harness re-run green); Larastan 0; Pint passed.

### X5 Quality inspection on GRN: done (core; some deferred)
- Already existed: accept/reject at the gate on the receipt, purchase returns (which debit the vendor), debit notes, rejection reason list.
- Built: inspection required per item (as category / always / never) and per category (setting), optional QC location; receipts of those items go to the new *Under inspection* stock status (not issuable or reservable); inspection record with inspector, date, sample, accepted/rejected, several reasons, remarks, attachments; release to Available / move to Rejected through StockLedger; optional draft purchase return for the rejected part; sales reservations wait for acceptance; pending inspections and rejection-rate (vendor / item) reports.
- Deferred: partial inspections; inspection plans per item; automatic debit note for extra claims.
- Tests: 510 passed (incl. form harness); Larastan 0; Pint passed.

### X6 Budgets and budget vs actual: done (core; some deferred)
- Already existed: fiscal year settings, dimensions (P11), master import with dry run (P13), report framework, GL ledgers.
- Built: budget versions per fiscal year (one active, copy to revise); lines per leaf GL account and optional dimension values with 12 monthly amounts; grid entry with spread; Excel/CSV import (type Budget lines) with dry run; Budget vs actual report (month and YTD budget, actual, difference, %, ledger drill-down, print/Excel); budget check setting off / warn / require approval (`budgets.override`) on expenses, expense payments and purchase orders (purchases account chosen); generic `beforePost` workflow hook and workflow warnings.
- Deferred: commitments (open POs) in the check; foreign-currency budgets; group subtotals; unbudgeted accounts in the report; charts.
- Tests: 516 passed (incl. form harness); Larastan 0; Pint passed.

### Y1 Custom fields: done (core; some deferred)
- Already existed: nothing for custom fields; reused master import (dry run), WithExport / DocumentList, activity log, sensitive-data permissions.
- Built: field definitions per entity (8 types, choices, required, default, help, order, active, list column, restriction to a sensitive-data permission) on Settings › Custom fields; entities registered by their modules (items, customers, vendors, employees, sales orders, purchase orders, invoices, deliveries, PTCs); typed indexed value table; form inputs, detail views, list filters and columns, exports, `cf_` import columns with validation; change log; `displayAll()` for Y2 templates.
- Deferred: range filters; fields on document lines; per-user list columns.
- Tests: 522 passed (incl. form harness); Larastan 0; Pint passed.

### Y2 Print template designer: done (core; some deferred)
- Already existed: Printer (print + dompdf), hand-written printouts, export trade terms, Y1 custom fields.
- Built: template types registered by modules (invoice with export shipping fields, proforma, delivery note, packing list, purchase order, goods receipt, payment voucher, payslip); templates as normalised data (paper, orientation, font size, logo position, header/footer, fields, custom fields, column choice and order, totals, terms, signatures) rendered by one escaped view; several templates per type with one default, chosen from the print button, standard layout kept; designer with live preview on sample data; JSON export/import.
- Deferred: template picker on packing list and payslip buttons (default template applies); extra fonts and per-template logos; repeating table headers.
- Tests: full suite 524 passed + 3 failing checks (form harness, demo screens, translatable text) fixed in Y2 files and re-run green; Larastan 0; Pint passed.

### Y3 Mobile approvals and owner dashboard: done (core; some deferred)
- Already existed: approvals inbox and bell, X3 levels, DocumentWorkflow, desktop dashboard, notification preferences (P15), idle timeout (P16).
- Built: `/m` phone area (`mobile.view`) with owner dashboard (sales, receipts, payments, cash/bank, AR/AP, overdue customers, cheques due this week, production output, approvals waiting; each permission-checked with drill-down), approvals list and document page (key figures, lines, attachments, levels) with Approve / Reject-with-reason via the same workflow; `DocumentWorkflow::reject()`; opt-in approval notices (in-app/email/digest); manifest + service worker caching static assets only; phone idle timeout setting.
- Deferred: push notifications (outside service); offline queues; charts; designed app icon.
- Tests: 532 passed (incl. form harness); Larastan 0; Pint passed.

### Y4 Attendance-device import: done (core; some deferred)
- Already existed: monthly attendance and grid, payroll policies with late grace (P3), spreadsheet reader. No punches, daily attendance or shift times.
- Built: driver interface with CSV/Excel (saved column mapping, strict dates) and ZKTeco `attlog.dat` drivers; devices with import now, hourly folder import (folder confined to storage/app/attendance) and an import log (read, added, duplicates, unmapped, errors); device user mapping with unmapped IDs; append-only punches (unique per device/user/time), corrections by void or manual punch with a reason; daily attendance from shift settings (first in, last out, late, early leave, overtime, missing punch); "Apply to month" into payroll attendance.
- Deferred: direct network pull from ZKTeco terminals; night shifts and rosters; holidays/absent days in the daily view.
- Tests: full suite 538 passed + form harness failure on a junk month value fixed and re-run green; Larastan 0; Pint passed.

## After the roadmap (December 2026)

### Profile history: done
- Already existed: profile pages for customers, vendors, employees and contractors (`people::components.profile`), the party link between roles, `DocumentCatalog` URLs.
- Built:
  - `App\Support\Profiles` (`ProfileSection`, the `ProfileSections` registry, `ProfileHistory`, `ProfileRows`);
  - a lazy `ProfileTabs` component (overview, activity timeline, one tab per section; 3 months, 12 months, 3 years or all time);
  - section classes in Sales, Delivery, Purchasing, Finance, Payroll, Production and People.
  - Amounts need the section's amount permission; totals are per currency and leave out cancelled documents.
- Plan and decisions: `plans/PROFILE-HISTORY.md`, `DECISIONS.md`.
- Tests: `tests/Feature/People/ProfileHistoryTest.php`.

### Sign-in robustness: done
- Built (`bootstrap/app.php`):
  - a GET to a POST-only address redirects to the dashboard or the sign-in page, instead of "Method Not Allowed";
  - a 419 on sign-in, demo sign-in or 2FA returns to the sign-in page with "Your session expired. Please sign in again.";
  - a 419 on sign-out completes the sign-out.
- Tests: `tests/Feature/Foundation/AuthRoutesTest.php`.

### Demo company for every module: done
- Built: `DemoDataSeeder::seedExtras()`, covering quotations, exchange rates, a dimension, an asset (depreciating from December 2026, nothing posted), a debit note, a post-dated cheque, statutory tables, provident fund members, IBANs and a bank file layout, a purchase-order approval level, requisitions, quality inspections, a budget, custom fields, a print template, an attendance-device import and a draft final settlement.
- Also: the tax-ID migration drops unique indexes before dropping columns, so it also works on SQLite.

### User guides: done
- `public/guide` (in the app, with videos; added on `main`) and `docs/guide/index.html` (offline, one file, rewritten for the current screens).

### Integrity audit: done (some items left open)
- Report: `docs/AUDIT_2026-12-17.md`.
- Built:
  - numbering is highest + 1 under a lock (`DocumentNumber`, `DocumentType::$table`);
  - `Atomic::save()` retries new records on a duplicate key or deadlock;
  - numbers are immutable;
  - locks on credit notes, rejections, PTC stages, bank matching, packing and draft deletes (`DocumentWorkflow::deleteDraft`);
  - `Report::clean()` and `Dates::isYmd()`;
  - usage checks for drafts and setup;
  - the Admin-role rule;
  - invoice subtotal before tax;
  - unique bank-match indexes;
  - Ctrl+S on visible forms only.
- Deferred: the performance items in section 5 of the report.
- Tests: full suite 573 passed; forms harness passed; Larastan 0; Pint passed.
