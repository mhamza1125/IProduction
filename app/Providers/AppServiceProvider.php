<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Core\Console\SyncPermissions;
use App\Modules\Core\Services\MailSettings;
use App\Support\Licensing\Licensing;
use App\Support\Livewire\FriendlyErrors;
use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\Modules;
use App\Support\Monitoring\HealthCheck;
use App\Support\Monitoring\SystemHealth;
use App\Support\Regional\Regional;
use App\Support\Security\SecurityPolicy;
use App\Support\Security\Throttle;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ModuleRegistry::class);
        $this->app->singleton(Regional::class);
        $this->app->singleton(Modules::class);
        $this->app->singleton(Licensing::class);
    }

    public function boot(): void
    {
        // An action that fails on a business rule or a database check shows a message, not an error page.
        FriendlyErrors::register();

        // The company timezone (Settings › Company, else the country pack's) for dates and timestamps.
        app(Regional::class)->applyTimezone();
        // Optional SMTP from Settings › Email (off by default: P15).
        app(MailSettings::class)->apply();

        // Security (P16): named rate limits and the password policy from Settings › Security.
        Throttle::register();
        Password::defaults(function () {
            $policy = app(SecurityPolicy::class);
            $rule = Password::min($policy->int('security.password_min', 8, 128))->max(255)->letters()->numbers();
            if ((bool) $policy->get('security.password_mixed_case')) {
                $rule->mixedCase();
            }
            if ((bool) $policy->get('security.password_symbols')) {
                $rule->symbols();
            }

            return $rule;
        });

        // /up (load balancers, uptime monitors) also checks the database and that storage is writable;
        // an exception here makes it answer 500.
        Event::listen(DiagnosingHealth::class, function () {
            DB::select('select 1');
            // P18: Redis when it is used, and the scheduler and queue worker once they have run.
            $health = app(SystemHealth::class);
            foreach (['redis', 'scheduler', 'queue'] as $key) {
                $check = $health->only($key);
                // A heartbeat never seen yet (fresh install) is a warning, not a failure.
                if ($check !== null && $check->status === HealthCheck::FAILED) {
                    throw new \RuntimeException($check->label.': '.$check->value);
                }
            }
            if (! is_writable(storage_path('framework'))) {
                throw new \RuntimeException('storage/framework is not writable.');
            }
        });

        // Catch N+1 queries, silently discarded attributes and typos in
        // attribute names while developing. Production logs, never throws.
        Model::shouldBeStrict(! $this->app->isProduction());

        // migrate:fresh, db:wipe and similar refuse to run in production.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Admin passes every permission check.
        // A disabled module's permissions are denied to everyone, Super Admin included.
        Gate::before(fn ($user, string $ability) => app(Modules::class)->allowsPermission($ability) ? null : false);
        Gate::before(fn ($user) => $user instanceof User && $user->hasRole(SyncPermissions::ADMIN) ? true : null);
        // Spatie's permission check (its own registration is switched off in config/permission.php).
        app(PermissionRegistrar::class)->registerPermissions(app(GateContract::class));
        Blade::if('module', fn (string $key) => app(Modules::class)->enabled($key));

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        $this->registerBladeDirectives();
        $this->registerBlueprintMacros();

        // Test-only tables (e.g. a sample document for the posting framework tests).
        if ($this->app->environment('testing')) {
            $this->loadMigrationsFrom(base_path('tests/Fixtures/migrations'));
            $this->app['view']->addLocation(base_path('tests/Fixtures'));
        }
    }

    private function registerBladeDirectives(): void
    {
        Blade::directive('date', fn (string $e) => "<?php echo e(\\App\\Support\\Format::date({$e})); ?>");
        Blade::directive('datetime', fn (string $e) => "<?php echo e(\\App\\Support\\Format::datetime({$e})); ?>");
        Blade::directive('money', fn (string $e) => "<?php echo e(\\App\\Support\\Format::money({$e})); ?>");
        Blade::directive('qty', fn (string $e) => "<?php echo e(\\App\\Support\\Format::qty({$e})); ?>");
    }

    private function registerBlueprintMacros(): void
    {
        /**
         * Columns used by HasDocumentWorkflow: $table->documentWorkflow();
         */
        Blueprint::macro('documentWorkflow', function () {
            /** @var Blueprint $this */
            $this->string('number', 30)->unique();
            $this->string('status', 30)->default('draft')->index();
            $this->foreignId('approved_by')->nullable()->constrained('users');
            $this->timestamp('approved_at')->nullable();
            $this->foreignId('posted_by')->nullable()->constrained('users');
            $this->timestamp('posted_at')->nullable();
            $this->foreignId('cancelled_by')->nullable()->constrained('users');
            $this->timestamp('cancelled_at')->nullable();
            $this->string('cancel_reason', 500)->nullable();
            $this->foreignId('created_by')->nullable()->constrained('users');
        });
    }
}
