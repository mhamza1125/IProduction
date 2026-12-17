# IProduction security controls

This document lists the security controls built into IProduction, so customers and their auditors can review them. Each control names where it lives in the code and the test that proves it. Settings › Security holds the company-adjustable values.

IProduction is installed per company. It runs on the company's own server, with its own database, and needs no outside service. Email is optional and off by default.

## Sign-in and accounts

| Control | Details | Where | Test |
|---|---|---|---|
| No self-registration | Accounts are created by an administrator; email password reset is off. | `config/fortify.php` | `AuthenticationTest` |
| Deactivated users | Deactivated users cannot sign in, and their sessions end on the next request. | `FortifyServiceProvider`, `EnsureUserIsActive` | `AuthenticationTest`, `UsersTest` |
| Password policy | Minimum length (default 10, setting 8–128). Letters and numbers are always required; mixed case and symbols are optional. The policy applies to every password set by a user or an administrator. | `AppServiceProvider` (`Password::defaults`), `SecurityPolicy` | `SecurityTest` |
| Account lockout | An account locks after N wrong passwords in a row (default 10; 0 = off) for M minutes (default 15). While locked, even the right password is refused. Administrators get an in-app alert, and can unlock the account (Settings › Users) or set a new password. A successful sign-in resets the count. | `AccountLockout`, `FortifyServiceProvider` | `SecurityTest` |
| Login throttling | 5 attempts per minute per login name and IP address. Two-factor codes: 5 per minute. | `FortifyServiceProvider` | `SecurityTest` |
| Two-factor sign-in | Uses authenticator apps (TOTP) and supports recovery codes. | Laravel Fortify, profile page | Fortify's own tests |
| Mandatory two-factor | Optional setting, off by default. Users holding listed permissions (default: `settings.edit`, `users.*`, `roles.*`, `*.approve`, `*.post`, `credit.override`) must turn on two-factor sign-in before using anything except their profile, and cannot turn it off. | `RequireTwoFactor`, `SecurityPolicy` | `SecurityTest` |
| Sign out everywhere on password change | When a user changes their own password, their other sessions are deleted (database session store) and the "remember me" token is replaced. An administrator setting a new password also unlocks the account and ends all of that user's sessions. | `AccountLockout::signOutEverywhere`, `UpdateUserPassword`, `Users\Form` | `SecurityTest` |

## Sessions

| Control | Details | Where |
|---|---|---|
| Secure cookie | The session cookie is marked `Secure` whenever the site is reached over HTTPS (set `SESSION_SECURE_COOKIE=true` to force it). It is always `HttpOnly` and `SameSite=Lax`. | `HardenSession`, `config/session.php` |
| Idle timeout | Users are signed out after the idle time set in Settings › Security (default 120 minutes, setting 5–1440). | `HardenSession` |
| CSRF | Every form and Livewire request needs the session's token. The only exception is the CSP report endpoint, which receives data only. | Laravel, `bootstrap/app.php` |

## Authorization

| Control | Details | Where | Test |
|---|---|---|---|
| Permission per action | Permissions are named `{resource}.{action}` and checked on the route (`can:` middleware) **and** in every Livewire action that changes data (`$this->authorize()`). | modules' `routes/web.php`, Livewire components | per-module tests |
| Route audit | A test fails if any signed-in route lacks a permission, apart from a short, reviewed list of self-service pages (profile, own password, own two-factor, dashboard, inbox). | — | `SecurityTest` ("protects every signed-in route") |
| Records, prints and exports | A user without permissions is refused on every protected screen, record page, print and export (403, or 404 for a record that does not exist). | — | `SecurityTest` ("refuses every protected screen") |
| Attachments | Files are stored on the private disk under random names. They are downloaded only through a route that checks the user can view the record they belong to. Laravel's signed local-file route is switched off. | `AttachmentController`, `config/filesystems.php` | `SecurityTest`, `AttachmentsTest` |
| Sensitive data | Cost (`cost.view`), salary and rates (`salary.view`), profit (`profit.view`) and bank balances (`bank_balance.view`) have their own permissions. Screens, exports, prints and reports all respect them (reports declare extra permissions). | Livewire `exportColumns()`, print views, report definitions | `SecurityTest`, `ProductionScreensTest`, report tests |
| Separation of duties | The creator of a document can never approve it when its type needs approval (Super Admin included). | `SeparationOfDuties`, `DocumentWorkflow` | workflow tests |
| Admin role protected | Admin passes every permission check, so only an Admin may give or remove the Admin role, or edit, unlock or deactivate an Admin's account. A user who only holds `users.edit` cannot. | `Users\Form`, `Users\Index` | `IntegrityFixesTest` |
| Numbers never trusted from the browser | Document numbers and codes are assigned on the server when saving, never posted by a form, and a saved document's number cannot change. | `DocumentNumber`, `HasDocumentWorkflow` | `NumberingSafetyTest` |
| Module switches | A switched-off module's routes, menus, reports and permissions are unavailable. | `EnsureModuleEnabled`, `AppServiceProvider` gate | `ModulesTest` |

## Browser protection

| Control | Details | Where | Test |
|---|---|---|---|
| Content-Security-Policy | Enforced by default. Scripts come only from this server and must carry the response's random nonce; Vite, Livewire and the one inline script all carry it. `'unsafe-eval'` is allowed because Alpine's standard build evaluates its attribute expressions. Inline event handlers (`onclick=`) are not allowed, and a test checks that none exist. Plugins, framing by other sites, foreign form targets and `<base>` rewrites are blocked. Violations are reported to `/csp-report` and logged. Settings › Security can switch to report-only or off. | `SecurityHeaders`, `CspReportController` | `SecurityTest`; checked page list in `docs/roadmap/plans/P16-csp-pages.md` |
| Other headers | `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, a `Permissions-Policy` that turns off camera, microphone, location and payment, `Cross-Origin-Opener-Policy: same-origin`, and HSTS over HTTPS in production. | `SecurityHeaders` | `HardeningTest` |

## Rate limits

Limits apply per user and per target (a screen, report or document), so normal work is never blocked. Going over a limit shows a message, not an error page.

| Action | Limit |
|---|---|
| Sign-in | 5 per minute (per login and IP address) |
| Two-factor code | 5 per minute |
| Password change | 5 per minute |
| Excel/CSV export | 10 per minute per list or report |
| Report filter changes (each one rebuilds the report) | 30 per minute per report |
| Print / PDF | 30 per minute per document |
| File imports (master data, opening balances, bank statements, exchange rates) | 10 per minute per screen |
| Attachment uploads | 20 per minute |
| CSP reports | 30 per minute per address |

Defined in `App\Support\Security\Throttle`; tested in `SecurityTest`.

## Files and data

| Control | Details | Where |
|---|---|---|
| Upload checks | Both the extension and the actual content type must be allowed; files are limited in size and count per upload. | `Attachments` |
| Photo metadata | Uploaded JPEG, PNG and WebP images are re-encoded, which drops EXIF data (camera, GPS location, time). JPEG orientation is applied first. The company logo is re-encoded too. | `ImageSanitizer`, `Settings\Company` |
| Spreadsheet formulas | Exported cells that start with `=`, `+`, `-` or `@` are neutralised. | `SafeCell` |
| Money and quantities | Stored as decimals, never floats. | data rules in `AGENTS.md` |
| Immutable postings | Posted documents and journals cannot be edited or deleted; mistakes are reversed. Stock and journals are append-only ledgers. | `DocumentWorkflow`, `JournalPoster`, `StockLedger` |
| Audit trail | Changes to master data, documents, settings and security events (lockouts, unlocks, password changes) are logged with the user, time and before/after values. | Spatie Activitylog, Settings › Audit log |
| Secrets in settings | The SMTP password is encrypted with the application key and never shown back. | `MailSettings` |
| Licence | Licence files are verified with an Ed25519 public key. The private key never ships with the product. | `Support/Licensing`, `docs/LICENSING.md` |
| Backups | Daily database backup; can be copied to a second disk. | `BackupDatabase` |
| Production safety | Destructive database commands are refused in production, and tests refuse to run unless the database name ends in `_test`. | `AppServiceProvider`, `TestCase` |
| Dependencies | `composer audit` reports no known advisories (Laravel 13.46). | `composer.lock` |

## What the installer must do

These controls live on the server and are outside the application:

- Serve the site over HTTPS (HSTS and secure cookies follow automatically). On a plain-HTTP office network, keep the server off the internet.
- Keep `.env` readable only by the web server user; never commit it. Use a strong `APP_KEY` and keep a copy safe: it decrypts the SMTP password and two-factor secrets.
- Give the database user only the IProduction database.
- Keep the operating system, PHP and MySQL updated. Run `composer audit` when applying an update package.
- Store backup copies on another disk or machine.
