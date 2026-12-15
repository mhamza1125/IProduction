# Profile history: one view of a person or business

## Found
- Customers, vendors, employees and contractors share one profile page frame (`<x-people::profile>`) and a `party_id`.
- The pages showed details, the balance and ledger link, attachments, notes and the change history. Employees also had salary history. Vendor and contractor pages linked to each other when marked as the same business.
- Records about a person live in their modules: 7 tables for customers, 9 for vendors, 19 for employees and 7 for contractors, plus payments, cheques and journal lines linked to any of the four types.
- No contact-person or project tables, and no link between system users and employees.

## Built
- **Section registry** (`App\Support\Profiles`):
  - `ProfileSection` describes one kind of record on a profile: which profile types, the permission, the query, the date column and how to show a row, plus an optional amount column, currency column, amount permission and statuses left out of totals.
  - Modules register their own sections in `{Module}\Profile\Sections`, so the profile page never reads another module's tables.
  - `ProfileHistory` reads them (read-only): an overview (count, period totals per currency, latest 5), one section's records page by page, and a combined timeline. Each section contributes at most offset + limit rows, so paging stays cheap on long histories.
- **Sections registered:**
  - Customer: quotations, sales orders, deliveries, invoices, credit notes, delivery returns, receipts.
  - Vendor: purchase orders, goods receipts, vendor bills, purchase returns, debit notes, landed costs, quality inspections, expenses.
  - Employee: pay rate changes, pay (payroll lines), monthly and daily attendance, leave, loans, salary advances, final settlement, piece work.
  - Contractor: piece work, contractor jobs.
  - Everyone: payments, cheques.
- **On every profile page** (`people::profile-tabs`, loaded after the page): **Overview**, **Activity** (timeline across modules), one tab per section, a period selector (3 / 12 months, 3 years, all), "Show more" paging, and a **Same business** panel listing the party's other roles. Rows link to the document's own screen.
- **Permissions:** a section appears only with its module's view permission. Pay amounts, loans, advances, settlements, piece-work amounts and pay rates also need `salary.view`; without it, amounts and totals are blank.
- **Totals** are per currency, because customer documents stay in their own currency. Cancelled and draft documents are listed but not totalled; reversed receipts and payments are left out of totals too.

## Tests
`tests/Feature/People/ProfileHistoryTest.php` (4):
- the customer overview with period totals per currency, cancelled orders excluded from totals, and timeline order and paging;
- sections by permission, and pay amounts hidden without salary access;
- the same-business panel;
- the screen: tabs, period, "Show more", an invalid tab, rendering on the customer page, and an unknown type.

All four profile types were also run against the demo company.

## Deferred
- Linking or merging parties across customer, vendor and contractor (only vendor ↔ contractor can be linked today).
- Contact persons, and projects.
- Linking system users to employees, which would let what an employee did in the system show on their profile.
- A performance summary (output vs rejections vs attendance) needs agreed rules first.
