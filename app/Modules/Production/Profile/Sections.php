<?php

namespace App\Modules\Production\Profile;

use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Models\ContractorJob;
use App\Modules\Production\Models\WageWork;
use App\Support\Format;
use App\Support\Profiles\ProfileRows;
use App\Support\Profiles\ProfileSection;
use App\Support\Profiles\ProfileSections;
use Illuminate\Database\Eloquent\Model;

/** Piece work (employees and contractors) and contractor jobs on profiles. Piece rates need salary access. */
final class Sections
{
    public static function register(): void
    {
        ProfileSections::register(new ProfileSection('production.piece_work', 'Piece work', [Employee::class, Contractor::class], 'wage_work.view',
            fn (Model $p) => WageWork::query()->with(['stage'])->where($p instanceof Employee ? 'employee_id' : 'contractor_id', $p->getKey()), 'work_date',
            fn (Model $w) => ['title' => (string) ($w->getAttribute('stage')?->getAttribute('name') ?? $w->getAttribute('description') ?? __('Piece work')),
                'detail' => __(':qty pieces', ['qty' => Format::qty((string) $w->getAttribute('quantity'))]).((float) $w->getAttribute('rejected_qty') > 0 ? ' · '.__(':qty rejected', ['qty' => Format::qty((string) $w->getAttribute('rejected_qty'))]) : ''),
                'status' => (string) $w->getAttribute('status'), 'amount' => Format::money((string) $w->getAttribute('amount')), 'url' => route('production.wage-work')],
            'amount', null, 'salary.view', ['rejected', 'cancelled'], 60));
        ProfileSections::register(new ProfileSection('production.jobs', 'Contractor jobs', [Contractor::class], 'contractor_jobs.view',
            fn (Model $c) => ContractorJob::query()->where('contractor_id', $c->getKey()), 'job_date',
            fn (Model $j) => ProfileRows::document($j), order: 61));
    }
}
