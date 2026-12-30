<?php

use App\Modules\Payroll\Http\BankTransferController;
use App\Modules\Payroll\Http\PrintController;
use App\Modules\Payroll\Livewire\Advances;
use App\Modules\Payroll\Livewire\AttendanceGrid;
use App\Modules\Payroll\Livewire\BankFiles;
use App\Modules\Payroll\Livewire\Devices\Index;
use App\Modules\Payroll\Livewire\Leave;
use App\Modules\Payroll\Livewire\Loans;
use App\Modules\Payroll\Livewire\PaySetup;
use App\Modules\Payroll\Livewire\Policies;
use App\Modules\Payroll\Livewire\Runs;
use App\Modules\Payroll\Livewire\Settlements;
use App\Modules\Payroll\Livewire\Statutory;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('hr')->name('payroll.')->group(function () {
    Route::get('attendance', AttendanceGrid::class)->middleware('can:attendance.view')->name('attendance');

    Route::get('pay-setup', PaySetup\Index::class)->middleware('can:pay_setup.view')->name('pay-setup');
    Route::get('payroll', Runs\Index::class)->middleware('can:payroll.view')->name('runs.index');
    Route::get('payroll/{run}', Runs\Show::class)->middleware('can:payroll.view')->name('runs.show');
    Route::get('payroll/{run}/print', [PrintController::class, 'sheet'])->middleware('can:payroll.print')->name('runs.print');
    Route::get('payroll/{run}/bank-advice', [BankTransferController::class, 'advice'])->middleware('can:payroll.print')->name('runs.bank-advice');
    Route::get('payroll/{run}/cash-sheet', [BankTransferController::class, 'cash'])->middleware('can:payroll.print')->name('runs.cash-sheet');
    Route::get('payroll/{run}/bank-file/{template}', [BankTransferController::class, 'file'])->middleware(['can:payroll.export', 'throttle:exports'])->name('runs.bank-file');
    Route::get('attendance-devices', Index::class)->middleware('can:attendance_devices.view')->name('devices');
    Route::get('attendance-days', App\Modules\Payroll\Livewire\AttendanceDays\Index::class)->middleware('can:attendance_devices.view')->name('attendance-days');
    Route::get('bank-files', BankFiles\Index::class)->middleware('can:bank_file_templates.view')->name('bank-files');
    Route::get('payroll/{run}/slip/{line}', [PrintController::class, 'slip'])->middleware('can:payroll.print')->name('runs.slip');

    Route::get('leave', Leave\Index::class)->middleware('can:leave.view')->name('leave.index');
    Route::get('leave/create', Leave\Form::class)->middleware('can:leave.create')->name('leave.create');
    Route::get('leave/setup', Leave\Setup::class)->middleware('can:leave_types.view')->name('leave.setup');
    Route::get('leave/{request}', Leave\Show::class)->middleware('can:leave.view')->name('leave.show');
    Route::get('leave/{request}/edit', Leave\Form::class)->middleware('can:leave.edit')->name('leave.edit');

    Route::get('settlements', Settlements\Index::class)->middleware('can:final_settlements.view')->name('settlements.index');
    Route::get('settlements/create', Settlements\Form::class)->middleware('can:final_settlements.create')->name('settlements.create');
    Route::get('settlements/{settlement}', Settlements\Show::class)->middleware('can:final_settlements.view')->name('settlements.show');
    Route::get('settlements/{settlement}/edit', Settlements\Form::class)->middleware('can:final_settlements.edit')->name('settlements.edit');
    Route::get('settlements/{settlement}/print', [PrintController::class, 'settlement'])->middleware('can:final_settlements.print')->name('settlements.print');

    Route::get('statutory', Statutory\Index::class)->middleware('can:payroll_statutory.view')->name('statutory');
    Route::get('payroll-policies', Policies\Index::class)->middleware('can:payroll_policies.view')->name('policies');

    Route::get('loans', Loans\Index::class)->middleware('can:loans.view')->name('loans.index');
    Route::get('loans/create', Loans\Form::class)->middleware('can:loans.create')->name('loans.create');
    Route::get('loans/{loan}', Loans\Show::class)->middleware('can:loans.view')->name('loans.show');
    Route::get('loans/{loan}/edit', Loans\Form::class)->middleware('can:loans.edit')->name('loans.edit');

    Route::get('advances', Advances\Index::class)->middleware('can:advances.view')->name('advances.index');
    Route::get('advances/create', Advances\Form::class)->middleware('can:advances.create')->name('advances.create');
    Route::get('advances/{advance}', Advances\Show::class)->middleware('can:advances.view')->name('advances.show');
    Route::get('advances/{advance}/edit', Advances\Form::class)->middleware('can:advances.edit')->name('advances.edit');
});
