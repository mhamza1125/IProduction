<?php

use App\Modules\Core\Http\AttachmentController;
use App\Modules\Core\Http\ImportTemplateController;
use App\Modules\Core\Http\LabelController;
use App\Modules\Core\Http\PrintTemplateController;
use App\Modules\Core\Http\SupportBundleController;
use App\Modules\Core\Livewire\AuditLog;
use App\Modules\Core\Livewire\Currencies;
use App\Modules\Core\Livewire\Imports;
use App\Modules\Core\Livewire\Inbox;
use App\Modules\Core\Livewire\Labels;
use App\Modules\Core\Livewire\Lookups;
use App\Modules\Core\Livewire\Mobile\Approval;
use App\Modules\Core\Livewire\Mobile\Approvals;
use App\Modules\Core\Livewire\Mobile\Home;
use App\Modules\Core\Livewire\Roles;
use App\Modules\Core\Livewire\Settings;
use App\Modules\Core\Livewire\Setup;
use App\Modules\Core\Livewire\Stages;
use App\Modules\Core\Livewire\Units;
use App\Modules\Core\Livewire\Users;
use Illuminate\Support\Facades\Route;

// Phone area (Y3): owner dashboard and approvals.
Route::middleware(['auth', 'can:mobile.view'])->prefix('m')->name('mobile.')->group(function () {
    Route::get('/', Home::class)->name('home');
    Route::get('approvals', Approvals::class)->name('approvals');
    Route::get('approvals/{type}/{id}', Approval::class)->whereNumber('id')->name('approval');
});

Route::middleware('auth')->name('core.')->group(function () {
    Route::get('attachments/{attachment}', AttachmentController::class)->name('attachments.download');
    // Everyone signed in has an inbox; it lists only what they may approve.
    Route::get('inbox', Inbox\Index::class)->name('inbox');
    Route::get('setup', Setup\Wizard::class)->middleware('can:settings.view')->name('setup');

    Route::prefix('settings')->group(function () {
        Route::get('users', Users\Index::class)->middleware('can:users.view')->name('users.index');
        Route::get('users/create', Users\Form::class)->middleware('can:users.create')->name('users.create');
        Route::get('users/{user}/edit', Users\Form::class)->middleware('can:users.edit')->name('users.edit');

        Route::get('roles', Roles\Index::class)->middleware('can:roles.view')->name('roles.index');
        Route::get('roles/create', Roles\Form::class)->middleware('can:roles.create')->name('roles.create');
        Route::get('roles/{role}/edit', Roles\Form::class)->middleware('can:roles.edit')->name('roles.edit');

        Route::get('currencies', Currencies\Index::class)->middleware('can:currencies.view')->name('currencies.index');

        Route::get('company', Settings\Company::class)->middleware('can:settings.view')->name('settings.company');
        Route::get('approvals', Settings\Approvals::class)->middleware('can:settings.view')->name('settings.approvals');
        Route::get('custom-fields', Settings\CustomFields::class)->middleware('can:custom_fields.view')->name('settings.custom-fields');
        Route::get('print-templates', Settings\PrintTemplates::class)->middleware('can:print_templates.view')->name('settings.print-templates');
        Route::get('print-templates/preview', [PrintTemplateController::class, 'preview'])->middleware('can:print_templates.view')->name('print-templates.preview');
        Route::get('print-templates/{template}/export', [PrintTemplateController::class, 'export'])->middleware('can:print_templates.view')->name('print-templates.export');
        Route::get('period-lock', Settings\PeriodLock::class)->middleware('can:settings.view')->name('settings.period-lock');
        Route::get('payroll', Settings\Payroll::class)->middleware(['module:payroll', 'can:settings.view'])->name('settings.payroll');
        Route::get('system', Settings\SystemHealth::class)->middleware('can:system.view')->name('system.health');
        Route::get('system/support-bundle', SupportBundleController::class)->middleware(['can:system.export', 'throttle:exports'])->name('system.support-bundle');
        Route::get('housekeeping', Settings\Housekeeping::class)->middleware('can:settings.view')->name('settings.housekeeping');
        Route::get('security', Settings\Security::class)->middleware('can:settings.view')->name('settings.security');
        Route::get('email', Settings\Email::class)->middleware('can:settings.view')->name('settings.email');
        Route::get('modules', Settings\Modules::class)->middleware('can:settings.view')->name('settings.modules');
        Route::get('about', Settings\About::class)->middleware('can:settings.view')->name('settings.about');
        Route::get('units', Units\Index::class)->middleware('can:units.view')->name('units.index');
        Route::get('stages', Stages\Index::class)->middleware(['module:production', 'can:stages.view'])->name('stages.index');
        Route::get('lookups', Lookups\Index::class)->middleware('can:lookups.view')->name('lookups.index');
        Route::get('numbering', Settings\Numbering::class)->middleware('can:settings.view')->name('numbering');

        Route::get('labels', Labels\Index::class)->middleware('can:labels.view')->name('labels');
        Route::get('labels/print', LabelController::class)->middleware('can:labels.print')->name('labels.print');
        Route::get('import', Imports\Index::class)->middleware('can:imports.view')->name('imports');
        Route::get('import/{type}/template.{format}', [ImportTemplateController::class, '__invoke'])->middleware('can:imports.view')->whereIn('format', ['csv', 'xlsx'])->name('imports.template');
        Route::get('audit-log', AuditLog::class)->middleware('can:audit_log.view')->name('audit-log');
    });
});
