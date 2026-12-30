# Project status

The current state of IProduction: what is built, what is open, and what a live installation still needs. Read `AGENTS.md` first for the rules; `docs/DECISIONS.md` explains why things are built the way they are.

## Snapshot (December 2026)

- **Version:** 1.0.0 plus unreleased work (`CHANGELOG.md`).
- **Tests:** see the standardization pull request for the latest full run on MySQL 8 (including the form-submission harness). Larastan level 6 and Pint are clean. CI (`.github/workflows/ci.yml`) runs the same checks on every push.
- **Branches:** `main` is the default branch and the stable product; `claude/dev` is general development (renamed from `claude/development` in December 2026); `claude/palls` is the custom installation for Palls, deployed live and never merged into `main` (see "Git workflow" in `AGENTS.md`). `claude/standardization` was the December 2026 standardization branch; its work is in `claude/palls`.
- **Installations:** one demo installation on shared hosting. There are no customer installations yet.

## What is built

The modules and their scope are listed in `AGENTS.md`; the feature table is in `README.md`. In order of construction:

1. **Specification phases 1–13:**
   - foundation, settings and people;
   - catalog, inventory and finance core;
   - purchasing, sales and planning;
   - production, delivery and billing, the remaining finance documents;
   - payroll, costing and reporting;
   - go-live (opening balances, cutover report, go-live lock, backup restore test).
2. **Audit of November 2026 and its fixes:**
   - rejected PTC pieces move to a zero-cost rejects lot;
   - `StockValuation` values pieces still inside a PTC at zero;
   - `SafeCell` on every export;
   - nobody approves a document they created;
   - contractor stage work needs approval;
   - in-app alerts for failed backups and jobs;
   - a second backup copy (`BACKUP_COPY_PATH`);
   - reports per role.
3. **Roadmap phases 1–4 (P1–P19):**
   - regional settings and country packs, module editions, payroll policies;
   - licensing and installer, setup wizard, translations;
   - tax engine, exchange rates and revaluation, bank reconciliation;
   - debit notes and credit control, dimensions, quotations;
   - master-data import, barcodes and labels, optional email;
   - security hardening, data retention, monitoring, performance at scale.
4. **Tier 1 (P23–P26):**
   - salary history and daily-wage workers;
   - payroll income tax, EOBI and social security;
   - cheques, including post-dated ones;
   - leave and final settlement.
5. **Phase 6 (X1–X6):**
   - provident fund;
   - bank salary transfer files;
   - approval limits by amount;
   - purchase requisitions;
   - quality inspection on receipt;
   - budgets.
6. **Phase 7 (Y1–Y4):**
   - custom fields;
   - print-template designer;
   - the phone area `/m` (owner dashboard and approvals);
   - attendance-device import.
7. **After the roadmap:**
   - **Profile history** for customers, vendors, employees and contractors (`ProfileSections`).
   - **Sign-in robustness:** an expired sign-in page returns to sign-in with a message, and POST-only addresses redirect.
   - **Demo data:** the demo company covers every module.
   - **User guide:** with walkthrough videos (`public/guide`). Open: its screenshots still show the look before the December 2026 theme.
   - **Theme of December 2026:** navy top bar, one blue accent, Light and Dark only (Dim removed).
   - **Integrity audit of December 2026:**
     - numbers are the highest stored number + 1, under a lock, with a retry;
     - locks on credit notes, rejections, PTC stages, bank matching, packing and draft deletes;
     - crash and validation fixes;
     - usage checks;
     - the Admin-role rule;
     - the invoice subtotal is the amount before tax;
     - unique bank-match indexes.
   - **Standardization of December 2026** (`docs/STANDARDIZATION.md`, branch `claude/standardization`):
     - controls enforced once in JournalPoster: the period lock, no negative cash, control accounts and the cash-ledger rule;
     - a chart of accounts tree with group accounts;
     - vouchers (CPV, BPV, CRV, BRV, CV, JV) with number series and printouts, receipts and payments from any source, and one Reverse action;
     - a Finance menu of 10 links;
     - the cash book report and monthly cash close, the month-end checklist and lock, and the year-end close to Retained Earnings;
     - the trial balance with opening, period and closing columns, P&L with gross profit, and comparisons;
     - GRNI, FX accounting on for new companies, and gratuity accrual;
     - pay components, shifts (including night shifts), absence and early-leave deductions, and the salary sheet by department.

The detailed history of each feature (plans, progress notes, audit reports) was removed from the working tree in December 2026. It remains in git history: `git show d3da17e:docs/roadmap/PROGRESS.md`, `git show d3da17e:docs/AUDIT_2026-11-24.md` and so on.

## Open work

### Performance (from the integrity audit)

All seven items were done in the standardization (December 2026):

1. **Report paging:** a report's rows are kept for ten minutes per user, filters and data version (the latest activity-log, journal and stock-movement ids), so turning a page does not rebuild them and any posting or change shows at once. Results over 5,000 rows are built again each time. Order costing itself still runs per line.
2. **FX backfill:** set-based SQL updates in one short transaction, with only rounding fixes row by row.
3. **Ledgers:** a ledger opened without dates starts at the fiscal year, and earlier history is the opening-balance row.
4. **Order grids:** picking an item on a sales or purchase order no longer goes to the server. The default price and unit are filled in the browser (`$fillLineDefault`, `$fillLineUnit`).
5. **Dashboard:** balance tiles are cached until the next journal is posted.
6. **Approval counts:** the dashboard tile uses the Inbox's own count, and the bell counts up to 5,000 drafts with amount levels.
7. **Quantities:** every production quantity field validates `decimal:0,4`.

### Not built yet (gaps and roadmap)

- **P20 REST API v1,** for integrations; build when a customer needs it.
- **P21 Multiple plants or branches in one company.** Today there is one installation per company.
- **P22 Product documentation:**
  - the user guide and videos exist;
  - an **administrator guide** (installation, licence, updates, backups, users, settings) and an **accountant guide** (chart of accounts, the posting rules of each document, period close, tax setup, reconciliation) do not.
  - `README.md`, `docs/GO-LIVE.md`, `docs/LICENSING.md` and `docs/SECURITY.md` cover parts of the administrator guide.
- **MRP explosion across all orders,** with lead times. Planning works per order line today.
- **Machines, work centres, capacity, maintenance and downtime.**
- **Price lists per customer or currency.** Prices come from the item or are typed per order.
- **Overhead absorption, standard cost and variances.** Order cost is direct cost only.
- **FBR digital invoicing, and integrations with banks.** First check whether a customer is obliged, against a current FBR source.
- **Off-site backups.** `BACKUP_COPY_PATH` copies backups to a second disk; rotating that disk off-site is an operating task.

### Deferred within built features

These are the smaller parts left out when each feature was built.

- **Regional:**
  - address format per country;
  - `week_start` is stored but not used.
- **Modules:**
  - opening file types of disabled modules are still listed;
  - dashboard widgets are not split by module.
- **Installer:**
  - no web setup screen (command line only);
  - no automatic file rollback on a failed update.
- **Translations:** not yet translated:
  - sentence-level keys for mixed text;
  - enum and constant labels;
  - `DocumentException` and validation messages;
  - export headings and report titles;
  - Alpine strings;
  - right-to-left print CSS.
- **Taxes:**
  - withholding at invoice time;
  - tax on sales and purchase orders is informational only.
- **Exchange rates:**
  - base-currency columns on more reports;
  - realised difference on credit notes.
- **Dimensions:**
  - defaults for PTCs;
  - dimension fields on the expense and payment screens and the employee form.
- **Imports:**
  - variant (attribute) import;
  - chunked commits with resume for very large files.
- **Labels:** scan fields on the material-issue and PTC stage screens.
- **Email:**
  - more notification types (low stock, overdue invoices);
  - branded HTML templates.
- **Security:**
  - an offline breached-password list;
  - the Alpine CSP build, to drop `'unsafe-eval'`;
  - rules on who owns which records.
- **Retention:** archive audit entries to a file before deleting them.
- **Monitoring:** Horizon queue metrics on the health screen.
- **Performance:**
  - queued exports and reports with a downloads area;
  - a constant-time stock summary.
- **Payroll:**
  - automatic recovery of back-dated salary decreases;
  - a day-by-day attendance register;
  - mid-year opening tax figures, tax credits, annual certificates and the FBR e-filing format;
  - a monthly gratuity provision;
  - a leave and holiday calendar;
  - profit credited by the provident fund, and its separate trust books;
  - fixed-width and encrypted bank file formats.
- **Cheques:**
  - re-presenting a bounced cheque;
  - cheque printing and a cheque-book register.
- **Approvals:**
  - conditions other than amount;
  - approver groups;
  - delegation.
- **Requisitions:**
  - requests for quotation and comparison;
  - fulfilment by stock transfer;
  - a printout.
- **Quality:**
  - partial inspections;
  - inspection plans per item;
  - automatic debit notes for claims.
- **Budgets:**
  - commitments (open purchase orders) in the budget check;
  - budgets in foreign currencies;
  - group subtotals and charts.
- **Custom fields:**
  - range filters;
  - fields on document lines.
- **Print templates:**
  - a template picker on the packing-list and payslip buttons (the default template applies);
  - extra fonts and per-template logos.
- **Phone area:**
  - push notifications (they need an outside service);
  - offline queues;
  - a designed app icon (`public/icons/app-*.png` are plain placeholders).
- **Attendance devices:**
  - direct network pull from ZKTeco terminals;
  - night shifts and rosters.

### Standardization follow-ups and ideas (no new modules)

- **Vouchers:** document numbers (PAY, RCV, TRF…) stay on drafts, and the voucher number is added at posting. A customer receipt still settles one customer; several parties in one receipt would need allocation for several parties at once.
- **Expense bills:** new ones are vendor bills with expense lines. Expense bills saved before stay readable and payable.
- **Reversal:** loans and salary advances can be reversed while nothing has been recovered through payroll. Landed costs (they change lot costs), payroll runs and final settlements still need their own reversal logic before they can join the registry.
- **Year-end close:** an optional automatic reversal of FX revaluations on the first day of the next period.
- **Payroll:** a component formula language (only fixed and percentage today); a dimension on pay components; an HR "attendance reviewed" sign-off before payroll is created.
- **Reports:** the tree layout (levels) on the balance sheet and P&L, as on the trial balance.

### Known limits (by design, for now)

- **Numbers too large for their field** (for example 20 digits in an amount) are refused with a general message from `FriendlyErrors`, not a message about that field.
- **Existing role grants are kept.** `permissions:sync` adds new permissions to the default roles but never changes grants an installation already has.

## Before a customer goes live

Follow `docs/GO-LIVE.md`. In addition:

1. **Tax rates:** `app/Support/Regional/Packs/data/PK-taxes.json` and the payroll tax tables are starting values. A tax adviser must check them.
2. **Licence keys:** generate the real key pair offline (`docs/LICENSING.md`) and set `LICENSE_PUBLIC_KEY`. The key pair in `tests/Fixtures/license` is for tests only.
3. **Environment:** `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=mysql`, `DEMO_LOGIN=false`. Add the cron entry, and Horizon on a VPS.
4. **Security:** review the defaults in Settings › Security (`docs/SECURITY.md`), and decide whether two-factor sign-in is required.
5. **Restore checks:** let the database user create `{database}_restore_check`, so the weekly restore check can run.
6. **Roles and shifts:**
   - grant `mobile.view` to the roles that should use the phone area;
   - grant `reports.view` to the area roles in existing installations;
   - set up shifts, weekly off days and public holidays (HR › Pay Setup) before applying device attendance;
   - decide which roles get `{resource}.reverse` (Admin only by default), `month_end.approve` (the second person closing a cash count) and `month_end.override`.
8. **Accounting choices for the accountant:**
   - review the chart's top-level groups and the control accounts;
   - decide whether to keep FX accounting on (on for a new company);
   - check the GRNI balance against the goods-received-not-billed report each month;
   - decide whether to accrue gratuity monthly, and true it up yearly or from an actuarial valuation (IAS 19).
7. **Logo:** replace the placeholder app icon with the customer's logo.

## How the system is verified

- **Form-submission harness** (`tests/Feature/Foundation/FormSubmissionTest.php`, `--group=forms`). On the demo company, it submits every action of every screen five ways: as loaded, with fields cleared, with junk text, with numbers too large and with text too long. It fails on any server error.
- **Demo-data test.** The demo company is posted through the real services, and the test checks that stock value equals the Inventory account.
- **Performance regression tests** (`tests/Feature/Foundation/PerformanceTest.php`). They count queries, not milliseconds. For timings, `php artisan perf:seed` fills a `*_perf` database at volume (50,000 orders, 500,000 stock movements), and `perf:measure` times each screen; the target is under one second per screen.
- **Content Security Policy.** The script policy was checked in a real browser on 198 screens and 14 printouts.
