# Design decisions

Why things are built the way they are, per feature: the choice, the alternatives considered and the reason. Where a choice can be switched off, the setting is named. Read before changing a feature; add an entry when a new feature makes a choice someone could question later.

## P1 Regional settings and country pack

- **Default pack is Pakistan (`PK`).** Existing installs and the demo company are Pakistani; a new install picks a pack in Settings > Company (and in the P5 wizard). Alternative: a neutral default. Reason: no behaviour change for current users. Switch: `regional.country_pack`.
- **Dates are stored in the company timezone, not UTC.** `app.timezone` is set from `regional.timezone` at boot, so `now()` and stored timestamps use the company's local time. Alternative (the roadmap's suggestion): store UTC and convert on display. Reason: one company per database and one timezone per company; converting every `now()`, date filter and period-lock comparison would be a large, risky change with no benefit for a single-site deployment. Easy to revisit: only `Regional::applyTimezone()` sets it.
- **The `base_currency` setting is authoritative.** `currencies.is_base` follows it (`Currency::markBase`). It can only change while no journal exists (hook `Regional::lockBaseCurrencyWhen('finance.journals', ...)`). Alternative: keep `is_base` as the source. Reason: one place to read, and the lock stops silent revaluation of posted history.
- **Party and company tax IDs, and invoice export fields, are JSON keyed by the pack's field keys** (`tax_ids`, `export_fields`, `company.tax_ids`). Alternative: a column per country field. Reason: packs can add fields with no migration. Old columns (NTN, STRN, CNIC, FI/GD numbers) were migrated into them.
- **REX number and statement of origin stay generic company settings**, not pack fields. Reason: EU GSP/REX applies to many exporting countries.
- **Pack fields have a `printed` flag.** The company CNIC is not printed on documents, as before.
- **Global helpers `regional()` and `base_currency()`** (`app/helpers.php`). Reason: used in about 90 places, including Blade.
- **Demo data stays a Pakistani sports-goods maker** but reads its sample tax IDs and export fields from the active pack.
- **A new base currency must exist in Currencies; keeping the current one is not re-checked.** Reason: a fresh install can save company settings before currencies are seeded.
- **Deferred:** address format per country; `week_start` is stored but not used yet (calendars/reports can adopt it); new strings go through `__()` in P6.

## P2 Module toggles and editions

- **Required vs optional modules.** Always on: core, people, catalog, inventory, finance, reports, opening. Optional: purchasing, sales, delivery (needs sales), production, payroll. Alternative: make inventory optional too. Reason: stock is the ledger under every edition the roadmap defines; making it optional would touch almost every module for no edition that needs it.
- **Source of truth until P4:** setting `modules.enabled` (list of optional keys). NULL means everything, so existing installs and tests are unchanged. Editions are config (`config/editions.php`); the active edition is the one matching the enabled set, else "Custom".
- **Enforcement in four places:** optional module routes get `module:{key}` middleware (404); a `Gate::before` denies every permission owned by a disabled module, Super Admin included (so `authorize()`, `@can`, `can:` all block); menu, reports and the role editor hide them. To make the deny rule run first, Spatie's automatic gate registration is switched off (`config/permission.php`) and its identical check is registered after ours in `AppServiceProvider`.
- **Production-only master data** (Catalog routes and BOMs, Core stages) are tagged `production` through new optional `module` fields on `PermissionSet` and `NavItem`, plus route middleware.
- **Degrading:** planning hides make/contractor inputs and `Planning::savePlan()` refuses them when production is off (and refuses buy when purchasing is off); the return screen shows rejection numbers without links.
- **Reports** declare `modules()`; default from their folder (Production, Purchasing, Sales, Hr → payroll), with overrides for costing and contractor/stage stock reports. A hidden report answers 404.
- **Not done:** opening file types of disabled modules stay listed; dashboard widgets are not split per module (they show nothing when the module is unused).

## P3 Configurable payroll rules

- **Company default stays in settings; extra policies are rows.** Employees without a policy use the default (Settings > Payroll). Reason: existing installs and tests keep working unchanged; the default can never be deleted.
- **"Employee group" = the employees assigned to a policy** (`employee_payroll_policies`, owned by Payroll, so People's tables are not written by another module). Alternative: tie policies to employee type or department. Reason: one simple assignment covers both and can be changed per person.
- **Attendance stays a monthly summary.** Late grace is applied per late arrival using the new `late_count` (late hours − arrivals × grace). Per-day attendance would be a much bigger change.
- **Negative net "write off"** posts the deficit to Salaries (Dr) against Wages Payable (Cr) so the employee's payable is cleared; "block" keeps the deficit visible on the draft and refuses posting.
- **Net rounding** (nearest 1/5/10/100, half up) only for positive nets; the difference is a line item and part of the salary expense, so wages payable always equals net pay.
- **Loan priority "advance first"** caps the loan installment to what is left; the unpaid part stays on the loan balance.
- New attendance fields default to NULL, and new settings default to the old behaviour, so results for existing data are unchanged.

## P4 Licensing, installer and safe updates

- **One Ed25519 key pair signs both licences and update packages.** Alternative: separate keys. Reason: one secret to protect; easy to split later (the package verifier takes the key as a parameter).
- **Public key from config/env (`LICENSE_PUBLIC_KEY`)**, empty by default. Without a key or licence the app runs unrestricted (all modules) and refuses updates. Reason: no lock-out; existing installs keep working. Embed the real public key in `config/iproduction.php` for release builds if you prefer.
- **Installation id** is a random UUID in `storage/app/private/installation-id` (not a hardware fingerprint). Reason: stable, private and works on any server; moving servers means copying storage (or re-issuing the licence).
- **An invalid licence file is ignored, never locks the system** (reason shown on Settings › About). The roadmap requires that data stays usable.
- **User limit counts active users** and is checked when a user is created or re-activated.
- **Update packages carry the full file list with SHA-256 hashes inside the signed manifest**; `.env`, `storage/` and `VERSION` can never be written by a package; paths with `..` or absolute paths are refused.
- **Updates need a valid licence** whose support covers the release date. Reason: the roadmap's "expired support blocks updates"; an unlicensed install has no support.
- **No web setup screen**: the command-line installer does the server part (one-time task for the installer person); the setup wizard (P5) does the company part in the browser. Deferred.
- **No automatic file rollback**: on failure the site stays in maintenance mode and prints exact restore steps; replaced files are kept in `storage/app/private/update-rollback/`. Reason: automatic rollback after a half-applied migration is riskier than a guided restore from the verified backup.

## P5 Setup wizard and chart-of-accounts templates

- **Templates rename/renumber the system accounts and add ordinary ones; they never delete accounts.** Every template must map every system key (posting rules use them). Alternative: wipe and recreate the chart. Reason: safe to apply on a seeded install; ids used by money accounts stay valid.
- **Applying a template is allowed only while no journal exists.** After that the chart is edited in Finance › Chart of Accounts.
- **Only codes and names are editable in the wizard grid**; types and system keys come from the template (a system account's type cannot change).
- **Steps are detected from data where possible** (company name changed, pack saved, edition chosen or licensed, template applied, go-live locked) and otherwise marked done by an administrator; progress in the `setup.done` setting.
- **The wizard is a page in Settings, not a forced first-login redirect.** A dashboard banner points to it until it is complete. Reason: never blocks someone who needs to use the system.

## P6 Translation readiness

- **English text as keys (JSON translations) instead of structured keys (`module.screen.label`).** Alternative: structured keys as the roadmap suggests. Reason: Laravel's standard for apps, readable templates, no key invention for ~1,500 strings, missing translations fall back to readable English, and the catalog command gives translators one file per language. Switching later is mechanical.
- **Wrapping was done with a converter, reviewed by the test suite**; text mixed with values is split into translatable fragments (not ideal for word order in some languages; listed as deferred).
- **The untranslated-text check is a heuristic** (text runs with letters outside Blade/PHP constructs, plus static UI attributes); mixed text with `{`, `$`, `&` is not flagged.
- **Language order:** user's choice, then company default, then `APP_LOCALE`. Dates and numbers keep following the regional settings (P1), not the language.
- **RTL:** layouts use logical utilities; printouts keep their left-to-right CSS for now (dompdf has limited RTL support).

## P7 Tax engine

- **Tax codes, groups and rules live in Finance; documents reference a tax group per line.** Alternative: codes directly on lines. Reason: a line needs several taxes (sales + further tax) and groups are what users pick.
- **Rule matching:** direction + party tax status + item tax category, NULL = any, the most specific rule wins (status counts more than category). No rule = no tax.
- **Old flat `tax_rate` kept** on invoice/credit note lines for existing data and callers; when a line has a tax group, the group wins and the line's `tax_rate` holds the combined rate for display.
- **Changing the default tax on a line needs `tax_codes.override`** (checked in the services and the bill form).
- **Per-document rounding** puts the difference for each code on the line with the largest tax, so lines still add up to the document totals; with inclusive prices the net is entered amount − rounded taxes, so net + tax always equals what was entered.
- **Withholding is applied at payment (we withhold) and at receipt (customer withholds), not at invoice time.** Reason: that is when it legally happens in most countries, including Pakistan; invoice-time withholding is deferred.
- **Used tax codes keep their rate and type**: a new rate = end-date the old code and add a new one (posted tax lines refer to the code).
- **Pakistan default codes are a data file** (`Packs/data/PK-taxes.json`) with rates that must be reviewed by the company's tax adviser (18% sales tax, 4% further tax, sample withholding rates). They are not loaded automatically; an administrator loads them from Finance › Taxes or the setup wizard.

## P8 Exchange rates and FX revaluation

- **FX accounting is a setting, off by default** (`finance.fx_accounting`, Finance › Exchange Rates). Reason: the project's data rule keeps foreign books without rates and recognizes base value on conversion; P8 adds proper FX accounting without changing anyone's books until they switch it on. Switching on revalues nothing silently: it fills base amounts for earlier journals at the rate on their date and refuses while a rate is missing.
- **Base amounts are a second set of columns on journal lines** (not separate journals). Transaction-currency books, party ledgers and existing reports are untouched; base-currency views sum the new columns.
- **With FX accounting on, conversions no longer credit Foreign Receipts Realized** (sales are already valued in base currency at the invoice rate); the clearing account takes the base received and the gain/loss is realized. Off, conversions work exactly as before.
- **Rates are "base units per 1 foreign unit"** and the latest rate on or before the document date applies.
- **Filling base amounts on earlier journals updates only the derived base columns**; amounts, accounts and dates of posted journals are never changed.
- **Revaluation covers money accounts, receivables and customer advances** (payables are base currency only in this system). It reverses on the 1st of the next month.

## P9 Bank reconciliation

- **Statement and book lines are matched through a link table** (`bank_matches`, grouped), allowing one-to-many and many-to-one matches without changing journals.
- **Sign convention:** statement amount + = money in, − = money out, the same sign as debit − credit on the bank's book lines, so matching compares equal numbers.
- **Auto-match only when the choice is clear**: one candidate with the same amount within the date window (setting `bank.match_days`, default 7), or a single candidate whose journal text contains the statement reference. Everything else is left for manual matching.
- **Finalizing needs a zero difference and no statement lines missing from the books**; it stamps the cleared journal and statement lines. Reversing a journal with a reconciled line is refused until the reconciliation is reopened (permission `bank_reconciliations.override`, reason logged). Only the latest reconciliation can be reopened.
- **The file reader moved to `App\Support\Imports\RowsImport`** (Opening keeps a subclass) so other imports reuse it.

## P10 Debit notes and credit control

- **Debit notes credit a new system account, Purchase Returns and Allowances (5150, cost type)**, not Inventory. Reason: a price difference or claim usually concerns goods already used or sold; stock returns keep using Purchase Returns (which move stock at lot cost).
- **A debit note against a bill is set off immediately** (up to the bill's balance); the rest is vendor credit, applied to another bill or refunded.
- **Default credit mode is "warn"**: existing installations keep working; administrators choose block or override in Settings › Credit control. Customers without a credit limit are only checked for overdue invoices.
- **Exposure uses the customer's ledger balance (net of advances) plus open, uninvoiced order value**, all in the customer's currency.
- **The check runs on order approval and on delivery allocation**, through a keyed pre-approval hook in `DocumentWorkflow`, so other modules can add checks the same way.

## P11 Dimensions

- **Two fixed slots on journal lines** (`dimension1_id`, `dimension2_id`) rather than a generic tag table. Reason: the roadmap asks for up to two; columns are fast to report on and simple to index.
- **Default order: line → journal entry → party on the line → source document.** Item values win on sales lines, the customer fills what the item leaves empty.
- **Required accounts are flags on GL accounts** set on the Dimensions screen ("settings decide which accounts require a dimension"). A required dimension that is switched off is not enforced.
- **Dimension values are never deleted once used** (journal lines, defaults, vouchers); they are deactivated.

## P12 Quotations

- **Revisions share the number and add a revision counter** (`QT-26-0001 R1`). The old revision is kept read-only with status "revised". Reason: customers refer to one quotation number.
- **Quotations do not use Draft → Approved → Posted**: they have no accounting effect; their own statuses (draft, sent, accepted, rejected, expired, revised) are logged instead.
- **Converting accepts the quotation and creates a draft sales order** (the normal order approval, including the P10 credit check, still applies). Partial conversions track the ordered quantity per line.
- **Expiry is a daily scheduled job** (`quotations:expire`, 00:20) for draft and sent quotations past their validity.

## P13 Master-data import

- **One transaction per file, all or nothing.** Alternative: chunked commits with a resume point. Reason: master-data files are thousands of rows, not millions; a partial import is harder to fix than a re-run. Chunking is deferred.
- **The dry run and the import read the same file and the same rules**; the import re-runs the check and refuses if anything fails, so a file changed between the two cannot slip through.
- **Each type also needs its own permission** (e.g. `customers.create`), so the import screen never gives more rights than the normal screens.
- **A price list is an update of the items' default prices** (no separate price-list entity exists yet).
- **BOM rows go into a draft BOM version** that is approved on the BOM screen as usual (separation of duties unchanged).

## P14 Barcodes and labels

- **Labels are PDFs sized to the label** (one label per page) for thermal label printers, or an A4 grid for sheet labels. Reason: works with any printer driver, offline, no printer-specific language (ZPL/EPL).
- **A variant's barcode value is its own barcode, else its SKU**; scanning also accepts a one-variant item's code.
- **Scanning uses keyboard-wedge input** (the scanner types and presses Enter); no browser camera or device API, so it works with any USB scanner.
- **The existing `picqer/php-barcode-generator` dependency is used for Code 128** (instead of writing the symbol table by hand); QR uses Bacon QR Code, already installed for two-factor login.

## P15 – Optional email
- **Email is off by default**, and turning it on needs an administrator to enter an SMTP server. This is the only exception to the "no outside service" rule in AGENTS.md, and only when the company chooses it. Alternatives: no email at all (the roadmap asks for it), or always-on (breaks offline installs).
- **In-app copies stay synchronous; email copies are queued.** A queue outage therefore never hides an alert, and a slow SMTP server never slows down a user's action. Alternative: queue everything (simpler, but a stopped worker would hide the alert that says the worker stopped).
- **The SMTP password is encrypted with the app key** and is write-only on the screen. Losing APP_KEY means re-entering it, which is acceptable.
- **Digest = in-app + one email a day at 17:40** (end of the working day) for the last 24 hours. Hour is easy to change in `routes/console.php`.
- Channel choice per user and type; the default is in-app only, so nothing changes for existing users.

## P16 – Security hardening
- **CSP keeps `'unsafe-eval'`, uses nonces for scripts, and allows inline styles.** Alpine's standard build evaluates expressions, and the UI relies on many inline Alpine expressions; the Alpine CSP build would mean rewriting them all. Nonces still block injected `<script>` tags and inline handlers, which are the common XSS payloads. Style attributes are everywhere, so `style-src 'unsafe-inline'` stays (style injection is low risk). Alternatives: hashes (brittle), the CSP build (large rewrite).
- **CSP is enforced by default** rather than shipped as report-only. The roadmap asks to run report-only first; I did that verification myself with a real browser over every reachable screen and print (0 violations), so enforcing is safe. The setting can drop it to report-only or off.
- **Rate limits are per user and per target** (screen, report, document — for prints the full URL without `pdf`, so a ledger per account is its own document), not global per user. The form-submission harness and normal work touch many screens quickly; per-target limits stop hammering one heavy action without blocking ordinary use.
- **Mandatory 2FA is off by default.** Turning it on by default would lock existing administrators out of everything but their profile on upgrade, and every installation needs an authenticator app first. It is one switch in Settings › Security, recommended in SECURITY.md.
- **Lockout defaults: 10 attempts, 15 minutes.** The per-minute throttle already slows guessing; the lockout stops slow, long-running guessing. Each lock alerts administrators. Alternative: lock until an admin unlocks, which is a denial-of-service risk on a known username.
- **Password policy defaults: 10 characters, letters and numbers.** There is no offline breached-password list. Mixed case and symbols are optional (NIST 800-63B advises length over composition rules).
- **The Secure cookie follows the request scheme**, not a fixed `true`. Many installs run on plain-HTTP office networks, where a fixed Secure flag would make sign-in impossible. `SESSION_SECURE_COOKIE=true` forces it.
- **Other sessions are ended by deleting rows from the database session store** (the default driver), plus replacing the remember token for every driver. Laravel's `AuthenticateSession` middleware was not added: it would also sign out an administrator who changes their own password from Settings › Users.
- Laravel 13.45 → 13.46 (patch-level `composer update laravel/framework --with-dependencies`) clears the published advisories.

## P17 – Data retention
- **"Financial audit entries" = audit entries whose subject is a posted Document** (anything implementing `Document` with `posted_at`: invoices, receipts, vouchers, bills, GRNs…), kept as long as the documents. Entries about drafts that never posted, master data and settings follow the retention period. Alternative: keep every entry of document types (keeps a lot of draft noise); keep everything (no retention at all).
- **Retention defaults**: audit log 3 years, read notifications 180 days (unread kept until read), failed jobs 30 days, temp files 24 hours. Minimums stop a typo from wiping recent history.
- **Own `housekeeping:run` instead of `model:prune` alone.** Laravel's Prunable is used for the models we own (Activity subclass, HousekeepingRun). The non-model data (notifications, failed jobs, sessions, files) needs plain rules, and every rule should be recorded in one history for the Settings report.
- **Backups get a 7-day floor** rather than a "keep newest N files" rule. Pruning only runs after a successful backup, so the newest backup is always there; the floor stops `--keep=1` or a low `BACKUP_KEEP_DAYS` from shortening history. Existing behaviour and tests are unchanged.

## P18 – Monitoring
- **Heartbeats in a database table**, not the cache: the cache can be the array/database store or be cleared, and the health screen and `/up` must see the same values.
- **A stopped scheduler is detected from web requests** (at most every 10 minutes, only after it has run at least once), because a scheduled check cannot run when the scheduler is dead. Alternatives: an external cron ping (an outside service, against the standalone rule), or nothing.
- **`/up` fails only for Redis, or a scheduler/queue that used to run and stopped.** Fresh installs, and installs that never started a worker, stay "up", so a load balancer does not take the app offline over a missing worker. The health screen still shows these as warnings.
- **The restore check runs weekly** (Sunday 04:10). It needs rights to create a scratch database; if those are missing, the failure is reported, which is the point.
- **Thresholds** (26 h backup, 8 days restore check, 10 min scheduler, 15 min queue, 5 GB disk) are settings, editable on the screen.
- **The support bundle redacts by value** (every secret-looking environment and config value, the SMTP password) **and by pattern** (password=, Bearer, base64 keys, emails). Email addresses count as personal data. It holds no business data.
- New permissions `system.view` and `system.export`; Admin has them automatically.
- **DemoDataTest reads the status with `getStatusCode()`**, which works for file downloads (BinaryFileResponse) too; the assertion is unchanged. The support-bundle route is the first GET route that returns a file.

## P19 – Performance
- **Volume data is bulk-inserted**, not posted through the services. Posting 50,000 invoices and 500,000 movements through `DocumentWorkflow`/`StockLedger` would take hours. The seeder keeps the data consistent instead (journals balance and the check is enforced, stock balances are rebuilt from the ledger, invoices older than 30 days are paid and allocated). It runs only on `*_perf` databases.
- **Measured through the HTTP kernel in-process** (`perf:measure`), not with a browser: repeatable, counts queries, needs no server. Browser rendering time is not included.
- **Targets: screens < 1 s, standard reports < 5 s** (the roadmap's examples), on the development container.
- **The dashboard's shortage count runs in SQL**, duplicating `Planning::picture()`'s shortfall rule; a test keeps the two in agreement. Alternative: cache the count (stale numbers on the dashboard).
- **Planning shows 50 open lines per page**, due first. Thousands of rows in one page are unusable anyway.
- **Performance tests count queries, not milliseconds.** Timings vary by machine and would make CI flaky; query counts that do not grow with data catch the N+1 regressions that caused the slow pages.
- The old `stock_movements(lot_id)` index is **replaced** by `(lot_id, movement_date)`, not kept alongside it: same left prefix, one less index to maintain on the largest table.

## P23 – Salary history and daily wages (Tier 1)
- **History lives in People** (`salary_revisions`), the module that owns employees; Payroll reads it through `SalaryHistory` and registers the "used by a posted payroll" check, so no module writes another's tables.
- **`employees.monthly_salary` stays** as "rate in force today" (synced), so screens, exports and reports keep working; payroll never reads it when a history exists.
- **Mid-month change default: from the next month** (a change dated the 1st applies that month); "split by days" is a policy option. The user did not choose; this was the proposed default.
- **Back-dated increases become arrears**, never edits of posted payroll. Only base pay is re-worked (not attendance deductions or overtime of old months); decreases are not clawed back automatically (a deduction is a decision for HR).
- **Daily-wage pay comes from the monthly days-present count** rather than a daily register: it fits the existing attendance entry; a half day pays (1 − half-day fraction) of a day, paid leave is paid.
- **"Wage" keeps meaning piece rate** (renamed "Wage (piece rate)" in the list) and daily wage is a third type, so existing data and wage-work rules are unchanged.
- **A rate with a history cannot be edited on the employee form**: changes go through Pay history so every change has an effective date and reason.
- New permission **`salary.edit`** (record pay changes), granted to the HR role; `salary.view` still needed to see amounts.

## P24 – Payroll income tax and contributions (Tier 1)
- **Rates are country-pack data, edited per company**, not code: a Finance Act changes them every year. The 2025-26 Pakistani slabs, EOBI and PESSI values are starting points marked "verify with your tax adviser"; a new tax year is a new table (the latest table on or before the month applies).
- **Monthly tax by annual projection** (taxable to date + this month + regular pay for the rest of the year; tax not yet withheld spread over the months left). This is the usual employer method and corrects itself after pay changes. Alternative: annual tax ÷ 12 on the current salary (wrong after a mid-year change).
- **Both switches are off by default** so existing payrolls do not change on upgrade; "Load country defaults" fills the tables.
- **Contribution schemes are generic** (employee/employer %, fixed or capped-gross base, wage limit, members with registration numbers) instead of EOBI/PESSI code, so SESSI, KPESSI or a company scheme need no code.
- **Statutory deductions come before loans and advances**: they are owed by law whatever else is recovered.
- **Separate accounts** (Salary Tax Payable 2520, EOBI and Social Security Payable 2530, Employer Contributions 6120) rather than reusing Withholding Tax Payable, so the monthly returns reconcile to one account each. 6150 was taken by "Staff Welfare" in the templates, so 6120.
- The P7 tax-engine test created its own account at code 2520, now used by Salary Tax Payable; the fixture moved to 2590 (test data only, same assertions). Existing installs are safe: the chart seeder takes the next free code when a code is taken.

## P25 – Cheques (Tier 1)
- **Received cheques credit the customer when received**, into a *Cheques in Hand* asset account, and reach the bank only when they clear. The customer's balance is right from day one, the bank balance matches the bank statement, and post-dated cheques are visible as an asset. Alternative: record the receipt only when cleared (customer looks unpaid while the cheque sits in the drawer).
- **Cheques in Hand is a money account** (created per currency on first use) rather than a new system GL account: money accounts already create their ledger account, it shows in money balances, and no seed or template change was needed.
- **A bounce reverses the original journal exactly** (`JournalPoster::reverse`) and re-opens invoices with negative allocation rows; nothing is edited or deleted. The document is marked *reversed* with the reason.
- **Issued cheques credit the bank when the payment is posted** (as before); the register only tracks presentation, so the bank reconciliation (P9) still matches by date.
- **Payments with withholding and receipts whose advance was later applied elsewhere are not reversed automatically**: those need an accountant's voucher so tax statements and allocations stay correct.

## P26 – Leave and final settlement (Tier 1)
- **Leave requests are approve-only documents** (no posting): leave has no accounting effect until payroll. Approval reuses the document workflow, so separation of duties and the approvals inbox apply.
- **Balances are computed, never stored**, like ledgers: carried + entitlement + adjustments − approved. Adjustments are append-only.
- **Approved leave feeds attendance through an explicit "Fill leave" action** instead of silently overriding typed attendance; leave across months is split by calendar days to the half day.
- **Entitlement is pro-rated by whole months in the joining year**; carry-forward is capped per type; encashment uses the same daily rate as attendance deductions.
- **Gratuity is off by default, expensed at settlement**: last monthly salary ÷ 30 × days per year (default 30) × completed years (or part years if chosen), minimum service (default 1 year). X1 (provident fund) will extend the same settlement.
- **The settlement covers only the exit month**; earlier months go through payroll, so pay is never worked out twice. The settlement is a Payable, paid with the normal payment screen.

## X1 – Provident fund
- **The fund is a liability ledger per member** (Provident Fund Payable tagged with the employee), not a separate trust ledger: most small factories run PF within the company books; a separate trust can be added later.
- **"Basic" = the month's salary or daily wage earned** (there is no separate basic/allowance split of salary in the system); "gross" = taxable pay including overtime and allowances.
- **Vesting applies to the employer share only**; the member's own share is always theirs. Unvested amounts are credited back to the employer PF expense. Default vesting `0:100` (fully vested) keeps it simple until a company sets its rule.
- **PF loans reuse employee loans** (a flag and a limit) instead of a new document: same recovery through payroll, same approvals.

## X2 – Bank salary transfer
- **Layouts are data**: an ordered list of columns, each picking a field from a fixed whitelist (plus fixed text), with headers and format settings. No expressions and no templates with code, so a layout cannot run anything and is easy to copy between installs. Alternative: a template language such as Blade/Twig (powerful, but an injection risk and harder for HR staff).
- **The file covers the amount still unpaid** (net − paid), so a partly paid payroll does not pay twice. Producing the file does **not** mark anything paid: the payment is recorded when the bank confirms it, the same way as any other payment.
- **Bank or cash is decided per employee**: cash when there is no IBAN or account number, or when the payment method is "Cash". There is no new flag; the existing payment method field is used.
- **IBAN check = length per country plus mod-97**, done locally (no outside lookup). Existing invalid IBANs stay as stored until the employee is next saved.

## X3 – Approval limits by amount
- **Level 1 stays the existing yes/no switch**: further levels are stored separately, above an amount. Existing installs behave the same with no data migration, and turning approval off for a type still turns it off completely. Alternative: move every type into a bands table (a migration plus two places to keep in step).
- **A document stays Draft until its last level** instead of a new "partly approved" status. No status lists, filters or reports change. The levels given are shown on the document and in the inbox.
- **An approval records the base amount it covered.** A later amount above it no longer counts. This handles both "amount increased after approval" (back to Draft, logged) and a partly approved draft that was edited, with one rule.
- **No exchange rate means every level applies.** A missing rate must not let a large foreign-currency order skip the director.
- **A level's permission is any existing `*.approve` permission**, by default a new `high_value_documents.approve`, so a company can reuse a role it already has.
- **Documents approved before X3 have no approval rows** and are not sent back for approval when edited.

## X4 – Purchase requisitions
- **Requisitions are approve-only documents** (no posting), like leave: they create no stock or accounting effect. The progress statuses (partly ordered, ordered, closed, rejected) are set by the service.
- **Ordered quantity is recomputed from the linked PO lines** instead of being added up as orders are made. Cancelling, closing short, deleting or editing a PO keeps the requisition right automatically, and a PO can never count twice.
- **The approval amount is the estimated total**, entered only by people who may see costs. A requisition raised without rates needs level 1 only. The alternative (valuing at standard cost) would show cost to store staff.
- **Rejected is a separate status from cancelled**: the creator cancels, an approver rejects. Both keep the reason.
- **One draft PO per vendor**: grouping only by vendor (not by date or required date) is the usual practice; buyers can split a draft PO afterwards.

## X5 – Quality inspection on receipt
- **A stock status, not only a location**: waiting goods get the new status *Under inspection*. Every issue and reservation path already accepts Available stock only, so nothing else had to learn about inspection. The inspection location is optional, for physical separation.
- **The receipt still posts the purchase** (inventory and payable at cost), because the goods are ours once received. Rejection is handled by the existing purchase return. Holding back the payable until inspection would change the vendor ledger and the three-way match for every receipt.
- **The rejected quantity creates a purchase return, not a purchase return plus a debit note**: in this system a posted purchase return already debits the vendor (Dr Accounts Payable). A second debit note for the same goods would credit the vendor twice. A debit note remains available, linked to the return, for extra claims.
- **Categories needing inspection are a setting** (a list of category ids) rather than a new column on the shared lookups table.
- **Accepted + rejected must equal the quantity received**: one inspection per receipt line keeps the stock moves and the rejection rate simple. Partial inspection is deferred.

## X6 – Budgets
- **Twelve month columns on a budget line** instead of one row per month: a budget is entered and imported as a year grid, and budget vs actual reads one row per account. Indexed by budget and account; at most a few thousand lines per version, so it is fast without a generic table.
- **Versions are separate budgets with one active per fiscal year**: comparing or switching versions needs no extra history table, and copying makes a revision.
- **Actuals are read from journal lines in base currency** (the same as the financial statements). Foreign-currency journals that were never converted are not budget actuals.
- **The check is year to date, not per month or per year**: spending early in the year against later months' budget is usual. A per-month check would block it, and an annual check would catch overruns too late.
- **Purchase orders count against one chosen account**: stock purchases are not expense heads until consumed, so the company picks the account that holds its purchases budget. Without it, purchase orders are not checked.
- **"Require approval" uses a permission (`budgets.override`) on approve or post**, through the existing workflow hooks, instead of a separate approval queue: the X3 levels and the inbox still apply.

## Y1 – Custom fields
- **One value table with typed, indexed columns** (string, text, number, date) and indexes on `(field, value)`, instead of:
  - **JSON on each table**: filtering needs JSON paths or generated columns added at run time, which means schema changes from the UI;
  - **a column per field added by ALTER TABLE**: DDL from the UI, table locks, and migrations that drift per customer;
  - **a text-only EAV table**: a filter would cast and scan every value.
  A filter here is an index seek on `(field, value)` joined back by record id. Multiple choice is stored as `|a|b|` and matched with LIKE: not indexed, but limited to that field's rows.
- **Values live outside the record**, so the document lock does not block them. Like the export shipping fields, custom fields stay editable on approved documents and have no accounting effect.
- **A restricted field reuses the sensitive-data permissions** (cost, profit, salary, bank balance) instead of a new permission per field, so access follows the roles already set up.
- **The key and type cannot change once values exist**: stored values would no longer match. A new field replaces it, and the old one is made inactive.

## Y2 – Print templates
- **Settings, not markup**: a template is a validated settings array rendered by one escaped Blade view. A template language (Blade, Twig, Mustache) would be more flexible, but even a sandboxed one is an injection and maintenance risk. The fixed set of options covers the layouts customers usually ask for.
- **The built-in printouts stay** and are used whenever no template is chosen or set as default. Existing installs print exactly as before, and the standard layout is always one click away.
- **Each module describes its own documents** (`TemplateType`), so adding a document type to the designer needs no change to the designer itself.
- **The export file is plain JSON** with a format marker and version. Importing re-validates everything, and the imported template is never made the default automatically.

## Y3 – Mobile approvals and owner dashboard
- **A separate light layout at `/m` that reuses the desktop services**, instead of making every desktop screen responsive or building a native app. The approval screen calls the same `DocumentWorkflow`, so there is no second set of approval rules.
- **Reject keeps the document as a draft** (and voids partial approvals), rather than cancelling it: the creator can fix and resubmit, and cancelling stays a deliberate act with its own permission.
- **The approval notice is sent when a draft is created** because the system has no separate "submit" step. It is **opt-in** (off until a user chooses in-app, email or digest), because the bell already counts documents awaiting each user's approval. Turning it on for everyone would add a notification for every draft.
- **The service worker never caches HTML or data**, only built assets and icons, so a lost phone holds no business data offline. There are no push notifications, because they need an outside push service, against the offline/standalone rule.
- **The phone has its own idle timeout** (default 30 minutes): phones are lost more easily than office desks. Livewire requests from `/m` pages are recognised by their referrer.

## Y4 – Attendance-device import
- **ZKTeco support reads the terminal's attendance log file (`attlog.dat`)** instead of talking to the device over its network protocol. The file format is the same across ZKTeco-compatible models, works fully offline, and can be dropped in a folder for the hourly import. The UDP/TCP protocol differs by firmware and cannot be tested without hardware. A network driver can be added later behind the same `AttendanceDriver` interface.
- **Punches are append-only**, with a unique key on device, user number and time: a re-import adds nothing, and corrections void or add with a reason, so the original record stays.
- **Daily attendance is recomputed from punches, never typed**, and the monthly attendance is updated only by an explicit "Apply to month". The existing monthly grid and payroll keep working for companies without devices, and a posted month cannot change.
- **The scheduled-import folder is a name under `storage/app/attendance`**, not a free server path: a user with device settings cannot make the import read arbitrary files, whose content could otherwise show up in the error messages.
- **A day with one punch counts as present but is flagged** "missing punch" for HR to correct, rather than counting as absent: a missing clock-out is usually forgotten, not absence.

## Profile history (customer / vendor / employee / contractor)
- **Sections registered by each module**, not a profile page that queries every table, so modules stay independent and a new module adds its records with one registration.
- **Built on the existing profile pages, not a new combined person table**: the records and indexes already exist, and the `party_id` already groups roles of one business.
- **The timeline is built from dated documents, not the change history**: the change history records which system user made a change, and users are not linked to employees.
- **Totals are per currency and leave out cancelled and draft documents**, which are still listed. A combined figure across currencies would need exchange rates that customer documents deliberately do not use.
- **Loaded after the page, last 12 months by default**: long-serving workers and busy customers can have thousands of rows.

## Integrity audit (December 2026)
- **Never COUNT + 1. Numbers come from the central helper, highest + 1, under a lock, assigned on save.** `DocumentNumber` keeps its locked counter (it also serves Settings › Numbering), but never issues a number at or below the highest one already stored in the type's table. That closes the three ways the counter could fall behind: codes imported at go-live, codes typed by hand, and a "next number" set too low. Only values in the exact format count, so a code typed in another shape is ignored, and soft-deleted rows count, so a number is never reused.
- **The retry (`Atomic::save`) is for new records only, and never for posting.** After a rollback, Eloquent still treats a saved model as clean, so retrying an edit would silently skip its changes; posting changes models loaded before the transaction. Posting cannot collide on a number any more, and a deadlock there shows a plain "try again" message.
- **A document's number cannot change once saved**, enforced in `HasDocumentWorkflow`, so no form or service path can overwrite it.
- **Rows another user may change at the same moment are re-read under a lock** before they are checked: credit notes being allocated, rejections being decided, PTC stages, bank lines being matched, deliveries being packed, and drafts being deleted (`DocumentWorkflow::deleteDraft`).
- **An item counts as in use when any of its variants is**, so every module's variant checks also protect the item. Drafts and setup records (quotations, receipts, expense heads, tax codes, departments…) count as use, because deleting what they point to breaks their pages.
- **Only an Admin may give or remove the Admin role, or change an Admin's account**: Admin passes every permission check, so the "edit users" permission alone must not be able to grant it.
- **The invoice subtotal is the amount before tax**, so Subtotal − Discount + Tax = Total also with tax-inclusive prices. Invoices posted before the change keep their stored figures.

## Theme (December 2026)
- **Two themes, Light and Dark; Dim was removed.** It differed too little from Dark to be worth checking every screen a third time. A saved "dim" is read as Dark, so nobody loses their setting.
- **No "System" choice in the switch**, but the app follows the computer until the user picks a theme.
- **One accent (steel blue) on greys.** Green, amber and red are kept for posted, warning and error, so a colour always means something.
- **The company logo sits on a white plate in the navy top bar**, because customers upload logos made for white paper and a dark one would disappear.

## Standardization, Stage 1: controls (December 2026)
- **The period lock, the no-negative-cash rule and the account rules live in `JournalPoster`, not in each service.** Cheques, bank statement entries, wage approval, debit-note refunds, advances and FX revaluation all bypassed the lock because each service had to remember to check it. Checking every journal once closes that for code written later too. A document posted with an override passes its reason to its journals through `PeriodLock::overriding()`, and the override is logged once.
- **Cash is checked against the lowest end-of-day balance from the payment date onwards**, not today's balance. A payment dated last week must not leave last week's cash book below zero, even when later receipts cover it today. Money received and paid on the same day nets off.
- **Bounced cheques and bank statement entries may overdraw** (`JournalEntry::allowOverdraft()`), because they record what the bank already did; refusing them would hide a real overdraft. Payments, vouchers, transfers and charges a user enters never may, unless the account allows overdraft.
- **Control accounts are a flag on the account (`is_control`)**, set for receivables, payables, advances, loans, wages payable and contractor payable. Every line on them must name the party (ERPNext does the same), so party ledgers always add up to the account.
- **A cash or bank account's own ledger is posted only through that cash or bank account**, so the cash book and bank reconciliation never miss a line. The voucher form now lists only accounts that can take postings.
- **Piece work recorded without a PTC is a wage expense** (Salaries for employees, the new Contract Labour account for contractors). Only labour on stock (a PTC, a contractor job, material processing) adds to Inventory, otherwise stock value would include labour on nothing in stock.
- **A piece-rate worker's net rounded down reduces the pay cost** (Dr Wages Payable, Cr Salaries), the same way rounding up adds to it, so wages payable equals what is paid.
- **Reports that default to "this year" use the fiscal year** from Settings › Company (Pakistan: July to June), not 1 January.

## Standardization, Stage 2: chart of accounts levels (December 2026)
- **An explicit group flag instead of "has accounts under it".** ERPNext, SAP Business One and Tally all mark groups explicitly. A new, still empty group must already refuse postings, and an account with postings must never turn into a group silently because someone placed an account under it.
- **One top-level group per account type**, named after the type. The balance sheet and P&L still group by type and term, so nothing in reports depends on the names. A company can add groups in between (for example Current Assets › Receivables) without touching posting rules, which use `system_key`.
- **Existing installations are converted, not reset:** parents become groups, and loose accounts go under the group of their type. A parent that already had postings keeps them and its balance shows in the group total; it just takes no new postings.

## Standardization, Stage 3: vouchers (December 2026)
- **Voucher numbers are given to journals at posting, not to draft documents.** The type depends on the cash or bank account, which can change while a document is a draft, and a number cannot change once given. Giving it in JournalPoster also numbers every cash movement from every module (loans, advances, landed costs, payroll payments, refunds) without each one having to remember. Drafts keep their document number, much as SAP Business One shows a document number and a journal number.
- **Customer receipts and payments stay as the party-settlement vouchers**, because they carry invoice and bill allocation, advances, withholding tax and cheques. Receipts and payments from other sources, over several lines, use the voucher form's receipt and payment modes. Merging everything into one multi-line table would have meant rebuilding allocation for several parties at once, for no gain in the books.
- **Reversal is a registry (`Support\Documents\Reversals`) with per-module handlers**, like the other registries, so the shared Reverse button never special-cases a module. It refuses rather than guesses whenever undoing would leave something inconsistent (cheques, applied advances, withholding, paid bills, payroll fines, reconciled bank lines).
- **Reverse is its own permission**, granted to Admin by default, because undoing a posted voucher is as sensitive as approving one.
- **Bounced cheques keep their own flow in Cheques**, because a bounce also records bank charges and the cheque's status.

## Standardization, Stage 4: closing and reports (December 2026)
- **The year-end close posts real journals flagged `is_closing`**, as ERPNext's period closing voucher does. QuickBooks instead rolls profit into retained earnings when reports run. Real entries make Retained Earnings visible in the ledger and the trial balance. Leaving the flagged journals out of the P&L-type reports keeps a closed year's figures readable.
- **Closing per currency:** foreign documents stay in their currency, so each currency's income and expenses close to Retained Earnings in that currency. With FX accounting on, the lines carry their exact base amounts, so base balances close to zero too.
- **The cash close is a count with a second-person sign-off and a lock on that cash account only**, like Odoo's point-of-sale session close. Banks are closed by bank reconciliation instead. The general period lock stays a separate, deliberate last step on the checklist, because a cash count must not freeze every other account.
- **The trial balance's totals add only the accounts at the bottom of what is shown**, so groups are not counted twice. A group that took postings before it became a group adds its own part, so old data still balances.

## Standardization, Stage 5: accounting treatments (December 2026)
- **GRNI has no party.** The vendor is owed when the bill arrives, as in ERPNext and SAP Business One. Which receipts are waiting for bills is answered by the new report from `grni_open` per receipt line, not by a party ledger.
- **Receipts posted before GRNI keep crediting the vendor** (NULL `grni_open`), because moving their value now would double-count what their bills or payments already settled.
- **FX accounting is on for new companies only.** Switching it on for an installation that has posted would value its history at rates it never entered. The existing switch (with its backfill) is left for the company to use deliberately.
- **Gratuity accrual is the usual payroll approximation** (salary ÷ 30 × days per year ÷ 12 each month), not an actuarial valuation. IAS 19 strictly needs actuarial measurement for a defined-benefit gratuity, so the company's accountant should true it up yearly; that is listed for the accountant in the pull request.
- **The provision is one account without a party.** Each payroll line stores its accrual, so the final settlement knows each employee's accrued amount without employee ledgers showing a provision as money owed today.

## Standardization, Stage 6: payroll and attendance (December 2026)
- **Pay components are assigned with dates, not edited in place**, as Frappe HR's salary structure assignments are. A raise or a new allowance is a new assignment from a date, so past payroll can always be explained.
- **One Pay Setup page** for components, shifts, holidays and weekly off days, rather than four more HR menu links, because these are set up rarely.
- **Shift resolution is employee → department → company.** Frappe HR uses employee then default, and Zoho People assigns by department, so the combination is the common superset.
- **Early-leave deduction is a policy option, off for existing policies.** Turning it on everywhere would change existing employees' pay without anyone choosing to.
- **Absent days are a separate attendance field** rather than being added to unpaid leave, so the payslip shows "Absent days" and "Unpaid leave" apart, and leave balances stay untouched.

## Standardization, second pass (December 2026)
- **Expense and service bills are vendor bills with expense lines**, as in SAP Business One, Odoo and ERPNext, where a purchase invoice can carry service lines with no receipt. The old payable expense bill stays only for history, so no posted document had to be converted.
- **Report rows are cached by data version, not by time alone.** The version is the latest activity-log, journal and stock-movement ids, so a posting or any logged change shows at once, and paging through an unchanged report reuses the rows. SQL paging per report would have meant rewriting every report's build().
- **The FX backfill stays in one transaction but is set-based.** A queued job would leave the ledger half-valued while it runs. The set-based update is fast enough for a web request at the volumes measured (`perf:seed`).
- **Loans and advances can be reversed only while payroll has not touched them.** Once an installment is recovered, or sits on a draft payroll, undoing the loan would need undoing the payroll too, so the screen says to settle it with a voucher instead.

## Contractors, makers and commission (January 2027)
- **Makers are contractors with Kind = Maker**, not a new kind of party: they work on the company's material, are paid per piece through Contractor Payable and appear on contractor jobs exactly like contractors, so a separate party type would only duplicate that.
- **Commission is a fixed amount per piece**, stored on each piece-work entry next to the labour rate, so a later change never alters past pay. The contractor is owed both as one amount (one payable line); the PTC records labour and commission as separate cost rows (`contractor`, `commission`), both part of the product's cost, so order cost shows them apart.
- **The route's "Done by" is no longer shown or used.** It never decided who could do a stage or how they were paid; the rate always follows the person who did the work. Its one remaining use, the planned labour on Order cost, now takes the wage rate, else the contractor rate plus commission, else the maker rate. The column stays in the database for existing data.
- **A maker on a stage without a maker rate records no piece work** (as for any worker with no rate), rather than falling back to the contractor rate, so a maker is never paid a contractor's rate by accident.

## Team heads are paid for their team's piece work (December 2026)

A wage employee can work under a contractor (`employees.team_contractor_id`). Their piece work keeps the employee on the entry, for the record and the pay sheet, and stores the contractor it is owed to (`wage_work.paid_to_contractor_id`) when it is recorded, so moving the employee to another team never changes past pay. Approval posts the whole amount (employee rate plus the contractor's stage commission, good pieces only) to the contractor payable; payroll skips these entries. Rejected pieces stay unpaid unless an approver with `wage_work.override` pays them. Chosen over paying employees through payroll and the contractor only the commission, because the company pays the contractor and the contractor pays the team.

## Customer wording through the English translation file (December 2026)

A customer may call things by other names (a BOM a *Material List*, a route a *Process Flow*). The code keeps its own words and that customer's branch puts their wording in `lang/en.json` as the English translation (the catalog command keeps existing values), which keeps merges from `claude/dev` small. Messages that built a name into the text were changed to translatable strings with placeholders so this works for them too.
