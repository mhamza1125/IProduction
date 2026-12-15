<?php

namespace App\Modules\People\Profile;

use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Support\Format;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Pay rate changes on employee profiles (salary access). */
final class Sections
{
    public static function register(): void
    {
        ProfileSections::register(new ProfileSection('people.pay_rates', 'Pay rate changes', [Employee::class], 'salary.view',
            fn (Model $e) => SalaryRevision::query()->where('employee_id', $e->getKey()), 'effective_from',
            fn (Model $r) => ['title' => $r->getAttribute('basis') === SalaryRevision::DAILY ? (string) __('Daily rate') : (string) __('Monthly salary'),
                'detail' => $r->getAttribute('reason') ? (string) $r->getAttribute('reason') : null, 'amount' => Format::money((string) $r->getAttribute('amount'))], order: 49));
    }
}
