# Roadmap run: summary

## Current state (17 December 2026): start here in a new session

**Branches:**
- `main` and `claude/charming-ride-15y0ti` point at the same commit.
- The `roadmap` branch named below was merged and no longer exists.
- Work continues on the `claude/…` branch and reaches `main` through pull requests; the git workflow is in `AGENTS.md`.

**Health:** 573 tests pass on MySQL 8, including the form-submission harness. Larastan level 6 and Pint are clean. CI runs the same checks on every push.

**Done:**
- the specification phases 1–13 (`README.md`);
- roadmap P1–P19, P23–P26, X1–X6 and Y1–Y4 (this file);
- then, in this order:
  1. **Profile history** (`plans/PROFILE-HISTORY.md`): document tabs on every customer, vendor, employee and contractor profile, through `ProfileSections::register()`.
  2. **Sign-in robustness:** expired sign-in, demo sign-in and sign-out pages return to the sign-in page with a message. A GET on a POST-only address redirects (`bootstrap/app.php`).
  3. **Demo company** (`DemoDataSeeder::seedExtras()`): the demo now covers every module.
  4. **User guides:**
     - **in the app:** `public/guide`, opened from the Guide button, with videos;
     - **offline:** `docs/guide/index.html`, one self-contained file.
  5. **Integrity audit** (`docs/AUDIT_2026-12-17.md`): numbering is highest + 1 under a lock with a retry, plus locks, crash fixes, usage checks and the Admin-role rule.

**Left to do:**
- **Performance items** from the integrity audit (section 5 of that file): report paging, the FX backfill job, ledger paging, Alpine order grids, approval counts, 4-decimal checks and the dashboard cache.
- **Deferred items** listed per feature below (`PROGRESS.md` has every "Deferred" line).
- **Roadmap P20** (REST API) and **P21** (multiple plants), on demand.
- **Roadmap P22** (product documentation) is partly done: the user guides and videos exist; installation and administration manuals do not.

**Before a customer goes live:**
- **Tax rates:** check the pack's tax rates with a tax adviser.
- **Licence keys:** generate real ones (`docs/LICENSING.md`).
- **Environment:** set `APP_ENV=production` (the demo site on Hostinger ran as `testing`).
- **Go-live:** follow `docs/GO-LIVE.md`.

**Resolved since the list below:**
- review item 4 (the optional email exception);
- review item 5 (the conventions added to `AGENTS.md`).

---

Branch `roadmap` (from `main`, since merged). Scope: Phases 1–4 (P1–P19); Phase 5 (P20–P22) was skipped as instructed.
Each feature has a plan in `plans/Pxx.md`, its own commit, and an entry in `PROGRESS.md` (what was built, deferred, test results). Every choice made without you is in `DECISIONS.md`.

**Final state:** all 449 tests pass (3,731 assertions), including the form-submission harness (every action of every screen). Larastan level 6: 0 errors. Pint: passed. `composer audit`: no advisories (Laravel 13.46).

## Update: Phase 7 (Y1–Y4), product maturity

**Current state:** 539 tests (4,640+ assertions). The last full run had one failure, in the form-submission harness, caused by a junk month value on the daily attendance screen. It was fixed and the harness re-run green; the other 538 passed. Larastan level 6: 0 errors. Pint: passed. Six new migrations.

| # | Feature | Status | Commit |
|---|---|---|---|
| Y1 | Custom fields | done, some deferred | 6ad095d |
| Y2 | Print template designer | done, some deferred | d85fa9f |
| Y3 | Mobile approvals and owner dashboard | done, some deferred | 871cf3b |
| Y4 | Attendance-device import | done, some deferred | e83ec02 |

**Blocked:** none. Before each feature, existing code was checked and reused. PROGRESS.md lists what existed for each one.

**What each adds:**

- **Y1 Custom fields** (Settings › Custom fields):
  - 8 field types on items, customers, vendors, employees, sales and purchase orders, invoices, deliveries and PTCs;
  - shown on forms, detail pages, list filters and columns, exports, master imports (`cf_` columns) and print templates;
  - changes are logged; a field can be made inactive or restricted to a sensitive-data permission;
  - storage is typed and indexed (DECISIONS).
- **Y2 Print templates** (Settings › Print templates):
  - layouts kept as validated data for 8 document types (paper, logo position, header/footer, fields, custom fields, column order, terms, signatures), rendered by one escaped view, so templates cannot inject code;
  - default or chosen template when printing; the standard layout is unchanged when no template is used;
  - live preview on sample data; JSON export and import.
- **Y3 Phone area** (`/m`, `mobile.view`):
  - owner dashboard: sales, receipts, payments, cash and bank, AR/AP, overdue customers, cheques due, production output, approvals waiting;
  - approve, or reject with a reason, through the same workflow as the desktop;
  - opt-in approval notices;
  - installable as a PWA whose service worker caches only static assets;
  - its own idle timeout.
- **Y4 Attendance devices**:
  - CSV/Excel (column mapping) and ZKTeco `attlog.dat` drivers;
  - user mapping, duplicate-free imports, corrections with a reason that keep the original punch;
  - daily attendance (late, early leave, overtime, missing punch) from the shift settings, rolled into payroll's monthly attendance;
  - "Import now", an hourly folder import, and an import log.

**Deferred in this round:**

- **Y1:** range filters; fields on document lines.
- **Y2:** template picker on the packing-list and payslip buttons (the default template already applies there); extra fonts.
- **Y3:** push notifications (they need an outside service); offline queues.
- **Y4:** live network pull from ZKTeco terminals; night shifts and rosters.

**Review first (this round):**

1. **The approval workflow gained hooks:** `reject()`, and approval notices on draft creation. Notices are **off by default** per user, because the bell already counts waiting documents. Turn them on in notification preferences.
2. **`/m` needs the new `mobile.view` permission.** Managers have it through `*.view`. Grant it to other roles that should use the phone area.
3. **Shift times** (HR › Attendance Devices › Shift) default to 09:00–17:00. Set them before applying device attendance to a month. "Apply to month" overwrites days present, late and overtime in that month's attendance.
4. **The scheduled attendance import** reads only folders under `storage/app/attendance/<name>`. Create those folders, and point the device software or USB copies there.
5. **The PWA icon** is a plain generated colour square. Replace `public/icons/app-*.png` with your logo.

## Update: Tier 1 (P23–P26) and Phase 6 (X1–X6)

**Current state:** all 516 tests pass (4,403 assertions), including the form-submission harness. Larastan level 6: 0 errors. Pint: passed. Twelve new migrations, none edited after commit.

| # | Feature | Status | Commit |
|---|---|---|---|
| P23 | Salary history and daily-wage workers | done, some deferred | 02c7f0c |
| P24 | Payroll income tax and EOBI / social security | done, some deferred | 7d4fe8d |
| P25 | Cheque management, including post-dated | done, some deferred | 0692539 |
| P26 | Leave management and final settlement | done, some deferred | d9c6664 |
| X1 | Provident fund | done, some deferred | 934d5c7 |
| X2 | Bank salary transfer file and bank advice letter | done, some deferred | 51c21a7 |
| X3 | Approval limits by amount | done, some deferred | 1b6bcc5 |
| X4 | Purchase requisitions | done, some deferred | a2df892 |
| X5 | Quality inspection on goods receipt | done, some deferred | 037df1e |
| X6 | Budgets and budget vs actual | done, some deferred | 00ebaac |

**Blocked:** none. Only X1–X6 are defined in Phase 6, so "X1–X8" was read as X1–X6 (DECISIONS). Tier 3 was out of scope.

**What each adds (details in `plans/`):**

- **P23 Salary history.** Salary and daily-rate revisions with history. Increases apply from the next full month, or pro rata (a setting).
- **P23 Daily-wage workers.** Paid by days present.
- **P24 Payroll tax and contributions.** Income tax by annual projection from country-pack slabs, plus EOBI / social-security schemes. Both off by default.
- **P25 Cheques.** A register for received and issued cheques, with deposit, clear, bounce (exact reversal) and due reminders.
- **P26 Leave.** Leave types, requests through approval, and computed balances.
- **P26 Final settlement.** A settlement document with optional gratuity.
- **X1 Provident fund.**
  - Contributions per member (basic or gross) and a vesting schedule.
  - Settlement payout with forfeiture, PF loans, and a member statement.
- **X2 Bank transfer.**
  - IBAN check.
  - Bank file layouts as data: columns, headers, date and amount formats, CSV or Excel.
  - From a posted payroll: a bank advice letter, a transfer file per bank, and a cash list.
- **X3 Approval limits.**
  - Extra approval levels above a base-currency amount, each with its own permission and a different user.
  - Per-level history; a document whose amount rises returns for approval.
  - Unchanged until a level is added.
- **X4 Requisitions.**
  - Purchase requisitions through approval (with X3 levels), reject and close.
  - Approved lines become one draft purchase order per vendor, keeping the link.
  - Ordered quantities follow the purchase orders; open-requisitions report.
- **X5 Quality inspection.**
  - Items or categories can need inspection; their receipts wait as *Under inspection* stock (not usable).
  - The inspection releases accepted goods and rejects the rest, optionally with a draft purchase return.
  - Pending and rejection-rate reports.
- **X6 Budgets.**
  - Budget versions per fiscal year by account, dimensions and month, entered on screen or imported with a dry run.
  - Budget vs actual report (month and YTD, with ledger drill-down).
  - Optional over-budget check: warn, or require `budgets.override`.

**Deferred in this round:**

- **P24:** tax certificates and annual returns.
- **P25:** automatic reversal of receipts with withholding or re-applied advances.
- **P26:** leave encashment policies beyond the basic rate.
- **X1:** fund profit, a separate trust's books.
- **X2:** fixed-width or encrypted bank formats.
- **X3:** non-amount conditions, approver groups, delegation.
- **X4:** quotation comparison (the conversion already takes vendor and rate per line), requisition printout.
- **X5:** partial inspections, inspection plans.
- **X6:** commitments in the check, foreign-currency budgets, charts.

**Review first (this round):**

1. **Statutory rates** in `app/Support/Regional/Packs/data/PK-payroll.json`: tax slabs, EOBI and PESSI are starting values for a tax adviser to confirm.
2. **The approval change (X3)** runs inside `DocumentWorkflow::approve()` for every document. With no levels configured it behaves as before (the full suite confirms this). Approvals now also leave rows in `document_approvals`.
3. **Stock status `quarantine` (X5)** is new. Stock screens and adjustments list it, and only Available stock is usable, as before.
4. **`DocumentWorkflow::beforePost()`** is a new generic hook (X6, used by the budget check). Existing documents are unaffected while the check is off.
5. **One test fixture was changed** (P24): `TaxEngineTest` creates its own account at code 2590 instead of 2520, which Salary Tax Payable now uses. The assertions are the same.

## Completed (Phases 1–4)

| # | Feature | Status | Commit |
|---|---|---|---|
| P1 | Regional settings and country pack | done, some deferred | 253b2fa |
| P2 | Module toggles and editions | done, some deferred | bc6823a |
| P3 | Configurable payroll rules | done | d035631 |
| P4 | Licensing, installer and safe updates | done, some deferred | 5a77ce6 |
| P5 | Setup wizard and chart-of-accounts templates | done | a4f66a1 |
| P6 | Translation readiness (i18n) | done, some deferred | 0cefd1b (+ fix 4e55327, 8ed6b43) |
| P7 | Tax engine | done, some deferred | 503c87f |
| P8 | Exchange rates and FX revaluation | done, some deferred | ee7c4ab |
| P9 | Bank reconciliation and statement import | done | 85125c9 |
| P10 | Vendor debit notes, credit limits and credit hold | done | d575f23 |
| P11 | Cost centers / analytic dimensions | done, some deferred | 1422c2e |
| P12 | Sales quotations converting to orders | done | 3aba0ee |
| P13 | General master-data import | done, some deferred | cd19e7e |
| P14 | Barcode and label printing | done, some deferred | a3cc398 (+ fix 71e19a1) |
| P15 | Optional email notifications and preferences | done, some deferred | e2d4fdb |
| P16 | Security hardening | done, some deferred | 32b7415 |
| P17 | Data retention and pruning | done | e4b7067 |
| P18 | Monitoring and self-diagnostics | done, some deferred | de59c73 |
| P19 | Performance at scale | done, some deferred | 5958382 |

**Blocked:** none. **Skipped:** P20 REST API, P21, P22 (Phase 5, out of scope).

The suite grew from 322 tests (after P1) to 449. Existing tests were never skipped, weakened or deleted. One was adjusted, as recorded in DECISIONS (P18): DemoDataTest now reads the HTTP status with `getStatusCode()`, the same assertion, so that file downloads work.

## Deferred (the working core is in; these remain)

- **P1:** address format per country; `week_start` is stored but not yet used.
- **P2:** opening-file types of disabled modules are still listed; dashboard widgets are not split per module.
- **P3:** per-day attendance (late grace is applied from the monthly count).
- **P4:** web setup screen (the installer is command-line only); automatic file rollback on a failed update (exact restore steps are printed).
- **P6:**
  - sentence-level translation keys for mixed text;
  - enum, constant and exception messages, export headings, report titles and Alpine JS strings;
  - right-to-left printouts.
- **P7:** withholding at invoice time; tax on orders stays informational.
- **P8:** exchange-rate inputs on the invoice and receipt screens (the services accept them); base-currency columns on more reports.
- **P11:** dimension defaults for production; dimension fields on the expense, payment and employee screens.
- **P13:** variant (attribute) import; chunked, resumable imports for very large files.
- **P14:** scan fields on the material-issue and PTC stage screens.
- **P15:** more notification types (approval requests, low stock, overdue invoices); branded HTML email.
- **P16:** an offline breached-password list; the Alpine CSP build (to drop `'unsafe-eval'`); per-record ownership rules (e.g. "my customers only").
- **P17:** archiving audit entries to a file before deleting them.
- **P18:** automatic upload of the support bundle (against the standalone rule); Horizon metrics on the health screen.
- **P19:** queued exports and reports with a downloads area; a constant-time stock summary (1.3 s at volume, within target).

## Key decisions (full list with alternatives in DECISIONS.md)

1. **Opt-in for everything that changes behaviour or money.**
   - Off by default: FX accounting (P8), email (P15), mandatory 2FA (P16).
   - Credit control defaults to "warn" (P10).
   - Existing installs behave as before until an administrator switches these on.
2. **No floats; posted data never edited.** Base-currency amounts are extra columns on journal lines (P8). Reconciliation uses a link table (P9). Dimensions are two columns on journal lines (P11).
3. **Licensing (P4):** one Ed25519 key pair signs both licences and update packages. Without a licence the app runs unrestricted but refuses updates. An invalid licence never locks the data. Only a **test** key pair is in the repo (`tests/Fixtures/license`).
4. **Translations (P6):** English text is the key (JSON files). A converter wrapped the existing Blade text, and a heuristic test guards against new untranslated text.
5. **Security (P16):**
   - The nonce-based CSP is **enforced** by default. It was verified in a real browser on 198 screens and 14 printouts with no violations (`plans/P16-csp-pages.md`).
   - `'unsafe-eval'` stays for Alpine.
   - The Secure cookie follows HTTPS, so plain-HTTP office installs keep working.
6. **Retention (P17):** audit entries of posted documents are kept for as long as the books; everything else follows its retention setting.
7. **Monitoring (P18):** heartbeats live in a database table. A stopped scheduler is noticed from web requests, and `/up` only fails for things that used to work.
8. **Performance (P19):** regression tests count queries, not milliseconds. The dashboard's shortage count runs in SQL, with a test keeping it equal to the planning rule.

## What to review first

1. **`docs/SECURITY.md` and Settings › Security.** Check the defaults: CSP enforced, password at least 10 characters with letters and numbers, lockout after 10 wrong passwords for 15 minutes, 120-minute idle timeout, 2FA optional. Decide whether to require 2FA for your own installations.
2. **Tax rates in `app/Support/Regional/Packs/data/PK-taxes.json` (P7).** They are starting values (18% sales tax, further tax, withholding) and **must be checked by a tax adviser** before a customer uses them.
3. **Licence keys (P4):** follow `docs/LICENSING.md` to generate your real key pair offline. Keep the private key out of the repository and off customer servers, and set `LICENSE_PUBLIC_KEY` in production.
4. **The email exception (P15).** `AGENTS.md` says "no email"; the roadmap asked for *optional* email. It is off unless an administrator enters an SMTP server. Update `AGENTS.md` if you accept this.
5. **New conventions not yet in `AGENTS.md`.** You may want to add these:
   - no inline `onclick=`, and any `<script>` needs `nonce="{{ Vite::cspNonce() }}"`;
   - heavy actions call `Throttle::hit()`;
   - modules extend housekeeping, notifications, labels, scanning and imports through the keyed registries;
   - `perf:seed` / `perf:measure` exist for performance work.
6. **Database changes:** 27 new migrations and 1 edited (P1 removed a hard-coded `PKR` default; installs that already ran it are unaffected). Run them on a **copy** of a real customer database before deploying. In particular:
   - the FX base-amount backfill, for installs that turn FX accounting on;
   - the new `activity_log.created_at` and `stock_movements (lot_id, movement_date)` indexes, which take a moment on large tables.
7. **The weekly restore check (P18)** needs the database user to be allowed to create `{database}_restore_check`. Otherwise Settings › System health reports it as failed (on purpose).
8. **Performance numbers (`plans/P19.md`)** were measured in the development container. Run `php artisan perf:seed` and `perf:measure` on a production-like server for real figures.

## Trying it

```bash
git checkout main && composer install && npm ci && npm run build   # the roadmap branch is merged
php artisan migrate && php artisan permissions:sync
php artisan db:seed && php artisan db:seed --class=DemoDataSeeder   # demo company
composer test
```

Then see Settings › Setup (wizard), Security, Email, Housekeeping, System health and Modules; Finance › Taxes, Exchange Rates, Bank Reconciliation, Dimensions; Sales › Quotations; Purchasing › Debit Notes; Settings › Import Data and Labels.
