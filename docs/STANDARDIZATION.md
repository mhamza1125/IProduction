# Standardization

This brings IProduction's accounting, then its other weak points, in line with what established systems do: SAP Business One, Odoo, ERPNext, Tally, QuickBooks and Xero, plus IFRS where it applies. The aim is to standardize and simplify. Nothing here is industry-specific or unusual.

## Progress

| Stage | Scope | State |
|---|---|---|
| 1 | Controls: period lock everywhere, no negative cash, control and cash-ledger rules, fiscal-year P&L, payroll rounding, piece work without a PTC, Windows test path | done |
| 2 | Chart of accounts levels (group accounts, subtotals, control flags) | done (tree in reports comes with Stage 4) |
| 3 | Vouchers (CPV, BPV, CRV, BRV, JV, Contra), general reversal, smaller Finance menu | done (see notes for what stays as before) |
| 4 | Cash book and its monthly close, month-end checklist, year-end close, trial balance and statements | done |
| 5 | GRNI clearing, foreign-currency accounting on by default (IAS 21), gratuity accrual | done |
| 6 | Payroll components, shifts, absence and early-leave deductions, department salary sheet | done |
| 7 | Review of the other modules, performance items, demo data in every screen | done |

All stages are done; the pull request to `claude/development` carries the test results and the items for an accountant or tax adviser. Follow-ups are listed in `docs/STATUS.md` under "Standardization follow-ups and ideas".

## Research notes

Sources were read as reference only; no code or text was copied. "Unverified" means no official page confirmed it.

### Vouchers
- **Standard:** a payment voucher takes money out of cash (CPV) or bank (BPV); a receipt voucher brings it into cash (CRV) or bank (BRV). A contra voucher moves money only between your own cash and bank accounts, with no party and no profit or loss line. A journal voucher (JV) touches neither cash nor bank (accruals, depreciation, adjustments). Each type has its own number series. The printed voucher shows the accounts, narration, the amount in figures and in words, and prepared, approved and received-by signatures. The CPV/BPV/CRV/BRV abbreviations are a South-Asian convention (unverified as a formal standard). Sources: [Tally contra](https://help.tallysolutions.com/record-contra-entry/), [Tally payments and receipts](https://help.tallysolutions.com/payments-and-receipts-tally/), [Tally voucher numbering](https://help.tallysolutions.com/use-voucher-numbering-methods/), [Business Central India voucher interface](https://learn.microsoft.com/en-au/dynamics365/business-central/localfunctionality/india/voucher-interface-transactions).
- **Today:** payments, receipts, expenses, transfers, currency conversions and journal vouchers are separate screens, each with its own number type. Expenses duplicate payments.
- **Change:** one Vouchers screen. The type follows from the cash or bank account and the direction, with a number series per type and one printout. Expenses become payment vouchers, or vendor bills when unpaid. Transfers become contra vouchers.
- **Why:** fewer screens, the numbering an accountant expects, one way to record each cash movement.

### Chart of accounts levels
- **Standard:** an account is either a group or a ledger account. Groups organise the tree and add up the accounts under them but take no postings (ERPNext `is_group`; SAP B1 title versus active accounts; Tally groups). Receivable and payable control accounts need a party on every line (ERPNext: "Party Type and Party is required"). Sources: [ERPNext chart of accounts](https://docs.frappe.io/erpnext/user/manual/en/chart-of-accounts), [ERPNext journal entry party rows](https://docs.frappe.io/erpnext/journal-entry-party-rows-and-large-entries), [SAP B1 chart of accounts](https://help.sap.com/saphelp_sbo92/helpdata/en/45/1148d229fc4805e10000000a1553f6/content.htm).
- **Today:** `parent_id` exists, but any account, a parent included, can be posted to, and nothing marks control accounts.
- **Change:** Stage 1 marks control accounts (`is_control`), and JournalPoster refuses three things: a control-account line without a party, a cash or bank ledger posted without its cash or bank account, and a posting to an account that has accounts under it. Stage 2 adds the tree on screen and in reports, with subtotals and checks against circular parents and type mismatches.
- **Why:** party ledgers must add up to the control accounts, and the cash book must equal the general ledger.

### Trial balance
- **Standard:** columns for opening, period debit and credit, and closing, within one fiscal year. There is an option to hide zero rows, and group subtotals add up the tree. Sources: [ERPNext trial balance](https://docs.frappe.io/erpnext/trial-balance).
- **Today:** closing balance only.
- **Change:** opening, period and closing columns, each as Dr/Cr; a level filter, a zero-balance option and the fiscal year.

### Period and year-end close
- **Standard:** a lock date blocks posting on or before it, with a controlled exception (Odoo lock dates; QuickBooks closing date). The year-end closing entry moves the net of income and expenses to retained earnings (ERPNext Period Closing Voucher: it can be cancelled and re-run, and it does not lock the period itself). QuickBooks rolls net income into retained earnings automatically. Sources: [ERPNext period closing voucher](https://docs.frappe.io/erpnext/user/manual/en/accounts/period-closing-voucher), [Odoo year-end](https://www.odoo.com/documentation/18.0/applications/finance/accounting/reporting/year_end.html), [QuickBooks close books](https://quickbooks.intuit.com/learn-support/en-us/help-article/close-books/close-books-quickbooks-online/L59LelyPM_US_en_US).
- **Today:** document posting checks the lock, but cheques, bank statement entries, wage approval, debit-note refunds, applying advances and FX revaluation bypass it. There is no year-end close, and Retained Earnings is unused.
- **Change:** JournalPoster checks the lock for every journal (Stage 1). Stage 4 adds a year-end closing voucher to Retained Earnings that can be reversed and re-run, plus a month-end checklist that ends by moving the lock.

### Cash book and cash closing
- **Standard:** the cash book is the cash account's ledger (opening, receipts, payments, closing) and equals the general ledger. Closing counts the cash and posts any difference to Cash Over and Short (Odoo point-of-sale closing works this way). Sources: [AccountingTools cash over and short](https://www.accountingtools.com/articles/what-is-the-cash-over-and-short-account.html), [Odoo point of sale](https://www.odoo.com/documentation/16.0/applications/sales/point_of_sale.html).
- **Today:** a cash account can go negative. `MoneyMovements::postVoucher` never checks the balance, and the check elsewhere uses today's balance, so a backdated payment slips through.
- **Change (Stage 1):** JournalPoster refuses any journal that takes a cash or bank account below zero on its date or any later day, unless the account allows overdraft. Only journals that record what the bank already did (a bounced cheque, a bank statement line) are exempt. Stage 4 adds the cash book report and the monthly cash close.

### Goods received not invoiced (GRNI)
- **Standard:** the goods receipt posts Dr Inventory / Cr GRNI (ERPNext "Stock Received But Not Billed"; SAP B1 allocation account). The bill posts Dr GRNI / Cr Payable. A price difference on stock still held goes to inventory, otherwise to a price-difference or cost account. Returns reverse at receipt cost. Sources: [ERPNext purchase cycle ledger impact](https://docs.frappe.io/erpnext/purchase-cycle-ledger-impact), [SAP B1 price differences](https://help.sap.com/saphelp_sbo92/helpdata/en/73/9c4218669e4795880bdf7c0fd4ac21/content.htm).
- **Today:** goods receipts credit Accounts Payable before the bill arrives.
- **Change (Stage 5):** a GRNI clearing account that the receipt credits and the bill clears.

### Foreign currency (IAS 21)
- **Standard:** a transaction is recorded at the spot rate on its date. Monetary items are retranslated at the closing rate, and exchange differences, realized and unrealized, go to profit or loss. Sources: [IAS 21](https://www.ifrs.org/content/dam/ifrs/publications/html-standards/english/2025/issued/ias21.html), [IAS Plus summary](https://www.iasplus.com/en/standards/ias/ias21), [ERPNext exchange rate revaluation](https://docs.frappe.io/erpnext/exchange-rate-revaluation).
- **Today:** FX accounting is a setting, off by default. With it off, foreign sales reach base-currency profit only when converted.
- **Change (Stage 5):** on by default, with rate fields and a clear message when a rate is missing. It stays a setting.

### Employee benefits (IAS 19)
- **Standard:** short-term benefits are expensed as earned. An unfunded service-based gratuity is normally a defined benefit (actuarial measurement under IAS 19). A monthly accrual using the scheme's formula, trued up yearly, is the usual small-company practice and a judgement for the company's accountant. Sources: [IAS 19](https://www.ifrs.org/issued-standards/list-of-standards/ias-19-employee-benefits/), [ICAEW tracker](https://www.icaew.com/technical/corporate-reporting/ifrs/ifrs-accounting-standards-tracker/ias-19-employee-benefits).
- **Change (Stage 5):** an optional monthly gratuity accrual.

### Payroll and attendance
- **Standard:** salary components are earnings or deductions, either fixed or a percentage or formula, and can be taxable or exempt. They are assigned with effective dates (Frappe HR salary structure assignment; Odoo salary rules). Shifts have start and end times, late-entry and early-exit grace, overtime and night shifts. An employee's own shift overrides the default. Unpaid absence = working days − offs − holidays − approved leave − days present. A salary register can be grouped by department. Sources: [Frappe salary component](https://docs.frappe.io/hr/salary-component), [Frappe salary structure assignment](https://docs.frappe.io/hr/salary-structure-assignment), [Frappe shift type](https://docs.frappe.io/hr/shift-type), [Frappe HR reports](https://docs.frappe.io/hr/human-resources-reports), [Odoo payroll](https://www.odoo.com/documentation/17.0/applications/hr/payroll.html). The employee → department → company order is a reasonable synthesis; Zoho People assigns by department (unverified for Frappe).
- **Today:** allowances are one hand-typed amount, there is one company shift, grace comes only from employee policies, and attendance import never sets unpaid days or deducts early leave.
- **Change (Stage 6):** component types, shifts, the resolution order, absence and early-leave deductions, and a department salary sheet.

### Reversal
- **Standard:** never edit posted entries. A reversal is a new, linked entry with a reason and its own date in an open period, and it can be done once. Documents that depend on the original (allocated payments) must be undone first, which reopens what they settled. Sources: [ERPNext immutable ledger](https://docs.frappe.io/erpnext/immutable-ledger-in-erpnext), [ERPNext correcting a submitted entry](https://docs.frappe.io/erpnext/correct-a-submitted-accounting-entry), [Odoo credit notes and reversal](https://www.odoo.com/documentation/17.0/applications/finance/accounting/customer_invoices/credit_notes.html).
- **Change (Stage 3):** one Reverse action with a reason, a permission and the period lock. It reopens settled documents and refuses with a plain reason when reversing is unsafe.

### "Pulse"
I could not identify this product from general searches: Pakistani market listings show Tally, QuickBooks, SAP, BUSY and others, but no "Pulse". The owner can supply a link if it matters.

## Changes made

Each stage records here what changed and why. Decisions that needed judgement are also in `docs/DECISIONS.md`.

### Stage 1: Controls
- **Period lock everywhere:** `JournalPoster::post()` checks every journal's date against the lock (`PeriodLock::assertOpen`). A document posted through `DocumentWorkflow::post()` with an override reason runs its effects inside `PeriodLock::overriding()`, so its journals reuse that reason and the override is logged once. This covers cheques (clear, bounce, return, cancel), bank statement entries, wage approval, debit-note refunds, applying advances, FX revaluation, rejection charges and scrap.
- **No negative cash:** JournalPoster locks every cash or bank account a journal pays from, then refuses the journal if the account's lowest end-of-day balance, from the journal date onwards, would fall below zero. Accounts that allow overdraft are exempt, as are journals marked `allowOverdraft()` (bounced cheques and bank statement entries, which record what the bank already did). `MoneyAccounts::assertCanPay()` now takes the payment date and uses the same lowest-balance rule.
- **Control and cash-ledger rules:** a line on a control account must name a party. A cash or bank account's own GL account can be posted only through that cash or bank account. An account with accounts under it takes no postings.
- **Fiscal-year defaults:** the P&L and every report that defaulted to 1 January (profit by dimension, dimension comparison, customer profitability, inspection rejections, quotation conversion, pay history, salary tax), plus the dashboard's top customers, now start at the fiscal year's first day (`FiscalYear`).
- **Payroll rounding:** a piece-rate worker's net rounded down is posted Dr Wages Payable / Cr Salaries, so nothing is left in wages payable.
- **Piece work without a PTC:** posts to Salaries (employees) or the new Contract Labour account (contractors) instead of Inventory.
- **Windows:** `NoHardcodedRegionTest` compares paths with forward slashes.
- **Tests changed because the intended behaviour changed:** two `FinanceCoreTest` cases posted to Accounts Payable without a vendor; they now name one.

### Stage 2: Chart of accounts levels
- **Group accounts:** a new `is_group` flag. Groups organise the chart and add up the accounts under them; JournalPoster refuses postings to them and the account pickers leave them out (`GlAccount::postable()`).
- **The tree:** one top-level group per type (Assets 1000, Liabilities 2000, Equity 3000, Income 4000, Cost of Sales 5000, Expenses 6000, Clearing Accounts 9000). Every other account sits under a group. Cash, Banks and Foreign Currency Accounts are groups, and each cash or bank account gets its own ledger account under one of them (unchanged). The migration turns existing parents into groups, adds the top-level groups (taking the next free code when a company already uses one) and places loose accounts under the group of their type. `system_key` is unchanged.
- **Rules (`GlAccount` saving):** a parent must be a group of the same type. An account cannot be placed under itself or under one of its own accounts. A group with accounts under it cannot become an ordinary account or change type, and an account with postings cannot become a group.
- **Screen:** Finance › Chart of Accounts shows the tree with levels, Group, Control and System badges, and base-currency balances added up into every group (shown to users who may see ledgers, profit and bank balances). Searching lists matching accounts flat. The export adds Level, Group and Control columns. `Finance\Services\AccountTree` orders the tree and adds amounts up, for reports to reuse.
- **Templates:** the manufacturing and trading templates include the new Contract Labour account. Applying a template places new accounts under the group of their type.
- **Tests changed because the intended behaviour changed:** `MasterListsTest` counts the seven top-level groups too; `IntegrityFixesTest` creates its parent account as a group.

### Stage 3: Vouchers, reversal and the Finance menu
- **Voucher type and number on every cash and bank journal** (`journals.voucher_type`, `voucher_number`). JournalPoster derives the type from the lines: money out of cash is a CPV, out of a bank a BPV; money into cash a CRV, into a bank a BRV; between your own accounts a CV (contra). Each type has its own series (Settings › Numbering: CPV, BPV, CRV, BRV, CV). A journal voucher's journal is a JV under the voucher's own number. Because the rule sits in JournalPoster, payments, receipts, transfers, conversions, expenses, loans, advances, landed costs paid now, vendor refunds, payroll payments and bank statement entries all get voucher numbers with no change to their modules. Automatic journals that move no money (invoices, stock, depreciation) keep only their journal number. A currency conversion's two journals (one per currency) share one CV number.
- **One Vouchers area:** Finance › Vouchers is the register of all vouchers (filter by type, search, date range, export, print). It also offers "All journals" with the automatic postings. A tab bar joins the documents behind each kind (payments, customer receipts, contra, conversions, journal and other vouchers, expense bills), and a "New voucher" menu opens the right form.
- **Printout:** each voucher prints with its type as the heading, the party (paid to / received from), the narration, the debit and credit lines, the total, the amount in words (lakh and crore for Pakistan and neighbours, million otherwise; `Support\AmountInWords`) and prepared, checked, approved and received-by signatures. Permission `journals.print`.
- **Receipts and payments from any source:** the voucher form has "Other receipt" and "Other payment" modes. You choose one cash or bank account and spread the amount over lines to any account or party, posted as a CRV/BRV or CPV/BPV. Customer receipts (with invoice allocation, advances, withholding and cheques) and payments (with bill allocation, withholding and cheques) stay as they are and are the vouchers for settling a party.
- **Expenses:** removed from the menu. An expense paid on the spot is a payment to an expense head (budget checks unchanged). An expense owed to a vendor is an "expense bill" (the former payable expense), under Vouchers. The "paid now" option stays only for drafts saved before. Expense reports already read journal lines, so nothing changes there.
- **Transfers** are shown as contra vouchers; currency conversion stays as its own form of contra.
- **Reverse:** a new `Support\Documents\Reversals` registry with a Reverse button on posted documents. It needs `{resource}.reverse` (added for payments, receipts, transfers, conversions, journal vouchers and expense bills; granted to Admin only by default), a reason and a date no earlier than the document; the period lock applies. It posts the mirror of each journal, re-opens the bills and invoices the document settled, and marks it Reversed. It refuses with a plain reason when unsafe: a cheque (use Cheques: bounce, return or cancel), a receipt advance already applied elsewhere, a payment with withholding tax, a bill already paid, a voucher whose fine was deducted in payroll, or a journal in a finalized bank reconciliation.
- **Finance menu:** 17 links down to 9: Vouchers, Cash and Bank Accounts, Cheques, Bank Reconciliation, Ledgers, Chart of Accounts, Assets, Budgets and Finance Setup. Finance Setup joins taxes, exchange rates and dimensions (cost centres) with tabs. Every old address still works.
- **What stays as before (follow-ups):** document numbers (PAY, RCV, TRF…) remain on drafts, and the voucher number is added when posted, as SAP Business One shows a document number and a journal number. A customer receipt still settles one customer and a payment one payee; several parties go on an "other" voucher without invoice allocation. Expense bills are still their own document rather than vendor-bill lines without a goods receipt; that would need non-stock lines on vendor bills. Loans, advances and landed costs are reversed in their own modules.

### Stage 4: Closing and reports
- **Cash book report** (Reports › Finance › Cash book): one cash or bank account's opening balance, receipts, payments and closing balance, voucher by voucher (with the voucher number linking to its printout) or totalled by day or month. It is the account's ledger, so it always agrees with the general ledger.
- **Monthly cash close** (Finance › Month-end Close): someone counts the cash; the book balance at month end and the difference are stored. A second person closes it: the difference posts to the new Cash Over and Short account, and the cash book is closed up to that date (JournalPoster refuses anything dated on or before it for that cash account). The next month starts from the closing balance. Reopening needs `month_end.override` and a reason, and reverses the over/short entry. Months close in order.
- **Month-end checklist** for a month: documents still draft or approved, each cash account counted and closed, each bank account reconciled to month end, depreciation posted, foreign balances revalued (with FX accounting on), payroll posted (with Payroll on) and the trial balance agreeing. It ends with "Lock up to <month end>" (`period_lock.edit`, reason logged). The lock never moves backwards.
- **Year-end close** to Retained Earnings (ERPNext's period closing voucher): one journal per currency, dated the last day of the fiscal year, takes every income, cost and expense balance of the year to Retained Earnings (base amounts carried exactly with FX accounting on). The journals are flagged `is_closing`, so the P&L, expense, budget and dimension reports for that year still show its figures. Running it again closes only late postings ("Nothing is left" when there is none). Reversing posts the mirror of every closing journal. It does not lock the period; the checklist does.
- **Trial balance:** opening, period and closing columns, each as Dr and Cr, for the chart's tree (groups add up the accounts under them). It has a level filter (1, 1–2, 1–3 or all), shows or hides zero balances, defaults to the fiscal year to date, and links each account to its ledger. A Total row shows that debits equal credits in every column pair.
- **Profit and loss:** revenue, cost of sales, **gross profit**, expenses and net profit, with a comparison column (the same dates a year earlier, or the period before) and drill-down to the ledger.
- **Balance sheet:** a comparison column (the same date a year earlier, or the end of the previous fiscal year), drill-down to the ledger, and "Total liabilities and equity" next to "Total assets".
- **Permissions:** new `month_end.view`, `.post` (count cash, close the year), `.approve` (close a cash count, a second person) and `.override` (reopen a count, reverse a year close). Accountants get view and post.
- **Tests changed because the intended behaviour changed:** `ReportsTest` and `SetupWizardTest` read the trial balance's new Total row instead of the old debit and credit column totals.

### Stage 5: Accounting treatments
- **GRNI:** a goods receipt now posts Dr Inventory / Cr Goods Received Not Invoiced (new system account 2150, no party). The vendor bill moves the billed goods' value from GRNI to Accounts Payable for the vendor, so the vendor is owed only once billed (ERPNext's "Stock Received But Not Billed", SAP Business One's allocation account). Partial bills clear part by part (`goods_receipt_lines.grni_open`). A purchase return comes off GRNI while the goods are unbilled and off the vendor once billed. Billing more than what is still in GRNI (only with the over-billing override) goes to Purchase Returns and Allowances. Bill lines use the receipt's rate, so there is no price difference at billing: price changes go through debit notes or landed cost, as before. Receipts posted before this change credited the vendor directly and keep that (NULL `grni_open`). New report: Purchasing › Goods received not billed, which agrees with the GRNI account.
- **Foreign currency on by default (IAS 21):** a new company (the base seeders on an empty database, as the installer runs) starts with FX accounting on. An installation that has already posted keeps its setting, and Finance Setup › Exchange rates switches it either way. The invoice and receipt forms show an exchange-rate field for foreign-currency customers, with the rate table's rate as the default and a hint when none exists. A missing rate stops posting with "Type the rate on the document, or add it in Finance › Finance Setup › Exchange rates". The demo company now runs with FX accounting on, and its rates start in August 2026. `AGENTS.md` is updated, replacing the old "no exchange rate" rule.
- **Gratuity accrual (IAS 19):** new setting "Accrue gratuity every month with payroll" (HR › Statutory › Retirement benefits; off by default, needs gratuity on). Each posted payroll accrues salary ÷ 30 × gratuity days per year ÷ 12 per salaried employee: Dr Gratuity, Cr Gratuity Provision (new system account 2550, non-current). The amount is stored on the payroll line, and the final settlement pays gratuity from the employee's accrued provision first, then expenses any rest.
- **Fixed on the way:** the Stage 4 change that left closing journals out of the expense, dimension and budget reports had swallowed part of two queries (the expense report lost its expense-type filter, and profit by dimension broke). The demo-data test caught it, and it is fixed here. The Stage 3 `/finance/setup` route got its permission middleware.
- **Tests changed because the intended behaviour changed:** `PurchasingTest` and `LandedCostTest` expect the received goods in GRNI, not on the vendor, until billed. `FinanceScreensTest` expects a new expense to be an expense bill (vendor required; "paid now" refused for a new one).

### Stage 6: Payroll and attendance
- **Allowance and deduction types** (HR › Pay Setup): each is an earning or a deduction, a fixed amount or a percentage of the monthly salary, and taxable or not. They are assigned to employees from a date, optionally to a date, and optionally with the employee's own value; a new assignment of the same type ends the open one the day before. Payroll lists each one on the payslip by name, keeps their totals on the line (`component_earnings`, `component_deductions`, `non_taxable_earnings`) and leaves non-taxable allowances out of the taxable income. Allowances add to the pay cost and deductions reduce it. The old single "allowances" amount stays as "Other allowances" for one-off additions.
- **Shifts:** each has a name, start and end (an end before the start makes it a night shift), late-entry grace, early-leave grace and an overtime threshold. A shift is resolved employee → department → company default, and Pay Setup shows which level applied for each employee. Device attendance uses the employee's shift: a night shift's morning punches count for the day it started, and the shift's own late grace comes before the policy's. The company's existing single shift becomes the default shift "General", and the Devices screen's shift box now edits that same shift.
- **Absence:** working days = days in the month less weekly off days (Pay Setup; Sunday by default) and public holidays (Pay Setup). Applying device attendance to the month records working days, days off and absent days (working days not present and not on approved leave), and payroll deducts absent days like unpaid days.
- **Early leaving:** device attendance records early-leave hours and count after the shift's grace. A new policy option, "Deduct for early leaving", deducts them at the hourly rate. It is on for new policies and off for existing ones and the company default, so earlier results do not change silently.
- **HR review before posting:** unchanged. The monthly attendance grid stays editable until payroll for the month is posted, and the payroll run still needs another person's approval.
- **Salary sheet by department** (Reports › HR): each employee's salary or wages, overtime and arrears, allowances, attendance deduction, other deductions, tax/contributions/PF, loans and advances, and net, grouped by department with subtotals and a grand total.
- **Permissions:** new `pay_setup.view/create/edit/delete` (HR role).

### Stage 7: Review, demo data and documents
- **Demo company:** now has allowance and deduction types and their assignments, day, morning and night shifts (an employee and a department assigned), public holidays and gratuity accrual on the posted October payroll. It also has a receipt from other sources over several lines, a reversed journal voucher, and October's cash counted and closed by a second person. FX accounting is on, with rates from August 2026. A check on the demo company found no screen in the sidebar with an empty list.
- **Production quantities** (PTC transactions, child and move quantities, contractor jobs and their issues, material processing, rejections, manual piece work) are validated to at most 4 decimals and below the column limit. This closes performance item 7 in `docs/STATUS.md`.
- **Voucher printout** works for journals whose source has no number (a cash count's over/short entry). The demo-data test caught this.
- **Documents:** `AGENTS.md` (foreign currency under IAS 21, JournalPoster's controls, chart of accounts, GRNI, vouchers and reversal, reports; the stale `public/videos` line), `docs/STATUS.md` (what is built, go-live checks for the accountant, follow-ups), `CHANGELOG.md`, and the user guide (Finance and HR screens, the month-end task).
- **Second pass (finishing the task):**
  - **Vendor bills take expense and service lines** (an account, a description and an amount, with no goods receipt). Posting debits the account and credits the vendor, the tax group covers them, and budgets check each line's account (`BudgetControl` sources may return several account/amount pairs). This is the task's "unpaid expense → a vendor bill without GRN lines". New expense bills are vendor bills; the expense-bill create screen sends users to the vendor bill form, and expense bills saved before stay readable and payable.
  - **The P&L and balance sheet** get a "Show: totals by group" option, the chart's levels on the statements (`GlBalances::representatives`).
  - **Reverse** now also covers employee loans and salary advances (`loans.reverse`, `advances.reverse`) while nothing has been recovered through payroll.
  - **Performance items 1–6** in `docs/STATUS.md` are done: report rows cached by data version, a set-based FX backfill, ledgers starting at the fiscal year, order grids without a server round trip per item, dashboard balances cached until the next journal, and approval counts that agree.
  - **Module review of Sales, Inventory, Delivery and Settings:** a read-only review found seven genuine defects, all now fixed with tests:
    1. A false "not enough stock" error at dispatch when another order reserved the item; reservations are now compared with the item's whole stock, not the picked lot.
    2. Goods could be dispatched on a cancelled or closed order; cancel and close now refuse while deliveries are in progress, and allocation and dispatch check the order is open.
    3. Goods returned after an invoice draft was saved were billed; posting now refuses.
    4. Two drafts posted at once could invoice one delivery line twice; the delivery lines are now locked.
    5. A posted stock adjustment's lines could be rewritten from an edit screen left open; the draft is now re-checked under a lock.
    6. Two returns saved at once could take back more than was sent; this is now re-checked at posting under the delivery line's lock.
    7. Credit notes always debited Sales; they now follow the invoice's sales accounts (Sales of Rejected Goods) and dimensions.
    - Deliveries and returns are now deleted through `deleteDraft` (locked), and `Deliveries::save()` re-checks the draft under its lock.
  - **Tests changed because the intended behaviour changed:** `FinanceScreensTest` expects the expense-bill create screen to send users to the vendor bill form.

## Demo data completeness (December 2026)

A table-by-table check of the demo company found screens still empty. `DemoDataSeeder::seedRemainingScreens()` now adds:
- **Finance:** tax codes, groups and rules from the country pack; a cutting table with depreciation posted for August–November; October's foreign balances revalued; an imported bank statement, auto-matched to the books, with one bank charge still to book.
- **Payroll:** a payroll policy for the piece-rate stitchers; a leave adjustment.
- **Production:** a rejection decision (scrap); a posted material process (leather cut into panels).
- **Settings and setup:** a label template; a note on a sales order; a draft (unposted) opening batch.

Still empty by design: year closings (the demo year is open), finished bank reconciliations, attachments (no files in the seeder), and system tables (jobs, cache, sessions, notifications).

Loading the demo company showed a bug, now fixed: the material process page did not load the item behind each line.

Three depreciation tests in `AccountingDepthTest` now count only the asset they create, because the demo company posts depreciation of its own.

