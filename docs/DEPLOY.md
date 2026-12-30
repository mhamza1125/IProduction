# Deploying claude/palls to Hostinger

## The simple way: one command

Over SSH, in the site's app folder (a git clone of this repository on `claude/palls`):

```bash
bash deploy.sh
```

It pulls the latest `claude/palls`, runs `composer install --no-dev`, puts the site in maintenance mode, backs up the database, migrates, syncs permissions, rebuilds the caches and brings the site back. It builds the front-end assets too when Node is available on the server; otherwise run `npm run build` on your own computer and upload `public/build` when screens change. Set `PHP_BIN` or `COMPOSER_BIN` if your plan uses other commands, for example `COMPOSER_BIN=composer2 bash deploy.sh`.

## Automatic deploy (optional)


Every push to `claude/palls` runs CI (Pint, Larastan, the test suite, the front-end build). When CI passes, `.github/workflows/deploy-palls.yml` deploys that exact commit to the Palls site:

1. builds the front-end assets on GitHub and uploads them to `public/build`;
2. on the server: `git` fast-forwards to the tested commit, `composer install --no-dev`, maintenance mode on, `php artisan db:backup`, `migrate --force`, `permissions:sync`, `optimize:clear` and `optimize`, maintenance mode off;
3. checks that the login page answers.

A failed step stops the deploy; the site comes back out of maintenance mode either way. If the backup fails, nothing is migrated. The deploy never seeds data and never runs `migrate:fresh`.

Until the variable `HOSTINGER_HOST` is set, the workflow does nothing.

## One-time setup

### 1. On Hostinger

- hPanel › Advanced › **SSH Access**: enable SSH and note the **IP/host**, **port** (usually `65002`) and **username**.
- Make sure the site folder is a **git clone of this repository on `claude/palls`**. Over SSH, if it isn't yet:

  ```bash
  cd ~/domains/YOUR-DOMAIN
  git clone --branch claude/palls https://github.com/mhamza1125/IProduction.git app
  ```

  Point the domain's document root at `app/public` (hPanel › Websites › your site), copy your `.env` into `app/`, and run `composer install --no-dev --optimize-autoloader` and `php artisan key:generate` once if it's a new install. The `.env` must keep `APP_ENV=production` and `APP_DEBUG=false`.
- Create a deploy key pair **on the server**:

  ```bash
  ssh-keygen -t ed25519 -f ~/.ssh/github_deploy -N "" -C "github-deploy"
  cat ~/.ssh/github_deploy.pub >> ~/.ssh/authorized_keys
  cat ~/.ssh/github_deploy
  ```

  The last command prints the **private** key. Copy it into GitHub (next step), then you may delete `~/.ssh/github_deploy` from the server. Never paste it anywhere else.

### 2. On GitHub (Settings › Secrets and variables › Actions)

**Secrets** tab:

| Name | Value |
|---|---|
| `HOSTINGER_SSH_KEY` | the private key printed above, including the BEGIN and END lines |
| `HOSTINGER_KNOWN_HOSTS` | optional: the output of `ssh-keyscan -p 65002 YOUR-HOST` run from your own computer; pins the server's identity |

**Variables** tab:

| Name | Example | Required |
|---|---|---|
| `HOSTINGER_HOST` | `153.92.0.10` | yes (setting it switches deploys on) |
| `HOSTINGER_PORT` | `65002` | no (default 65002) |
| `HOSTINGER_USER` | `u123456789` | yes |
| `HOSTINGER_PATH` | `/home/u123456789/domains/palls.example.com/app` | yes |
| `HOSTINGER_URL` | `https://palls.example.com` | no (enables the final check) |
| `HOSTINGER_PHP` | `/opt/alt/php84/usr/bin/php` | no (default `php`) |
| `HOSTINGER_COMPOSER` | `composer2` | no (default `composer`) |

### 3. First run

GitHub › Actions › **Deploy Palls** › **Run workflow** on `claude/palls` deploys the current commit without waiting for a push. After that, deploys happen on their own after each successful CI run on `claude/palls`.

## Notes

- Deploys only follow pushes to `claude/palls`; `main` and `claude/dev` are never deployed.
- The scheduler still needs its cron entry on Hostinger: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`.
- `db:backup` needs `mysqldump` on the server; check once with `php artisan db:backup` over SSH. Backups are kept as configured in Settings.
- To deploy by hand instead, run the same commands as step 2 above over SSH.
