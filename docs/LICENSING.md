# Licensing, installation and updates

Everything works offline. The vendor (you) keeps one Ed25519 **signing key pair**: the private key signs licence files and update packages; the public key goes into every installation and only verifies.

## 1. Create the signing key (once, on your own machine)

```bash
php tools/license/keygen.php /secure/offline/iproduction-signing-key.json
```

- The JSON file holds the **private key**. Keep it offline and backed up (e.g. two encrypted USB drives). Never commit it, never copy it to a client server. If it leaks, anyone can make licences and updates.
- The command prints the **public key**. Put it in each installation's `.env` as `LICENSE_PUBLIC_KEY=...` (or set the default in `config/iproduction.php` before building releases, so every installation has it).
- `tests/Fixtures/license/test-keypair.json` is a **test key pair** used only by the automated tests. Never use it for real licences.

## 2. Install IProduction on a client server

```bash
php artisan iproduction:check                      # server requirements (PHP, extensions, MySQL, folders, mysqldump, queue)
php artisan iproduction:install --db-host=127.0.0.1 --db-database=iproduction --db-username=iproduction --db-password='…' \
    --admin-email=owner@client.example --app-url=http://erp.local
```

The installer writes `.env` only if it does not exist (app key generated, production mode), checks the server, refuses to run on a database that already has users (use `--force` only if you know why), migrates, seeds the base data, syncs permissions and creates the first administrator (a password is generated and printed if `--admin-password` is not given). It prints the **installation id**. Then set up the scheduler cron entry and the queue worker (docs/GO-LIVE.md).

A web setup screen is not included: installation is a one-time server task done by whoever installs the server (see `docs/DECISIONS.md`, P4).

## 3. Issue a licence

The client runs `php artisan license:show` (or opens Settings › About) and sends you the installation id.

```bash
php tools/license/make-license.php --key=/secure/offline/iproduction-signing-key.json \
    --installation=<installation id> --company="Client Name" --edition=manufacturing \
    --modules=purchasing,sales,delivery,production --users=15 --support-until=2027-12-31 \
    --id=LIC-2026-014 --out=client.license.json
```

The client installs it with `php artisan license:install client.license.json` or in Settings › About.

- A valid licence decides the enabled modules (editions: `config/editions.php`) and the number of **active** users.
- **Support end date** only blocks installing updates released after it. The system keeps working, and all data can still be used and exported.
- A licence for another installation, a changed file or a file signed with another key is rejected. An invalid licence file on disk is ignored (with the reason shown in Settings › About); nothing is locked.
- Without a licence the system runs all modules (the Settings › Modules choice applies) but cannot install update packages.

## 4. Build and install an update

Build a release folder (clean checkout of the release tag, `composer install --no-dev`, `npm ci && npm run build`), then:

```bash
php tools/license/make-update.php --key=/secure/offline/iproduction-signing-key.json --source=/path/to/release \
    --version=1.1.0 --min-version=1.0.0 --released-at=2027-01-10 --out=iproduction-1.1.0.zip [--delete=old/file.php]
```

On the client server:

```bash
php artisan iproduction:update iproduction-1.1.0.zip --dry-run   # checks only
php artisan iproduction:update iproduction-1.1.0.zip
```

Steps: verify the signature, product, version order (only forward, `min_version` respected), the licence's support period and every file's SHA-256; maintenance mode; `db:backup` and `db:verify-backup`; copy files (`.env`, `storage/` and `VERSION` are never touched by a package; replaced files are kept in `storage/app/private/update-rollback/<from>-to-<to>-<time>/`); `migrate --force`; `optimize:clear`; smoke check (database reachable, no pending migrations, routes load); leave maintenance mode. If a step fails, the command stops, the site stays in maintenance mode and the exact restore steps are printed (copy back the rollback files, restore the database backup, `php artisan up`).

## 5. Dry run of a full update (done on a test install, 2026-12-12)

Run in the development container with the test key pair, against the dev database and a scratch installation folder:

```
$ php artisan license:show            → Installation id: 00f150e1-…
$ php tools/license/make-license.php --key=tests/Fixtures/license/test-keypair.json --installation=00f150e1-… \
      --company="Demo Co" --edition=manufacturing_payroll --modules=purchasing,sales,delivery,production,payroll \
      --users=25 --support-until=2027-12-31 --id=LIC-DRYRUN --out=demo.license.json
Licence LIC-DRYRUN written to demo.license.json.
$ php artisan license:install demo.license.json
Licence LIC-DRYRUN for Demo Co installed (manufacturing_payroll).
$ php tools/license/make-update.php --key=… --source=release --version=1.1.0 --min-version=1.0.0 --released-at=2027-01-10 --out=iproduction-1.1.0.zip
Update package iproduction-1.1.0.zip (2 files) written.
$ php artisan iproduction:update iproduction-1.1.0.zip --root=target --dry-run
Update 1.0.0 → 1.1.0: 2 files, 0 removed.
 replace app/Support/Example.php
 add     app/Support/NewFile.php
Dry run: the package is valid. Nothing was changed.
$ php artisan iproduction:update iproduction-1.1.0.zip --root=target
→ Maintenance mode        Application is now in maintenance mode.
→ Backup                  Backup written to storage/app/private/backups/iproduction-2026-12-12-150522.sql.gz
→ Verify backup           Backup iproduction-2026-12-12-150522.sql.gz restores cleanly and matches the live database.
→ Copy files
→ Migrate the database    Nothing to migrate.
→ Clear caches            config, cache, compiled, events, routes, views DONE
→ Smoke check
                          Application is now live.
Updated to 1.1.0.
$ cat target/VERSION      → 1.1.0
```

The automated tests (`tests/Feature/Core/LicensingTest.php`) cover valid, tampered, wrong-key, expired-support and other-installation licences, the user limit, and update packages (bad signature, damaged file, older version, minimum version, protected and unsafe paths, a full apply with rollback copies).
