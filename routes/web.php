<?php

use App\Http\Controllers\CspReportController;
use App\Http\Controllers\DemoLoginController;
use App\Http\Controllers\LanguageController;
use App\Modules\Reports\Livewire\Dashboard;
use Illuminate\Support\Facades\Route;

// Module routes live in app/Modules/{Name}/routes/web.php.

Route::redirect('/', '/dashboard');

// Demo only: returns 404 unless DEMO_LOGIN=true (config/iproduction.php).
Route::post('demo-login', DemoLoginController::class)
    ->middleware(['guest', 'throttle:10,1'])
    ->name('demo-login');

// Content-Security-Policy violation reports from browsers (P16).
Route::post('csp-report', CspReportController::class)->middleware('throttle:csp-report')->name('csp-report');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', Dashboard::class)->name('dashboard');
    Route::view('profile', 'profile')->name('profile');
    Route::put('profile/language', LanguageController::class)->name('profile.language');
});
