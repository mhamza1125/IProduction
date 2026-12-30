# IProduction

Manufacturing ERP: accounts, orders, purchasing, production, BOMs and inventory.
Built with Laravel 13, Livewire 4, Alpine.js and Tailwind CSS 4 on MySQL 8.

> **Status (December 2026):** version 1.0.0 plus unreleased work (see `CHANGELOG.md`). All phases of the build specification and the roadmap through Y4 are built. 573 tests pass on MySQL 8. What is built, what is open and what a live installation needs: `docs/STATUS.md`.

## What's included

| Area | Details |
|---|---|
| Sales | Customers (each in their own currency, with a credit limit and credit control), quotations with revisions that convert to orders, sales orders, proforma invoices, planning (reserve stock, buy or make), deliveries with packing lists, commercial invoices with export details (HS code, origin, Incoterms, ports, BL/AWB, FI and GD numbers, REX statement), returns and credit notes. |
| Purchasing | Vendors, purchase requisitions converting to orders, purchase orders with approval levels by amount, goods receipts with rejections and over-receipt tolerance, quality inspections, vendor bills (printable), debit notes, purchase returns, landed costs (freight, delivery, duty and other charges added to the goods' cost). |
| Production | PTCs (Product Travel Cards) following each batch through its route of stages, material issue and reconciliation, rejections with reasons, contractor jobs, material processing, piece work for wage employees and contractors (owed once approved), and individual piece rates per worker, stage and item with effective dates. |
| Inventory | Stock ledger by item, stage, status, location and lot; FIFO lot costing; reservations; counts and adjustments; lot traceability. |
| Finance | Double-entry journals posted automatically, cash and bank accounts in any currency, receipts, payments, cheques (including post-dated), currency conversions (PKR typed in as received), transfers, expenses, journal vouchers, ledgers and statements, bank reconciliation with statement import, a tax engine (codes, groups, withholding), optional exchange rates with month-end revaluation, dimensions (cost centres), budgets, fixed assets with straight-line depreciation. |
| Payroll | Salaried, piece-rate and daily-wage staff, salary history, attendance (manual or from attendance devices such as ZKTeco), leave with balances, payroll policies, overtime, income tax and contributions (EOBI, social security), provident fund, loans, advances, fines, final settlements, payslips, bank transfer files and advice letters. |
| People | One profile per customer, vendor, employee or contractor, with every linked document in tabs and totals per currency. |
| Reports | 50 reports with print, PDF, Excel and CSV: trial balance, P&L (also by dimension), balance sheet (current / non-current), cash flow statement, budget vs actual, tax summaries and returns, receivables and payables, stock valuation, production, wastage and yield, order cost, customer profitability, lot trace, payroll tax, contributions and provident fund. |
| Control | Roles and permissions per action, approvals per document type (nobody approves what they created, Super Admin included), an inbox of what is waiting for your approval, period lock, posted documents never edited (reversals, returns and credit notes instead), history on every document, audit log, two-factor sign-in. |
| Setup | First-run setup checklist, country packs (Pakistan, Generic), module editions, document numbering, approvals, custom fields, print-template designer, barcode labels, master-data import, opening balances. |
| Operations | Nightly backups with a restore test and an optional second copy on another disk, alerts in the app when a backup or background job fails, health check at `/up` (database and storage), security headers, go-live import of opening balances, demo company for training. |
| Standalone | No cloud or third-party service and no CDN: everything runs and is stored on your own server, and works without an internet connection. Email is optional (an SMTP server in Settings › Email) and off by default; notifications appear in the app. Passwords are reset by an administrator (Settings › Users). |
| UI | Light and Dark themes, a phone area (`/m`) for the owner dashboard and approvals, keyboard shortcuts, Excel/CSV export on every list, a built-in user guide with videos. |

## Requirements

- PHP 8.3 or newer (8.4 recommended) with `pdo_mysql`, `gd`, `intl`, `zip`, `mbstring`
- Composer 2, Node.js 20+
- MySQL 8.0+
- Redis (production only)

## Local setup

```bash
git clone https://github.com/mhamza1125/IProduction.git
cd IProduction
cp .env.example .env
```

Edit `.env`: set `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (create the database first, `utf8mb4`) and `ADMIN_EMAIL` / `ADMIN_PASSWORD` for the first admin account. Then:

```bash
composer setup
```

This installs dependencies, generates the app key, migrates, seeds (Super Admin, PKR and common currencies, permissions) and builds the front-end assets.

Run the app:

```bash
composer dev
```

Open http://localhost:8000 and sign in with the admin email and password from `.env`. If `ADMIN_PASSWORD` was empty, a random password is printed by the seeder.

### Demo company (optional)

To try the software with realistic data, load a sample sports-goods manufacturer after the normal seed:

```bash
php artisan db:seed --class=DemoDataSeeder
```

Use a fresh database: the seeder does nothing if the demo users already exist, so a database seeded with an older version keeps its old data. To start over (this deletes everything in that database):

```bash
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoDataSeeder
```

It refuses to run when `APP_ENV=production`; set `APP_ENV=local` (or `staging`) for a demo site.

It adds:
- customers in USD, EUR, GBP, AED and PKR;
- vendors, contractors and employees;
- items with BOMs and routes;
- purchase orders, receipts, bills, returns and payments;
- sales orders in every state;
- running and finished PTCs, and a contractor job;
- deliveries, invoices, receipts, a return and a credit note;
- expenses, transfers and a currency conversion;
- a posted October payroll and a draft November one;
- quotations, requisitions, quality inspections (one rejected, one pending), a debit note and a post-dated cheque;
- exchange rates, a department dimension, a budget, a fixed asset, custom fields and a second invoice layout;
- statutory tables and provident fund members, employee bank details with a bank file layout, an approval level for large purchase orders, an attendance-device import and a draft final settlement.

Every document is posted through the real services, so stock and the books agree.

It also adds one user per role (`manager@demo.test`, `sales@demo.test`, `purchase@demo.test`, `store@demo.test`, `production@demo.test`, `accountant@demo.test`, `hr@demo.test`), all with the password `Demo@12345`. It refuses to run in production and does nothing if the demo data is already there.

User guide: the Guide button in the top bar and on the sign-in page opens `public/guide/index.html`, with screenshots and walkthrough videos. It is static, so it also opens straight from the folder. `tools/mp4_faststart.py` prepares new videos for it, so they start playing before they finish downloading.

Presenting the system to a customer: `docs/presenting/index.html` is a timed run-sheet (what to say, what to click, what to cover, with a checklist), written against the demo company.

### Tests

Tests use a separate MySQL database so they match production behaviour:

```sql
CREATE DATABASE iproduction_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

```bash
composer test     # tests only
composer check    # code style + static analysis + tests (same as CI)
```

## Deploying a copy for a customer

Each customer gets their own deployment and database. A VPS (managed with Laravel Forge, Ploi or similar) is recommended: the app runs queue workers, Redis and a scheduler. Shared hosting works for a demo (see the end of this section).

1. Create the database and a `.env` from `.env.example` with `APP_ENV=production`, `APP_DEBUG=false`, the customer's `APP_URL`, and:
   ```
   QUEUE_CONNECTION=redis
   CACHE_STORE=redis
   SESSION_DRIVER=redis
   SESSION_SECURE_COOKIE=true   # the site must be served over HTTPS
   LOG_STACK=daily
   LOG_LEVEL=warning
   ```
2. Deploy:
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate        # first deploy only
   php artisan migrate --force
   php artisan db:seed --force     # safe to re-run; also syncs permissions
   php artisan storage:link        # first deploy only
   npm ci && npm run build
   php artisan optimize
   ```
3. Run `php artisan horizon` under Supervisor, and add the scheduler cron entry: `* * * * * php /path/to/artisan schedule:run`.
4. Sign in as the Super Admin, change the password, turn on two-factor authentication and fill in **Company settings**.
5. Backups: set `BACKUP_COPY_PATH` to a folder on a second disk (another drive, a USB drive or a network share mounted on the server) so a disk failure does not take the backups with it. Failures show in the bell at the top of the app.
6. Create a second user who can approve: the person who creates a document cannot approve it.

Updates: pull, then repeat step 2 and `php artisan horizon:terminate`.

**Shared hosting** (fine for a demo):
- Set `APP_ENV=production`, `APP_DEBUG=false` and `QUEUE_CONNECTION=database`, and add the `schedule:run` cron entry in the control panel.
- Build the assets on your own computer (`npm ci && npm run build`) and upload `public/build`.
- Hosts like this disable `proc_open` and install without the development tools, so tests cannot run there. Run them locally or rely on CI.
- `.env` must set `DB_CONNECTION=mysql`: without it Laravel falls back to SQLite, which IProduction does not support.

## Project structure

```
app/
  Models/User.php
  Modules/                one folder per business area (see AGENTS.md for each module's scope)
    Core/                 users, roles, settings, numbering, approvals, imports, labels, custom fields,
                          print templates, phone area (reference module: copy its patterns)
    People/ Catalog/ Inventory/ Purchasing/ Sales/ Production/ Delivery/
    Finance/ Payroll/ Reports/ Opening/
  Support/
    Decimal.php           exact money/quantity maths
    Dates.php             checks dates that arrive as text
    Database/Atomic.php   retry wrapper for saves that take a number
    Documents/            document workflow (approve, post, cancel, delete draft), period lock
    Livewire/             WithDataTable, FriendlyErrors
    Modules/              module base class, registry, NavItem, DocumentType
    Profiles/ Regional/ Security/ Printing/ Exports/ Imports/ Housekeeping/ Licensing/ Barcodes/ Monitoring/
database/seeders/         base data and DemoDataSeeder
docs/                     STATUS (state and open work), DECISIONS, GO-LIVE, SECURITY, LICENSING, presenting/ (demo run-sheet)
public/guide/             in-app user guide and videos
tools/                    licence key and update-package tools, video preparation
resources/views/
  components/             Blade UI kit
  layouts/                app shell, sign-in and phone layouts
tests/                    Pest feature and unit tests (MySQL), fixtures
```

See [AGENTS.md](AGENTS.md) for coding conventions and the data rules every module must follow.
