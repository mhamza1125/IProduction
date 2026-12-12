# Roadmap run: summary

Branch `roadmap` (from `main`). Scope: Phases 1–4 (P1–P19); Phase 5 (P20–P22) was skipped as instructed.
Each feature has a plan in `plans/Pxx.md`, its own commit, and an entry in `PROGRESS.md` (what was built, deferred, test results). Every choice made without you is in `DECISIONS.md`.

**Final state:** all 449 tests pass (3,731 assertions), including the form-submission harness (every action of every screen). Larastan level 6: 0 errors. Pint: passed. `composer audit`: no advisories (Laravel 13.46).

## Completed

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
git checkout roadmap && composer install && npm ci && npm run build
php artisan migrate && php artisan permissions:sync
php artisan db:seed && php artisan db:seed --class=DemoDataSeeder   # demo company
composer test
```

Then see Settings › Setup (wizard), Security, Email, Housekeeping, System health and Modules; Finance › Taxes, Exchange Rates, Bank Reconciliation, Dimensions; Sales › Quotations; Purchasing › Debit Notes; Settings › Import Data and Labels.
