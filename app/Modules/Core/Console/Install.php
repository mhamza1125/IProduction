<?php

namespace App\Modules\Core\Console;

use App\Models\User;
use App\Support\Install\Requirements;
use App\Support\Licensing\Licensing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * First installation on a server, fully offline: writes .env (from .env.example)
 * with the database settings, generates the app key, checks the server,
 * migrates, seeds the base data and creates the first administrator.
 * Refuses to run on a database that already has users unless --force.
 */
class Install extends Command
{
    protected $signature = 'iproduction:install
        {--db-host=127.0.0.1} {--db-port=3306} {--db-database=iproduction} {--db-username=iproduction} {--db-password=}
        {--admin-name=Administrator} {--admin-email=} {--admin-password= : Leave empty to generate one}
        {--app-url=http://localhost}
        {--env-file= : Path of the .env file to write (default: the app\'s .env)}
        {--force : Run even though the database already has users}';

    protected $description = 'Install IProduction: .env, app key, server checks, database and first admin';

    public function handle(Requirements $requirements, Licensing $licensing): int
    {
        $envFile = (string) ($this->option('env-file') ?: base_path('.env'));
        $values = [
            'DB_HOST' => (string) $this->option('db-host'), 'DB_PORT' => (string) $this->option('db-port'),
            'DB_DATABASE' => (string) $this->option('db-database'), 'DB_USERNAME' => (string) $this->option('db-username'),
            'DB_PASSWORD' => (string) $this->option('db-password'), 'APP_URL' => (string) $this->option('app-url'),
        ];

        // 1. .env: written only when missing, so a re-run never overwrites settings.
        if (! File::exists($envFile)) {
            $env = File::exists(base_path('.env.example')) ? (string) File::get(base_path('.env.example')) : '';
            $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
            $values['APP_ENV'] = 'production';
            $values['APP_DEBUG'] = 'false';
            File::put($envFile, self::setEnv($env, $values));
            $this->info("Wrote {$envFile} (app key generated).");
            // Use the new database settings in this run too.
            config(['database.connections.mysql' => array_merge((array) config('database.connections.mysql'), [
                'host' => $values['DB_HOST'], 'port' => $values['DB_PORT'], 'database' => $values['DB_DATABASE'],
                'username' => $values['DB_USERNAME'], 'password' => $values['DB_PASSWORD'],
            ])]);
            DB::purge('mysql');
        } else {
            $this->line("{$envFile} exists; it is left as it is.");
        }

        // 2. Server checks.
        $checks = $requirements->check();
        $failed = array_filter($checks, fn ($c) => $c[1] === 'error');
        foreach ($failed as $c) {
            $this->error("{$c[0]}: {$c[2]}");
        }
        if ($failed !== []) {
            $this->error('Fix these and run the installer again ("php artisan iproduction:check" lists every check).');

            return self::FAILURE;
        }

        // 3. Never install over a company's data by accident.
        try {
            $hasUsers = Schema::hasTable('users') && User::query()->exists();
        } catch (Throwable) {
            $hasUsers = false;
        }
        if ($hasUsers && ! $this->option('force')) {
            $this->error('This database already has users: it is installed. Use "php artisan iproduction:update" for new versions (or --force to run the installer steps again).');

            return self::FAILURE;
        }

        // 4. Database and base data; the first admin comes from the options.
        $email = (string) $this->option('admin-email');
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Give the first administrator\'s email with --admin-email.');

            return self::FAILURE;
        }
        $password = (string) ($this->option('admin-password') ?: Str::password(16));
        config(['iproduction.admin' => ['name' => (string) $this->option('admin-name'), 'email' => $email, 'password' => $password]]);

        foreach ([['migrate', ['--force' => true]], ['db:seed', ['--force' => true]], ['permissions:sync', []]] as [$command, $args]) {
            $this->line("Running {$command}…");
            if ($this->call($command, $args) !== self::SUCCESS) {
                $this->error("{$command} failed; nothing else was run. Fix the error and run the installer again.");

                return self::FAILURE;
            }
        }

        $this->newLine();
        $this->info('IProduction is installed.');
        $this->line("Sign in as {$email}".($this->option('admin-password') ? '' : " with the password {$password}").' and change the password.');
        $this->line('Installation id (send it to the vendor for a licence): '.$licensing->installationId());
        $this->line('Then: install the licence (php artisan license:install <file>), set up the scheduler cron entry and the queue worker service (docs/GO-LIVE.md).');

        return self::SUCCESS;
    }

    /**
     * Sets KEY=value lines in .env text (replacing existing keys, appending new ones).
     *
     * @param  array<string, string>  $values
     */
    public static function setEnv(string $env, array $values): string
    {
        foreach ($values as $key => $value) {
            $quoted = preg_match('/^[A-Za-z0-9_.:\/+=-]*$/', $value) ? $value : '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
            $line = $key.'='.$quoted;
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $env = preg_match($pattern, $env) ? (string) preg_replace_callback($pattern, fn () => $line, $env) : rtrim($env)."\n".$line."\n";
        }

        return $env;
    }
}
