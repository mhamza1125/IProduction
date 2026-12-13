<?php

namespace App\Modules\Core;

use App\Modules\Core\Console\BackupDatabase;
use App\Modules\Core\Console\CheckRequirements;
use App\Modules\Core\Console\Install;
use App\Modules\Core\Console\LangCatalog;
use App\Modules\Core\Console\LicenseInstall;
use App\Modules\Core\Console\LicenseShow;
use App\Modules\Core\Console\MonitorSystem;
use App\Modules\Core\Console\PerfMeasure;
use App\Modules\Core\Console\PerfSeed;
use App\Modules\Core\Console\RunHousekeeping;
use App\Modules\Core\Console\SendDigests;
use App\Modules\Core\Console\SyncPermissions;
use App\Modules\Core\Console\Update;
use App\Modules\Core\Console\VerifyBackup;
use App\Modules\Core\Imports\UnitsImport;
use App\Modules\Core\Services\Alerts;
use App\Modules\Core\Services\ApprovalInbox;
use App\Modules\Core\Services\CustomFields;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\Approvals;
use App\Support\Documents\DocumentCatalog;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\PeriodLock;
use App\Support\Imports\MasterImports;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;

/**
 * Core (the "Settings" menu): users, roles, company settings, currencies,
 * numbering, approvals, period lock, audit log, plus the shared services
 * every module uses (settings, numbering, posting workflow).
 */
class CoreServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Core';
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(Settings::class);
        $this->app->singleton(DocumentNumber::class);
        $this->app->singleton(Approvals::class);
        $this->app->singleton(CustomFields::class);
        $this->app->singleton(ApprovalLimits::class);
        $this->app->singleton(PeriodLock::class);
        $this->app->singleton(DocumentWorkflow::class);
        $this->app->singleton(DocumentCatalog::class);
        $this->app->singleton(ApprovalInbox::class);
    }

    public function boot(): void
    {
        parent::boot();

        MasterImports::register(UnitsImport::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncPermissions::class, BackupDatabase::class, VerifyBackup::class,
                CheckRequirements::class, Install::class, LicenseInstall::class, LicenseShow::class, Update::class, LangCatalog::class, SendDigests::class, RunHousekeeping::class, MonitorSystem::class, PerfSeed::class, PerfMeasure::class]);
        }

        // A queued job that gives up (after its retries) raises an alert in the bell.
        Queue::failing(function (JobFailed $event) {
            $job = $event->job->resolveName();
            app(Alerts::class)->toAdmins('Background job failed', class_basename($job).': '.str($event->exception->getMessage())->limit(300),
                key: 'job-failed:'.$job);
        });
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('settings', 'Settings', ['view', 'edit'], 'Settings'),
            new PermissionSet('users', 'Users', ['view', 'create', 'edit', 'export'], 'Settings'),
            new PermissionSet('roles', 'Roles', ['view', 'create', 'edit', 'delete'], 'Settings'),
            new PermissionSet('currencies', 'Currencies', ['view', 'create', 'edit'], 'Settings'),
            new PermissionSet('units', 'Units', ['view', 'create', 'edit', 'delete'], 'Settings'),
            new PermissionSet('stages', 'Production stages', ['view', 'create', 'edit', 'delete'], 'Settings', 'production'),
            new PermissionSet('lookups', 'Lookups', ['view', 'create', 'edit', 'delete'], 'Settings'),
            new PermissionSet('custom_fields', 'Custom fields', ['view', 'edit'], 'Settings'),
            new PermissionSet('print_templates', 'Print templates', ['view', 'edit'], 'Settings'),
            new PermissionSet('mobile', 'Phone area (dashboard and approvals)', ['view'], 'Settings'),
            new PermissionSet('audit_log', 'Audit log', ['view', 'export'], 'Settings'),
            // Master-data import (P13); each type also needs its own create/edit permission.
            new PermissionSet('imports', 'Data import', ['view', 'create'], 'Settings'),
            new PermissionSet('labels', 'Labels and barcodes', ['view', 'create', 'edit', 'delete', 'print'], 'Settings'),
            new PermissionSet('period_lock', 'Period lock', ['edit', 'override'], 'Settings'),
            new PermissionSet('high_value_documents', 'High-value documents (higher approval level)', ['approve'], 'Settings'),
            // System health and the support bundle (P18).
            new PermissionSet('system', 'System health', ['view', 'export'], 'Settings'),
            // Sensitive data: hidden everywhere unless the user has these.
            new PermissionSet('cost', 'Cost data', ['view'], 'Sensitive data'),
            new PermissionSet('profit', 'Profit data', ['view'], 'Sensitive data'),
            new PermissionSet('salary', 'Salaries', ['view', 'edit'], 'Sensitive data'),
            new PermissionSet('bank_balance', 'Bank and cash balances', ['view'], 'Sensitive data'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Company', 'core.settings.company', 'cog', 'settings.view', 'Settings', 900, 'core.settings.*'),
            new NavItem('Users', 'core.users.index', 'users', 'users.view', 'Settings', 910, 'core.users.*'),
            new NavItem('Roles', 'core.roles.index', 'shield', 'roles.view', 'Settings', 920, 'core.roles.*'),
            new NavItem('Units', 'core.units.index', 'scale', 'units.view', 'Settings', 930),
            new NavItem('Currencies', 'core.currencies.index', 'currency', 'currencies.view', 'Settings', 940),
            new NavItem('Stages', 'core.stages.index', 'arrows', 'stages.view', 'Settings', 950, null, 'production'),
            new NavItem('Modules', 'core.settings.modules', 'squares', 'settings.view', 'Settings', 905),
            new NavItem('Email', 'core.settings.email', 'bell', 'settings.view', 'Settings', 906),
            new NavItem('Security', 'core.settings.security', 'shield', 'settings.view', 'Settings', 907),
            new NavItem('Housekeeping', 'core.settings.housekeeping', 'archive', 'settings.view', 'Settings', 908),
            new NavItem('System health', 'core.system.health', 'shield', 'system.view', 'Settings', 909),
            new NavItem('Setup', 'core.setup', 'clipboard', 'settings.view', 'Settings', 899),
            new NavItem('Lookups', 'core.lookups.index', 'list', 'lookups.view', 'Settings', 960),
            new NavItem('Numbering', 'core.numbering', 'hashtag', 'settings.view', 'Settings', 970),
            new NavItem('Import Data', 'core.imports', 'archive', 'imports.view', 'Settings', 980),
            new NavItem('Labels', 'core.labels', 'tag', 'labels.view', 'Settings', 982),
            new NavItem('Audit Log', 'core.audit-log', 'clock', 'audit_log.view', 'Settings', 990),
        ];
    }
}
