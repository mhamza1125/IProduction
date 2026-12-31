# Deploying claude/palls to Hostinger

## The simple way: one command

Over SSH, in the site's app folder (a git clone of this repository on `claude/palls`):

```bash
bash deploy.sh
```

It pulls the latest `claude/palls`, runs `composer install --no-dev`, puts the site in maintenance mode, backs up the database, migrates, syncs permissions, rebuilds the caches and brings the site back. On `claude/palls` the built front-end files (`public/build`) are committed, so the pull brings them and nothing has to be uploaded (the server has no Node). Whoever changes screens runs `npm run build` and commits the result with `git add -f public/build` (the folder is in `.gitignore` for the other branches). The first time, remove the hand-uploaded copy on the server first: `rm -rf public/build`, otherwise git refuses to overwrite it. Set `PHP_BIN` or `COMPOSER_BIN` if your plan uses other commands, for example `COMPOSER_BIN=composer2 bash deploy.sh`.

## Notes

- The site folder must be a git clone of this repository on `claude/palls`. If the repository is private, give the server a read-only **deploy key** (GitHub › Settings › Deploy keys) and use the SSH remote `git@github.com:mhamza1125/IProduction.git`.
- Hostinger shared hosting disables `proc_open`: the script runs Composer with `--no-scripts` and `package:discover` directly, and `db:backup` then writes the dump with PHP instead of `mysqldump`.
- The scheduler needs its cron entry once (hPanel › Cron Jobs, every minute): `cd /path/to/public_html && php artisan schedule:run >> /dev/null 2>&1`.
- The deploy never seeds data and never runs `migrate:fresh`. A seeder is run by hand only when needed: `php artisan db:seed --class=NameOfSeeder --force`.
