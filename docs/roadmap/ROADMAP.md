# IProduction — Product Roadmap Prompts (Resale-Ready)

Source: the IProduction standards inventory (Laravel 13, PHP 8.3, Livewire 4, Alpine, Tailwind 4, MySQL 8, Redis/Horizon).
Status: **development phase, no live clients.** Breaking changes are allowed now. Use this window, because they become expensive once the first client is live.
Goal: a manufacturing ERP that can be sold to many companies and configured per company, without code changes per client.

Security patterns from PUMORA are built into these prompts. They are marked **[from PUMORA]**.

## How to use this file

1. Start each coding session by pasting **Section 0 (Working rules)**.
2. Paste one prompt. The agent replies with a plan first; approve it, then it implements.
3. Follow the phase order: Phase 1 changes foundations that later features rely on.

## Roadmap overview

| Phase | # | Item | Size | Why it matters for resale |
|---|---|---|---|---|
| 1 Foundations | P1 | Regional settings and country pack (remove hardcoded PKR/Karachi/Pakistan fields) | L | Every new client must be set up through configuration |
| | P2 | Module toggles and editions | M | A trading-only client shouldn't see production screens; lets you price by edition |
| | P3 | Configurable payroll rules | M | Payroll rules differ per factory |
| | P4 | Licensing, installer and safe updates | L | Self-hosted resale lives or dies on painless upgrades |
| | P5 | Setup wizard and chart-of-accounts templates | M | Faster onboarding, fewer support calls |
| | P6 | Translation readiness (i18n) | M | Cheap now, expensive later; enables Urdu or other markets |
| 2 Finance completeness | P7 | Tax engine | L | Sales tax and withholding are needed by every Pakistani buyer |
| | P8 | Exchange rates and FX revaluation | M | Target clients are exporters |
| | P9 | Bank reconciliation and statement import | M | Expected by accountants |
| | P10 | Vendor debit notes, customer credit limits and credit hold | M | Standard ERP controls |
| | P11 | Cost centers / analytic dimensions *(my addition)* | M | Profit by product line, plant or order |
| 3 Operations | P12 | Sales quotations converting to orders | M | Sales cycle starts before the order |
| | P13 | General master-data import | M | Onboarding speed |
| | P14 | Barcode and label printing | M | Stock and job-card tracking on the shop floor |
| | P15 | Optional email notifications and preferences | S | Some clients will be online |
| 4 Security and platform | P16 | Security hardening **[from PUMORA]** | M | Buyers will ask; protects your reputation |
| | P17 | Data retention and pruning **[from PUMORA]** | S | Keeps installations healthy for years |
| | P18 | Monitoring and self-diagnostics | M | You can't see self-hosted installs, so they must report on themselves |
| | P19 | Performance at scale | M | Factories generate a lot of stock movements |
| 5 Later / on demand | P20 | REST API v1 **[from PUMORA]** | L | When integrations are requested |
| | P21 | Multiple plants/branches within one company | L | Only if buyers have several factories |
| | P22 | Product documentation (**partly done**: user guides and videos in `public/guide` and `docs/guide`; administrator and accountant guides not written) | M | Needed before the first sale |

---

## 0. Working rules (paste at the start of every session)

```
You are working in the IProduction codebase: Laravel 13, PHP 8.3, Livewire 4, Alpine.js, Tailwind 4 (Vite), MySQL 8, Redis/Horizon, Spatie Permission, Spatie Activitylog, Fortify, dompdf, maatwebsite/excel, Pest, Larastan level 6, Pint. Code is organized in app/Modules/<Module> with per-module migrations. One installation and one database per company; it must work fully offline.

The product is in development with no live clients. It will be RESOLD to many manufacturing companies, so every decision must favour configuration over hardcoding.

Rules for every task:
1. Investigate first: read the module, its services, models, migrations and tests before proposing. Confirm that classes named in a prompt actually exist.
2. Plan before code. First reply: current state, design, files to touch, migrations, settings added, permissions added, risks, open questions. Wait for my approval.
3. Use the existing building blocks; do not create parallel ones:
   - Money and quantities: app/Support/Decimal.php (brick/math). No floats anywhere.
   - Accounting: JournalPoster is the only way to create journals; journals are balanced and immutable; corrections are reversals.
   - Stock: StockLedger is the only way to move stock; the ledger is append-only; use lockForUpdate as it does.
   - Documents: HasDocumentWorkflow / DocumentWorkflow (Draft → Approved → Posted), SeparationOfDuties, PeriodLock, DocumentNumber.
   - Exports: Support/Exports with SafeCell. Printing: Support/Printing/Printer.
   - Lists: WithDataTable and the table toolbar components.
4. No hardcoded regional or client values (currency, timezone, date format, country fields, tax rates, payroll rules, company names). They come from settings with sensible defaults.
5. Every new user-facing string goes through __() with a translation key.
6. Every new action has a Spatie permission registered in config/roles.php and enforced in both the route/middleware and the Livewire action (authorize()).
7. New models log activity. New settings are audited.
8. Since there are no live clients, you may change existing migrations or schema if it gives a cleaner design. State it clearly in the plan.
9. Quality gate before you report done: Pest tests (happy path, permission denial, edge cases), Larastan level 6 clean, Pint clean, full test suite green. Report the commands and results.
10. Finish with a summary: what changed, new settings, new permissions, and any follow-up you recommend.
```

---

## Phase 1 — Foundations

### P1. Regional settings and country pack

```
Task: remove every hardcoded regional and Pakistan-specific value and replace it with company settings plus a "country pack".

Known hardcoded items: PKR as fixed base currency, Asia/Karachi default timezone, dd-mm-yyyy display, export trade fields (FI number, GD number, REX statement, statement of origin), demo data for a sports-goods manufacturer.

1. Search the whole codebase (PHP, Blade, Livewire, JS, seeders, config, PDFs) for hardcoded currency codes, symbols, timezones, date formats, country names, tax identifiers (NTN, STRN, CNIC), and Pakistan-specific labels. List every finding in your plan.
2. Company settings (set once at setup, base currency locked after the first posted transaction): base currency (ISO 4217), timezone, date display format, number format (thousand separator, decimal mark), fiscal year start month, week start, country.
3. Country pack concept: a config/class per country that provides tax identifier fields for company/customers/vendors, export document fields, default tax codes (used by P7), default chart of accounts template (used by P5) and address format. Implement "PK" (current behaviour) and a neutral "Generic" pack. Adding a new country must not require changes outside its pack.
4. Export trade fields become pack-defined custom fields on deliveries/invoices, shown and printed only when the pack defines them.
5. Display helpers (@date, money formatting, <x-date-input>) read the settings. Storage stays ISO 8601 and UTC timestamps.
6. Demo data seeder becomes optional and pack-aware.

Acceptance: a grep proves no hardcoded PKR/Asia/Karachi remains outside the PK pack and defaults; tests that switch base currency, date format and pack produce correct display and print output.
```

### P2. Module toggles and editions

```
Task: let each installation enable only the modules it bought.

1. Module registry: each app/Modules/<Module> declares a key, name, dependencies (e.g. Production needs Inventory and Catalog; Payroll is independent; Finance is always on) and the permissions/menus/routes it owns.
2. Enabled modules come from the license (P4) or, until P4 exists, from a setting. Disabling a module hides its menu, blocks its routes (404), hides its reports, and removes its permissions from role editors. Data is never deleted.
3. Cross-module behaviour must degrade cleanly: for example, a sales order in a trading-only edition can reserve or buy but not "make"; planning screens hide production options.
4. Define three editions as configuration (Trading, Manufacturing, Manufacturing + Payroll) and show the active edition in Settings.

Acceptance: tests for each edition that check menu, routes, reports and that disabled-module actions are blocked; enabling a module later works without migrations.
```

### P3. Configurable payroll rules

```
Task: turn hardcoded payroll rules into settings.

Current rules include unpaid days, late-hour deductions, fines via journal vouchers, carry-forward of negative net pay, piece-rate worker rates and overtime.

1. List every payroll rule currently in code with its file and value.
2. Payroll policy settings (with current behaviour as defaults): working days per month or calendar days, standard daily hours, overtime rate multipliers (normal, rest day, holiday), late-arrival grace minutes and deduction method, half-day rules, rounding of net pay, negative net handling (carry forward / zero / block), loan installment priority.
3. Support more than one policy (e.g. staff vs. workers) assigned per employee group.
4. Payslip shows how each amount was calculated.
5. Changing a policy never changes posted payroll runs.

Acceptance: tests that run the same attendance through two policies and check the results; posted runs unaffected by policy edits.
```

### P4. Licensing, installer and safe updates

```
Task: make IProduction installable and upgradable by someone who is not a developer, fully offline.

1. Installer: a setup command and web setup screen that checks requirements (PHP version and extensions, MySQL version, Redis, writable folders, scheduler, queue worker), creates .env, generates keys, runs migrations, and creates the first admin.
2. Offline license file: a signed file (Ed25519; public key in the app, private key kept by me, never in the repo) containing company name, edition, enabled modules, user limit, support expiry, installation id. The app verifies the signature locally. An expired support period blocks updates but never blocks the client from using or exporting their own data.
3. Update command (iproduction:update with an update package): verify package signature and version order, put the app in maintenance mode, take and verify a backup (reuse BackupDatabase/VerifyBackup), run migrations, clear caches, run a smoke check, leave maintenance mode. On failure, stop and print exact restore steps.
4. Version display in the app and a changelog screen.
5. Write a separate tool/script (outside the app) that I use to generate license files.

Acceptance: tests for license verification (valid, tampered, expired, wrong installation id); a documented dry run of a full update on a test install.
```

### P5. Setup wizard and chart-of-accounts templates

```
Task: first-run setup wizard.

1. Steps: company profile, regional settings (P1), modules/edition (P2), chart of accounts template, tax codes (from the country pack, P7), document numbering, approval settings, period lock, users and roles, then hand over to the existing Opening (go-live) module.
2. Chart of accounts templates for manufacturing and trading, with system account mapping pre-filled. Templates are data files, editable before posting.
3. The wizard can be resumed and shows a checklist of what is complete.
4. Once the go-live lock is set, the wizard is read-only.

Acceptance: a test that runs the wizard end to end and results in a working company with a balanced opening trial balance.
```

### P6. Translation readiness (i18n)

```
Task: make the UI translatable now, while the codebase is still changing.

1. Wrap every user-facing string in Blade, Livewire, validation messages, PDFs, exports, notifications and enums in __() with structured keys (module.screen.label). Move English text into lang/en files.
2. Add a user language preference and a company default language.
3. Make layouts direction-aware (dir="rtl" support in Tailwind with logical properties) so Urdu/Arabic can be added later without redesign.
4. Add a test or CI check that fails when a Blade/Livewire file contains untranslated visible text (a reasonable heuristic is fine).
5. Do not translate into Urdu yet; just make it possible.

Acceptance: the app runs identically in English; the check passes; switching to a test language with a few keys translated shows them.
```

---

## Phase 2 — Finance completeness

### P7. Tax engine

```
Task: replace the flat tax rate per line with a proper tax engine.

Today: tax_rate on items and invoice lines, taxes_payable, a tax summary report.

1. Tax codes: name, rate, type (output sales tax, input tax, withholding on sales, withholding on purchases, further/extra tax), GL accounts, effective-from/to dates, inclusive or exclusive pricing.
2. Tax groups: a line can carry several taxes (e.g. sales tax plus further tax); compound taxes supported.
3. Defaults: customer and vendor tax status (registered/unregistered, exempt) plus item tax category decide the default tax group; the user can change it with a permission.
4. Withholding: deducted at payment or invoice time as configured, posting to the right accounts, with withholding certificates/report per party.
5. Reports: sales tax return summary, purchase tax summary, withholding summary per party, per period, with export.
6. Country pack (P1) supplies default codes; Pakistan defaults are data, not code.
7. Posting through JournalPoster; credit notes and debit notes reverse tax correctly.

Acceptance: tests for exclusive and inclusive pricing, multi-tax lines, rounding per line vs. per document (make it a setting), withholding at payment, credit note reversal.
```

### P8. Exchange rates and FX revaluation

```
Task: add exchange rates and foreign-currency accounting.

Today the transaction currency is stored with a PKR base, but there are no FX rates.

1. Exchange rate table (currency, date, rate), entered manually or imported from CSV (offline-friendly). Documents default to the rate on their date and the user can override with permission.
2. Every foreign-currency document line stores transaction amount, rate and base amount.
3. Realized FX gain/loss when a foreign-currency invoice or bill is settled at a different rate, posted automatically.
4. Month-end unrealized revaluation of open foreign-currency receivables, payables and bank accounts, with automatic reversal on the first day of the next period.
5. Reports show both transaction currency and base currency.

Acceptance: tests for realized gain and loss, partial settlements, revaluation and its reversal.
```

### P9. Bank reconciliation and statement import

```
Task: bank reconciliation.

1. Import bank statements as CSV/Excel with a saved column mapping per bank (date, description, reference, debit, credit, balance).
2. Matching screen: auto-suggest matches by amount, date window and reference; manual match one-to-many and many-to-one; create a missing entry (e.g. bank charges) directly from a statement line.
3. Reconciliation statement for a date: book balance, uncleared deposits and payments, statement balance, difference (must be zero to finalize).
4. Finalized reconciliations are locked; reconciled entries can't be edited or reversed without unreconciling (with permission and a reason).

Acceptance: tests for auto-matching, manual matching, the lock and the reconciliation statement math.
```

### P10. Vendor debit notes, customer credit limits and credit hold

```
Task: complete the commercial controls.

1. Vendor debit notes: against a vendor bill or purchase return, by line or amount, with tax reversal, applied to open bills or refunded.
2. Customer credit limit and payment terms on the customer.
3. Credit check on sales order approval and delivery: open receivables + open orders + the new order vs. limit; overdue invoices beyond N days (setting) also trigger hold.
4. Behaviour setting: warn / block / require override permission. Overrides are logged with a reason.
5. Credit status visible on the customer and on the order.

Acceptance: tests for each behaviour mode, override logging and debit note posting.
```

### P11. Cost centers / analytic dimensions

```
Task: add optional analytic dimensions to accounting. (This one was not in the inventory; it is my recommendation for manufacturers.)

1. Up to two configurable dimensions (e.g. Department, Product line, Plant, Project), each with its own list of values.
2. Journal lines can carry dimension values; documents set them by default from the item, customer, department or production order.
3. Settings decide which accounts require a dimension.
4. P&L by dimension and dimension comparison reports.

Acceptance: tests that postings carry dimensions and that P&L by dimension adds up to the total P&L.
```

---

## Phase 3 — Operations

### P12. Sales quotations converting to orders

```
Task: sales quotations.

1. Quotation with lines, prices, taxes, validity date, terms, revision number, PDF.
2. Status: draft, sent, accepted, rejected, expired (scheduled job), revised (new revision keeps history).
3. Convert to sales order (full or selected lines), keeping the link both ways.
4. Quotation-to-order conversion report.

Acceptance: tests for revisions, expiry and conversion.
```

### P13. General master-data import

```
Task: import for master data, reusing the Opening module's validation approach.

1. Import types: items and variants, units, BOMs, customers, vendors, employees, price lists, opening stock (if not already covered).
2. Downloadable template per type with instructions; CSV and Excel.
3. Dry run first [pattern from PUMORA's catalog import]: validate every row, show errors per row and column, show what will be created vs. updated, and commit nothing.
4. Commit in one transaction per file (or chunked with a clear resume point for very large files), logged with who imported what.
5. Updates matched by code, never by name.

Acceptance: tests for dry run, error reporting, create vs. update, and rollback on failure.
```

### P14. Barcode and label printing

```
Task: barcodes and labels.

1. Barcode/QR generation (Code 128 and QR) for items, variants, lots, locations and job cards (PTCs).
2. Label templates (size, fields, layout) configurable in settings, printable to standard label printers via PDF.
3. Scanning support in key screens (goods receipt, material issue, PTC stage movement, stock count) using a keyboard-wedge scanner: scan fills the field and moves to quantity.

Acceptance: tests for code generation and scan lookup; manual check of printed labels.
```

### P15. Optional email notifications and preferences

```
Task: optional email on top of the existing in-app notifications.

1. SMTP settings in the app (off by default, since installs may be offline), with a test-email button.
2. Per-user, per-notification-type preference: in-app, email, both, off.
3. Emails sent through the queue (Horizon) with retry; failures visible to admins.
4. Daily digest option.

Acceptance: with SMTP off, nothing tries to send; tests for preferences and queueing.
```

---

## Phase 4 — Security and platform

### P16. Security hardening [from PUMORA]

```
Task: bring security to the level of my PUMORA project and beyond.

Already present: Fortify login and 2FA, per-action permissions, CSRF, validation, SecurityHeaders middleware, SafeCell, content-type checks on attachments.

1. Content-Security-Policy in the SecurityHeaders middleware (PUMORA lacks it; do it properly here). Work out what Livewire and Alpine need (nonces or the Alpine CSP build), run in Report-Only first, then enforce.
2. Named rate limiters per sensitive action (login, 2FA challenge, password change, exports, report generation, imports, attachment upload) [PUMORA pattern].
3. Image uploads re-encoded with metadata (EXIF/GPS) stripped [PUMORA pattern]; all attachments on a private disk with random names, served through an authorized route.
4. Object-level authorization: confirm every document view/edit/print/export checks the user's permission on that record, not just the route. Add tests per module.
5. 2FA mandatory for roles with admin, finance-approval or settings permissions (configurable).
6. Password policy (length, breached-password check if available offline, or a length/complexity rule), account lockout after repeated failures, and "log out other sessions" on password change.
7. Session hardening for production: secure cookies, same_site, idle timeout setting.
8. Sensitive-data permissions (already present): make sure exports and prints also respect them.
9. Write docs/SECURITY.md listing every control, for sharing with buyers.

Acceptance: tests for each control; the CSP is enforced with no broken pages (list the pages checked).
```

### P17. Data retention and pruning [from PUMORA]

```
Task: scheduled housekeeping, following PUMORA's pruning pattern.

1. Settings for retention: activity log (e.g. keep 3 years; never delete entries linked to posted financial documents), notifications, failed jobs, temporary export files, import files, old sessions.
2. Daily scheduled pruning jobs using Laravel's Prunable where possible.
3. Backups (BackupDatabase) are never pruned below the retention rule.
4. A housekeeping report in Settings showing what was pruned and when.

Acceptance: tests for each prune rule, including the rule that financial audit entries are kept.
```

### P18. Monitoring and self-diagnostics

```
Task: self-hosted installs must report their own health, since I can't see them.

1. System health screen for admins: PHP/MySQL/Redis versions, disk space, queue worker running, scheduler last run, failed jobs, last successful backup and last restore verification, database size, error log summary, app and license version.
2. Extend /up with checks for database, Redis, queue and scheduler.
3. In-app (and email, if P15 is on) alerts when the backup is older than 26 hours, verification failed, the scheduler stopped, the queue is down or disk is below a threshold.
4. "Support bundle" export: a zip with health info, versions, recent error logs (secrets removed) for sending to me.

Acceptance: tests for each health check and alert trigger; the support bundle contains no secrets (test it).
```

### P19. Performance at scale

```
Task: prove IProduction stays fast with a large factory's data.

1. A seeder that creates realistic volume: 5 years, 20k items/variants, 500k stock movements, 50k sales orders, 200k journal lines, 300 employees with payroll.
2. Measure the slowest screens and reports (stock ledger, trial balance, P&L, aging, production reports, list screens with filters). Report timings and query counts.
3. Fix N+1 queries, add missing indexes, use the stock_balances table instead of summing movements where it applies, chunk exports, and queue heavy reports.
4. Set targets (e.g. list screens < 1 s, standard reports < 5 s on the seeded data) and add a few performance regression tests.

Acceptance: before/after timing table and the indexes added.
```

---

## Phase 5 — Later / on demand

### P20. REST API v1 [from PUMORA]

```
Task: an integration API, following PUMORA's patterns.

1. Versioned routes under /api/v1 with Sanctum personal access tokens issued per integration user, each with limited abilities (scopes) mapped to existing permissions.
2. Start with read endpoints (items, stock balances, customers, sales orders, invoices) and selected writes (sales orders, goods receipts).
3. Policies on every endpoint (same object-level checks as the UI), named rate limits per token, idempotency keys for writes.
4. API resources with ISO 8601 UTC dates and decimal strings for money and quantities.
5. OpenAPI documentation generated from the code.
6. API can be disabled per installation (module toggle, P2).

Acceptance: tests per endpoint for auth, scope denial, validation and idempotency.
```

### P21. Multiple plants/branches within one company

```
Task: decide and, if approved, implement multi-plant support inside one company. Plan first; do not implement until I confirm the design.

1. Assess the impact on: stock locations (already exist), production routes, document numbering per plant, user access restricted to plants, reports per plant and consolidated, and accounting (plant as a dimension via P11, or separate balancing).
2. Propose the simplest model that covers a company with 2–3 factories, and what stays company-wide.
3. Keep one installation per company; this is not multi-company.

Deliverable: a design document with options and tradeoffs before any code.
```

### P22. Product documentation

```
Task: write the documentation a buyer and their staff need.

1. User guide per module (task-based: "how to receive goods", "how to run payroll"), with screenshots placeholders.
2. Administrator guide: installation, license, updates, backups and restore, users and permissions, settings.
3. Accountant guide: chart of accounts, posting rules per document (which accounts each document debits and credits), period close, tax setup, reconciliation.
4. Generate the posting-rules section from the code where possible so it stays accurate.

Put everything in docs/ as Markdown, organized by audience.
```

**Status (December 2026):** item 1 is done as HTML guides with screenshots and videos (`public/guide/index.html` in the app, `docs/guide/index.html` offline). Items 2–4 are open. Parts of item 2 exist in `README.md` (install, deploy), `docs/GO-LIVE.md` (go-live, backups), `docs/LICENSING.md` and `docs/SECURITY.md`. Parts of item 3 exist as the posting map in the specification, summarised in `AGENTS.md`.

---

## Phase 6 — Additions

Added after Phases 1–4 and Tier 1 (P23–P26: salary history and daily wages, payroll taxes and contributions, cheque management, leave and final settlement). Same working rules as Section 0.

### X1. Provident fund

```
- Optional per company. Employee and employer contribution rates as settings, a basis (basic or gross salary), and an optional PF loan.
- Monthly payroll deducts the employee share and posts both shares through JournalPoster (PF payable/liability accounts).
- Per-employee PF balance statement.
- Final settlement (Tier 1) pays out the PF balance according to a vesting rule in settings. If settlement is already built, extend it; do not duplicate it.
- A company can use gratuity, PF, or both; this is a setting, not hardcoded.
```

### X2. Bank salary transfer file and bank advice letter

```
- Employee bank details (bank, branch, account/IBAN), with an IBAN format check.
- From a posted payroll run, generate: (a) a bank advice letter PDF listing employees and net amounts, and (b) a CSV/Excel transfer file per bank.
- File layouts are configurable templates (column order, headers, date and amount format), not hardcoded per bank.
- Employees paid in cash are listed separately.
```

### X3. Approval limits by amount

```
- Extend the existing DocumentWorkflow: approval rules per document type with amount bands (e.g. up to 500,000: one approver; above: a second approver with a higher permission such as "director approval").
- Amounts compared in base currency. Separation of duties still applies at every level, and the same person cannot approve twice.
- Approval history shows each level. A document whose amount increases after approval returns to approval.
- Existing yes/no approval settings migrate to a single band, so current behaviour is unchanged.
```

### X4. Purchase requisitions

```
- Requisition raised by store or production: items, quantities, required date, reason, department, optional link to a sales order or PTC.
- Goes through the existing approval workflow (including X3 limits).
- Approved lines convert into one or more purchase orders (grouped by vendor), keeping the link from PO line back to requisition line.
- Requisition status: open, partly ordered, ordered, closed, rejected. Report of open requisitions and who raised them.
- Do not build vendor quote comparison now; leave the design ready for it.
```

### X5. Quality inspection on goods receipts

```
- Setting per item or item category: inspection required on receipt, yes/no.
- Received goods that need inspection go to a quarantine/inspection location through StockLedger and are not available for use until inspected.
- Inspection record: inspector, date, sample size, quantity accepted and rejected, rejection reasons from a master list, photos/attachments.
- Accepted quantity moves to the normal location; rejected quantity can directly create a purchase return and vendor debit note (both already exist).
- Reports: pending inspections, rejection rate by vendor and by item.
```

### X6. Budgets and budget vs actual

```
- Budget per fiscal year by GL account and month, optionally by cost centre/dimension (P11). Several versions (e.g. original, revised), one marked active.
- Entry on screen and import from Excel (reuse the import framework with dry run).
- Reports: budget vs actual by month and year-to-date, variance amount and %, drill-down to the ledger. PDF and Excel export.
- Optional warning when a PO or expense would push an account over its budget (setting: off / warn / require approval).
```

---

## Phase 7 — Product maturity

After Phase 6 (X1–X6). Same working rules as Section 0. Before each feature, check what already exists, build only what is missing, and note it in PROGRESS.md.

### Y1. Custom fields

```
- Admins add extra fields without code to: items, customers, vendors, employees, sales orders, purchase orders, invoices, deliveries, PTCs (make the list of supported entities easy to extend).
- Field types: text, long text, number, decimal, date, yes/no, single choice, multiple choice. Options: required, default value, help text, display order, active/inactive.
- Values stored in a way that keeps queries fast and indexable (explain the design choice in DECISIONS.md; avoid one generic table if it would make filtering slow).
- Custom fields appear on the entity's form and detail view, can be used as list filters and columns, are included in exports and imports, and are available to Y2 print templates.
- Changes to field values are recorded in the activity log. Deactivating a field hides it but keeps its data.
- Permissions: who can manage field definitions; sensitive fields can be restricted with the existing sensitive-data permissions.
```

### Y2. Print template designer

```
- Templates for: sales invoice, proforma, delivery note, packing list, purchase order, goods receipt, payment voucher, payslip (extendable list).
- Settings per template, without code: logo and its position, company header/footer text, which standard fields and custom fields (Y1) are shown, column choice and order in the line table, terms and conditions text, signature blocks, paper size and orientation, font size.
- Multiple templates per document type with one default; the user picks a template when printing. Country-pack export fields (P1) remain available.
- Live preview with sample data. Built on the existing Printer service (dompdf). Templates are data, never PHP or raw HTML entered by users (prevent template injection).
- Export/import a template as a file, so a client's layout can be reused on another installation.
```

### Y3. Mobile approvals and owner dashboard

```
- A phone-friendly area (responsive pages, installable as a PWA with manifest and service worker caching only static assets, never business data).
- Approval inbox: everything waiting for the user's approval (including X3 amount limits), with the key figures, line summary and attachments, and Approve / Reject with reason. Same permissions, separation of duties and audit trail as the desktop workflow; no separate approval logic.
- Owner dashboard: today's and month-to-date sales, receipts, payments, cash and bank balances, receivables and payables totals, overdue customers, cheques due this week (Tier 1 cheque module), production output, pending approvals count. Each figure respects permissions and drills down to a mobile-friendly list.
- In-app notification when something new needs approval (existing notifications; email if P15 is enabled).
- Works on the local network or wherever the installation is reachable; no external cloud service.
- Security: session timeout setting for mobile, 2FA rules apply as on desktop.
```

### Y4. Generic attendance-device import

```
- Import punches from biometric devices into the attendance used by payroll.
- Sources, each a pluggable driver behind one interface: (a) CSV/Excel export from any device with a saved column mapping, (b) a ZKTeco-compatible driver (database or device protocol; investigate the practical options and record the choice in DECISIONS.md). Other brands can be added as new drivers.
- Map device user IDs to employees; show unmapped IDs for fixing.
- Turn raw punches into daily attendance using the shift times and payroll policy settings (P3): first in, last out, missing punch flags, late arrival, early leave, overtime.
- Re-importing the same punches never creates duplicates. Manual corrections are allowed with a permission and a reason, and the original punch is kept.
- Scheduled automatic import (scheduler) plus a manual "import now" button; an import log with counts and errors.
```
