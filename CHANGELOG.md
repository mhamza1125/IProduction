# Changelog

## Unreleased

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
