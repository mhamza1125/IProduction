# IProduction: project conventions

Manufacturing ERP for one company per deployment (each customer gets their own copy and database).
Base currency is PKR. Customer documents stay in the customer's currency with no exchange rate; only a Currency Conversion creates PKR value (see Data rules).
The system is standalone: no email, no cloud or third-party service, no CDN. Every asset is built or stored locally so it works offline.

## Stack

- PHP 8.3+ (8.4 in production), Laravel 13, MySQL 8
- Livewire 4 (class-based components) + Alpine.js (bundled with Livewire) + Tailwind CSS 4, built with Vite
- Fortify (login, 2FA; registration and email password reset are off: an administrator sets passwords), Spatie Permission, Spatie Activitylog
- brick/math via `App\Support\Decimal` for every money/quantity calculation
- Horizon + Redis for queues in production; the database driver locally
- Pest 4, Larastan (level 6), Pint

No admin-panel framework (no Filament/Nova). UI is our own Blade components in `resources/views/components`.

## Commands

```bash
composer dev        # server, queue, logs and Vite together
composer test       # Pest (needs the MySQL database iproduction_test)
composer check      # Pint --test + Larastan + tests (what CI runs)
composer lint       # fix code style
php artisan permissions:sync   # after adding permissions to a module
```

## Modules

Every business area is a module in `app/Modules/{Name}`:

```
app/Modules/Inventory/
  InventoryServiceProvider.php   extends App\Support\Modules\ModuleServiceProvider
  Models/  Services/  Livewire/  Actions/  Enums/
  Database/Migrations/           loaded automatically
  Database/Factories/  Database/Seeders/
  resources/views/               view namespace "inventory::"
  resources/views/livewire/      views of the module's Livewire components
  routes/web.php                 loaded in the "web" middleware group
```

- Register the provider in `bootstrap/providers.php` and its seeder in `DatabaseSeeder`.
- Declare permissions in `permissions()` as `PermissionSet` objects: names are `{resource}.{action}` (e.g. `sales_orders.approve`). Actions: view, create, edit, delete, approve, post, cancel, print, export, override. Sensitive data has its own: `cost.view`, `profit.view`, `salary.view`, `bank_balance.view`. Run `php artisan permissions:sync` after changes; it also grants new permissions to the default roles in `config/roles.php`.
- Declare document types in `documentTypes()` (key, label, number prefix); they appear in Settings > Numbering and Approvals.
- Declare sidebar links in `navigation()` with `NavItem`; links are hidden from users without the permission.
- Protect routes with `->middleware('can:...')` **and** call `$this->authorize()` in every Livewire action that changes data.
- Modules talk to each other through service classes or events, never by writing to another module's tables directly.
- `app/Modules/Core` is the reference implementation: copy its patterns.

## Data rules (non-negotiable)

- **Money and quantities:** `DECIMAL` columns (money `decimal(18,2)`, quantity `decimal(18,4)`, unit cost and unit price `decimal(18,4)`; specification: money 2, quantity 4, unit cost 4 decimals). Do the maths with `App\Support\Decimal`. Never use PHP floats.
- **Foreign currency:** customer documents, ledgers and receipts stay in the customer's currency; no exchange rate is used. Only a Currency Conversion creates PKR value (PKR received is typed in). Cost entries are always PKR.
- **Document numbers and codes** (`SO-26-0001`, `CUS-0001`): **never COUNT + 1. Numbers come from the central helper, highest + 1, under a lock, assigned on save.** That is `App\Modules\Core\Services\DocumentNumber::next($type, $date)`, called inside the same transaction that creates the record. It locks the counter and never issues a number at or below the highest one already stored in the type's table (declare `table:`/`column:` on the module's `DocumentType`), so codes typed by hand, imports and a "next number" set too low can't cause a repeat. Never derive numbers from auto-increment IDs, row counts or a value posted by the form (create forms have no number field; a saved document's number can't change). Wrap the save in `App\Support\Database\Atomic::save(fn, retry: $model === null)`, which re-runs a new record's whole save on a duplicate key or deadlock, up to 3 times, then shows a plain message. Don't use it for posting. Gaps after a delete are fine; reuse is not.
- **Document lifecycle:** Draft → Approved → Posted, or Cancelled while nothing is posted. Document models implement `App\Support\Documents\Document`, use `HasDocumentWorkflow`, and add columns with `$table->documentWorkflow()`. Anything after Draft is locked by the model itself. `created_by` is stamped on create, and **the creator can never approve their own document** when its type needs approval (Super Admin included): `DocumentWorkflow::approve()` checks it through `SeparationOfDuties`. The same applies to BOMs and piece work. Documents created inside an approved batch (opening imports) use `approveAsPartOf()`. Delete a draft with `DocumentWorkflow::deleteDraft($doc, fn ($d) => $d->lines()->delete())`: one transaction, document locked, still-draft checked under the lock. Hide the Approve button from the creator (`SeparationOfDuties::blocks($doc)`); approvers find drafts in the Inbox (`ApprovalInbox`; other modules add queues with `ApprovalInbox::register()`). In tests, approve as a second user: `approver(DocumentWorkflow::class)->approve($doc)`.
- **Posting** goes through `App\Support\Documents\DocumentWorkflow::post($doc, fn ($locked) => ...effects...)`: one transaction, document row locked, double-post safe, approval setting and period lock enforced. Business actions live in action classes (`PostGoodsReceipt`) that call it; Livewire components stay thin.
- Posted mistakes are fixed with a reversal, return, credit note or adjustment, never an update or delete. Cancel, override, reversal and adjustment always need a reason (logged).
- **Stock is a ledger:** only `App\Modules\Inventory\Services\StockLedger` writes stock. Every change is an append-only `stock_movements` row plus the matching `stock_balances` update in the same transaction (`php artisan stock:rebuild-balances` recomputes balances). Use `createLot()` for every inbound source, `receive()`, `remove()`, `transfer()` (status/stage/location change keeping lot and cost), `allocate()/issue()` (picked lot, else the demand's reserved lots, else FIFO; never another demand's reservation), `reserve()/release()/reallocate()`. Shortages throw `DocumentException`, so the whole document rolls back. Statuses: available, in_production, rejected, returned; only available stock can be issued or reserved.
- **Accounting is double-entry:** only `App\Modules\Finance\Services\JournalPoster` writes journals: build a `JournalEntry` (one currency, accounts by system key such as `accounts_receivable`, a `MoneyAccount`, or a `GlAccount`; tag party lines with the customer/vendor/employee/contractor as `ledgerable`) and `post()` it inside the document's posting transaction. It must balance; journals are immutable; `reverse()` posts the mirror. Ledgers and balances come from `Ledgers` (never stored). Follow the specification's posting map.
- Supply for a sales order line is linked with `SupplyAllocation` (PO line or, later, production); planning counts open allocations as incoming, never as stock. Finished goods received against an allocation are reserved to the order line automatically.
- **Production:** stage work goes through `PtcTransactions` (material/extra issue, stage issue/receive, reject, return, wastage, release), lifecycle through `Ptcs` (approve copies route + BOM and creates the output lot; child, split, merge, complete, close early). PTC pieces live in the PTC's output lot by stage. Costs collect as signed `ptc_costs` rows (`PtcCosting`); a release moves the cost share onto the output lot, rejected pieces are allowed loss: they move to the PTC's zero-cost rejects lot (`ptcs.reject_lot_id`, origin `ptc_reject`), so scrapping or selling them adds no cost. Stock value comes from `Inventory\Services\StockValuation` (pieces still inside a PTC count as zero until released) and must agree with the Inventory account (checked by the demo-data test). Journals for wages, contractors, wastage/scrap and recoveries come from `ProductionAccounting`.
- **Piece rates:** stage receive records pending piece work (`wage_work`, employee or contractor) at the rate from `Production\Services\StageRates::resolve()`: the worker's own `WorkerRate` for the stage and item, else for the stage (any item), else the stage rate copied onto the PTC. The newest active rate effective on the work date wins. Piece work stores the rate used, so rate changes never alter past pay. Nothing is owed until another user approves it (`WageWorks::approve()` posts the wages payable or contractor payable). Rates and amounts need `salary.view` to see or set; rates are deactivated, never deleted.
- **Delivery and billing:** `Deliveries` (save → allocate reserves to the order line → `Packing` complete → dispatch posts COGS), `Invoices` (dispatched lines once; optional tax per line; Dr AR / Cr Sales + Taxes Payable in customer currency; `allocate()` sets credit notes and later receipts against an invoice), `DeliveryReturns` (Returned status, then restock or send to Rejections), `CreditNotes`. Order progress (delivered, invoiced, returned) is updated only through `Sales\Services\OrderProgress`.
- **Export documents:** items carry `hs_code` and `origin_country` (NULL = `company.country`); customers carry a usual Incoterm and port, copied onto new invoices. Invoice shipping fields (`Invoice::SHIPPING_FIELDS`: Incoterm, ports, vessel, container, BL/AWB, FI and GD numbers, consignee…) are edited through `Invoices::updateShipping()` and stay editable after posting (no accounting effect). The commercial invoice and the proforma (from a sales order) end with `<x-print.trade-terms>` (shipping marks, REX, bank details, invoice terms, statement of origin from `company.origin_statement`).
- **Landed cost:** freight, delivery, duty and similar charges for received goods go through `Purchasing\Services\LandedCosts` (document `landed_cost`, LC): spread over chosen posted goods receipts by value or quantity; each lot's unit cost rises through `StockLedger::addLotCost()` for stock on hand (Dr Inventory), PTCs still holding that material take their share (`PtcCosting::addLandedCost`, hook `LandedCosts::afterLotCost`), and the part for goods already used or sold goes to `cogs`. Paid now or payable to a vendor (a `Payable`). Charges that should not go into stock cost stay on the vendor bill (freight expense).
- **Receipts and money movements:** `Receipts` (customer currency only; amount cleared = deductions + net; allocations go to `Receivable` documents registered with `Receivables::register()`, the rest is a customer advance applied later with `applyAdvance()`), `MoneyMovements` (currency conversion with typed-in PKR, same-currency transfers, expenses paid now or payable to a vendor, balanced journal vouchers with optional payroll deductions).
- **Payroll:** `Payrolls` builds a draft run per month (salary: salary + overtime − unpaid days − late hours; wage: approved unpaid wage work from `WageWorks::unpaidFor()`; both: allowances, fines from `MoneyMovements::payrollFines()`, loan installments, advances, amount brought forward; a negative net carries forward). Nothing changes until posting; `posted_key` makes one posted payroll per employee and month. Payroll lines are `Payable`, so payments settle them. Rates and switches come from `payroll.*` settings (overtime multiplier, salaried only).
- **Fixed assets:** straight-line depreciation through `Finance\Services\Depreciation` (one PKR journal per month, Dr `depreciation` / Cr `accumulated_depreciation`, one `asset_depreciations` row per asset and month, period lock applies; `assets:depreciate`, scheduled when `finance.auto_depreciation` is on). Cost and life are locked once depreciation is posted. GL accounts of type asset or liability have a `term` (current / non_current) that groups the balance sheet and classifies the cash flow statement.
- **Reports:** a report is a class in `app/Modules/Reports/Definitions/{Area}` extending `Reports\Support\Report` (key, title, group, extra `permissions()` such as `cost.view`, `filters()`, `columns()`, `build()` returning rows). Classes there are registered automatically and get screen, print, Excel/CSV export and permission checks from the shared screen. Reports read posted data only. Order cost comes from `OrderCosting` (direct cost only; profit uses a reference PKR value and posts nothing).
- **Opening balances (go-live):** each opening file type is a class in `Opening\Types` implementing `OpeningType` (key, columns, validate a row, post the batch), registered in `OpeningServiceProvider`. `Openings` imports a CSV/Excel file into an `OpeningBatch` (rejects a file already imported, validates every row, stores errors), posts it through `DocumentWorkflow` (one journal per currency against `opening_balance`, stock via `createLot()` with origin `opening`), and `lockGoLive()` blocks further batches and moves the period lock. Other modules expose opening entry points (`LoansAndAdvances::postOpening`, `PtcTransactions::openingPieces/openingMaterial`) rather than being written to directly. Checklist: `docs/GO-LIVE.md`.
- Hooks between modules (e.g. `PostStockAdjustment::afterStock('finance.journal', ...)`) and usage checks (`Model::whenUsed('module.key', ...)`) are keyed so repeated boots don't register twice.
- Lock rows you are about to change based on their current value (`lockForUpdate()` inside a transaction): stock balances, sequences, lots whose cost changes.
- Add `LogsActivity` to models whose changes people will ask about later.
- Records that belong to a customer, vendor, employee or contractor appear on their profile through `App\Support\Profiles\ProfileSections::register()` (the module's `Profile\Sections`, with the view permission and, for pay or cost, an amount permission). New modules register their own sections.
- Company-specific values (name, tax numbers, tolerances, lock date) come from `App\Modules\Core\Services\Settings`, not config or constants.
- Unknown or "none" values are NULL, never 0. A master record used in a transaction can only be deactivated, not deleted. Inactive records cannot be picked in new documents.

## UI conventions

- **Colours are semantic tokens** defined once in `resources/css/app.css` for each theme (light, dim, dark; dim sets both the `dark` and `dim` classes on `<html>`, see `resources/js/theme.js`): `bg-page` (app background), `bg-chrome` (sidebar and top bar), `bg-surface` (cards, tables, inputs), `bg-sunken` (table heads, footers), `bg-raised` (menus, modals, toasts), `bg-hover`, `bg-selected`/`text-selected-fg`, `border-line`/`divide-line` (dividers), `ring-line-strong` (form control edges), `text-fg`, `text-muted` (secondary text, cells), `text-subtle` (captions, headings of groups, placeholders), `text-link`, `text-danger`/`text-success`/`text-warning`, `bg-primary`. They need no `dark:` variant. Do not use raw grey shades (`zinc-*`, `gray-*`) in screens; `tests/Unit/ThemeColorsTest.php` fails on them. Status badges (`<x-badge>`) and printouts keep their own colours. Keep new token values at 4.5:1 contrast for text and 3:1 for control edges in every theme.
- Full-page Livewire components are routed directly (`Route::get('items', Items\Index::class)`) and use the `layouts::app` layout. Set the page title with `#[Title('...')]` or `->title()`.
- List screens use the `App\Support\Livewire\WithDataTable` trait plus `<x-table>`, `<x-table.toolbar>`, `<x-table.th sortable=...>`.
- Forms use `<x-input>`, `<x-select>`, `<x-textarea>`, `<x-checkbox>`, `<x-date-input>`: errors are shown automatically from `wire:model`. Add `data-save-shortcut` to the main `<form>` so Ctrl+S saves.
- Dates display as dd-mm-yyyy (`@date($d)`, `<x-date-input>`); money with `@money($amount, $currency)`; quantities with `@qty($q)`. Status badges: `<x-status :status="...">`.
- Every list: search, filters, date range (`dates` on the toolbar + `applyDateRange()`), sorting, pagination, and Excel/CSV export (`use WithExport` + `exportPermission/exportQuery/exportColumns`).
- Every document/profile view shows attachments, notes and history: `<livewire:core::shared.attachments :model="$doc" />`, `...shared.notes`, `...shared.activity-history` (the model implements `Attachable`).
- Printouts: a controller checks `{resource}.print`, then `Printer::respond($request, 'module::print.x', [...], $title)` with a view built on `<x-print.layout>`. `?pdf=1` downloads a PDF.
- Use `wire:model` (deferred) by default. Only search boxes use `.live` (debounced).
- Long line-item grids where speed matters (sales/purchase order lines) run in Alpine on the client and are sent to the server once on save. Short setup grids (route stages, BOM lines) may use Livewire arrays with deferred `wire:model`.
- Never name a view variable `$attributes`: Blade reserves it (use `$attributeList`).
- Alerts for administrators (failed backup, failed job, scheduled task failure) go to the in-app bell through `Core\Services\Alerts::toAdmins()` (database notifications, keyed so a repeating failure alerts once until read). Never add email or outside services.
- Exports neutralise spreadsheet formulas (`Support\Exports\SafeCell`); keep new export classes going through it.
- Every Livewire `<form>` starts with `<x-form-errors />` (a summary of what stopped it saving, including line-grid errors; on screens with several forms pass `:for="[fields]"`). A save must never be refused without a visible reason.
- A business-rule `DocumentException` or a database error escaping any Livewire action is shown as an error toast by `Support\Livewire\FriendlyErrors` (database errors are also logged): still catch expected `DocumentException`s where a better message or recovery fits, and add the missing validation when the log shows a database error.
- Never name a Livewire action after a `$wire` helper (`upload`, `set`, `get`, `toggle`, `refresh`, `call`, `commit`, `watch`, `on`, `dispatch`, `js`…): `wire:submit="upload"` runs Livewire's own file-upload helper instead of your method.
- Do not have the server rewrite a field the user may be typing in (`updated*` hooks setting a price, rate or quantity): a slow answer replaces what the user typed and the screen still shows their value. Fill such defaults in the browser (`$fillLineDefault`, `$syncAccepted` in `resources/js/line-defaults.js`) and validate consistency on save.
- Notifications: `$this->dispatch('toast', message: '...')`, or `session()->flash('toast', '...')` before a redirect.
- Mark properties the browser must not change with `#[Locked]` (IDs, file paths, the model being edited).
- Keep component state small: store IDs, use computed properties for collections.

## Testing

- Feature tests run on MySQL (`iproduction_test`) with `RefreshDatabase`, not SQLite, so decimals, locking and unique indexes behave as in production.
- Helpers in `tests/Pest.php`: `seedBase()` (settings, chart of accounts, Cash Book, locations), `admin()`, `userWith([...permissions])`, `markUsedWhen(Model::class, fn)`. `tests/Fixtures` has a sample `TestDocument` for framework tests.
- `TestCase` refuses to run unless the database name ends in `_test`; destructive artisan commands are blocked in production.
- `tests/Feature/Foundation/FormSubmissionTest.php` (group `forms`) submits every action of every screen on the demo company as loaded, cleared, with junk, too-large numbers and too-long text, and fails on any server error. Run it after changing forms: `vendor/bin/pest --group=forms`.
- If a test run stops silently, run `PAO_DISABLE=1 vendor/bin/pest` to see the real error (laravel/pao reformats output for AI agents and can hide fatal errors).
- Every module ships tests for its permissions, its validation and its posting rules.
