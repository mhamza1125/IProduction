# Changelog

## Unreleased

- **Parts in sizes (Way A):** a material list line whose component comes in the same sizes (or colours) as the product now takes the matching one automatically (12oz glove → 12oz palm); no choice per size. **Hand-over slip:** each Stage Issue on a PTC has a *Slip* printout (worker, stage, next stage, quantity, blanks for good and rejected returned, signatures).
- **Team commission:** a wage employee can have a *Team head (contractor)*. Their piece work is still recorded employee by employee, but is owed to the contractor: the employee's stage rate plus the commission the contractor earns at that stage (their own Worker Rate commission, else the stage commission), good pieces only. It stays out of payroll. **Contractor pay sheet** (Production › Piece Work, permission `wage_work.print` plus `salary.view`): approved work for a period, employee by employee, with the total payable to the contractor.
- **Names (Palls):** BOM is shown as *Material List* and Route as *Process Flow* everywhere on screen and in the guide, through the English translation file; permission names and web addresses are unchanged. Messages that named them are now translatable.
- **Menu:** the top-bar menu button collapses the sidebar to icons on wide screens (names on hover; remembered per browser, kept across pages). **Search menu** above Dashboard filters the links by name or group; Enter opens the first match, Ctrl+K jumps to it from anywhere.
- **BOM: one table.** Size or variant quantities are typed in columns of the Components table itself, saved together with the components in one Save (the separate Variant quantities grid is gone). Columns can be copied or cleared; overrides that swap a component stay in Variant overrides.
- **Sales order: Add by size.** Choose a product, type a quantity under each size and add them: one order line per size at its usual price and the order's due date; a size already on the order gets the quantity added.
- **Products and Materials** (Catalog): two lists of items with their own menu links and tabs (finished and semi-finished goods; raw materials); *New product* and *New material* open with that type. *Track by lot* is removed from the item form (it had no effect; every item is tracked by lot).
- **BOM base quantity may be 0** (empty saves 0): the component is then used only by variants that give a quantity in the grid; zero lines are left out of production cards and planning.
- **Unit converter** in the top bar: a small draggable window converting between units with the conversions of Settings › Units (chained where needed); it reads only.
- **Contractors, makers and commission** (Production): contractors have a *Kind*, Contractor or Maker. A route stage has a contractor rate plus a fixed **commission** per piece and a **maker rate**; Worker Rates take a contractor's own commission. A contractor is owed rate plus commission in one amount, and the PTC records labour and commission separately, both in the product cost; makers are paid their rate only. The route's *Done by* choice is removed: who does a stage is chosen when the work is received, and that person's rate applies.
- **BOM variant quantities grid** (Catalog › BOMs): one column per size, attribute value or variant; cells start at the base quantity, so only differences are typed; *Not used* per column, *Copy* a column into another, *Clear*. Saved in one go as the existing variant overrides (no database change); overrides that swap a component or change wastage stay in the overrides list.
- **Standardization (accounting first), following SAP Business One, Odoo, ERPNext, Tally, QuickBooks and Xero** (`docs/STANDARDIZATION.md`):
  - **Controls:** the period lock is checked on every journal, with overrides passing from the document; no cash or bank account below zero on any day, backdated payments included; control accounts need a party; a cash or bank ledger only through its cash or bank account.
  - **Chart of accounts:** a tree with group accounts that add up the accounts under them and take no postings.
  - **Vouchers:** CPV, BPV, CRV, BRV, contra and JV, with their own number series and printouts (amount in words, signatures). Receipts and payments from any source over several lines, a Reverse action, and a Finance menu of 10 links; expenses paid on the spot are payments, and expense bills are owed to a vendor.
  - **Closing and reports:** the cash book report, the monthly cash count with a second person's close, the month-end checklist ending in the period lock, and the year-end close to Retained Earnings. The trial balance has opening, period and closing columns by level; the P&L has gross profit and comparisons; the balance sheet has comparisons; both drill down to ledgers.
  - **Treatments:** Goods Received Not Invoiced; foreign-currency accounting (IAS 21) on for a new company, with rate fields on invoices and receipts; optional monthly gratuity accrual.
  - **Payroll:** allowance and deduction types with effective dates, shifts (including night shifts, resolved employee → department → company), absence from working days and holidays, early-leave deduction by policy, and the salary sheet by department.
  - **Second pass:** vendor bills take expense and service lines (replacing expense bills), statements show totals by group, loans and advances can be reversed, the six remaining performance items are done, and seven defects found by a review of Sales, Inventory and Delivery are fixed (false stock shortage at dispatch, dispatch on cancelled or closed orders, billing returned goods, double invoicing, editing a posted adjustment, over-returns, credit notes on rejected-goods sales).
  - **Fixes:** payroll rounding no longer leaves wages payable, piece work without a PTC is an expense, reports default to the fiscal year, production quantities validate to 4 decimals, and the region test works on Windows.

- New look: navy top bar, white sidebar and cards on a soft grey page, and one steel-blue accent, in Light and Dark. The sign-in page matches it (navy company panel, white form, always light). The Dim theme and the theme menu are replaced by a sun and moon switch; anyone who used Dim now gets Dark.
- User guide and videos at `public/guide` (static, works offline): opened from the Guide button in the top bar and the sign-in page; screenshots and videos load only when needed.
- Profile history: every customer, vendor, employee and contractor profile shows its linked documents in tabs (overview, activity and one tab per kind of record) with totals per currency. Modules add sections through `ProfileSections::register()`.
- Sign-in robustness: an expired page on sign-in, demo sign-in or sign-out now returns to the sign-in page with "Your session expired" instead of an error (419), and opening a POST-only address such as `/demo-login` redirects instead of showing "Method Not Allowed".
- Demo company covers every module: quotations, requisitions, quality inspections, a debit note, a post-dated cheque, exchange rates, a dimension, a budget, a fixed asset, custom fields, a print template, statutory tables, provident fund, bank file layout, approval level, attendance-device import and a draft final settlement.
- Integrity audit (December 2026; decisions in `docs/DECISIONS.md`, open items in `docs/STATUS.md`):
  - document and master numbers never repeat: highest + 1 under a lock, with a retry on duplicates;
  - locks against two users changing the same credit note, rejection, PTC stage, bank line, packing or draft at once;
  - fixes for crashes from tampered filters, dates and keys;
  - records used by drafts can no longer be deleted;
  - only an Admin can give the Admin role;
  - the invoice subtotal is the amount before tax;
  - unique bank-match indexes (migration).
- The tax-ID migration now drops each column's unique index before the column, which SQLite requires. SQLite is still not a supported database.

## 1.0.0

- Regional settings and country packs (Pakistan, Generic): currency, timezone, date and number formats, tax ID fields.
- Module toggles and editions (Trading, Manufacturing, Manufacturing + Payroll).
- Configurable payroll policies (day basis, overtime multipliers, late grace, half days, rounding, negative net, loan priority).
- Offline licence, installer (`iproduction:install`), requirement check and signed update packages (`iproduction:update`).
