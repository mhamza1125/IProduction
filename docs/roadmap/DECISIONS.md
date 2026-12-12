# Decisions made without the product owner

Each entry: feature, choice, alternatives considered, reason. Where a choice can be switched off, the setting is named.

## Setup

- **Roadmap file location.** The roadmap file was not in the repository root but in the session's uploads; it was copied from there to `docs/roadmap/ROADMAP.md`. Alternative: stop and ask. Reason: the content is the same; the instruction's intent (keep it under `docs/roadmap/`) is met.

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
