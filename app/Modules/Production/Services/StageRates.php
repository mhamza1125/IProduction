<?php

namespace App\Modules\Production\Services;

use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\PtcStage;
use App\Modules\Production\Models\WorkerRate;
use Carbon\CarbonInterface;

/**
 * The piece rate to pay a worker for accepted pieces at a PTC stage, in order:
 *   1. the worker's own rate for this stage and this item,
 *   2. the worker's own rate for this stage (any item),
 *   3. the stage's standard rate copied onto the PTC from the route
 *      (wage rate for employees, contractor rate plus commission for contractors,
 *      maker rate for makers).
 * Contractors are paid labour plus a commission per piece, both part of the product's cost;
 * makers are paid their rate alone (no commission).
 * Within 1 and 2 the newest active rate effective on the work date wins.
 * Null means the work is not paid by piece (no standard rate and no individual rate).
 */
class StageRates
{
    /** @return array{rate: string|null, commission: string|null, source: string} source: individual | standard | none */
    public function resolve(Worker $worker, Ptc $ptc, PtcStage $stage, CarbonInterface $date): array
    {
        $itemId = ItemVariant::withTrashed()->whereKey($ptc->item_variant_id)->value('item_id');

        $individual = WorkerRate::query()
            ->where('is_active', true)
            ->where('worker_type', $worker->type())
            ->where($worker->isContractor() ? 'contractor_id' : 'employee_id', $worker->model->id)
            ->where('stage_id', $stage->stage_id)
            ->whereDate('effective_from', '<=', $date->toDateString())
            ->where(fn ($q) => $q->whereNull('item_id')->when($itemId, fn ($q) => $q->orWhere('item_id', $itemId)))
            ->orderByRaw('item_id IS NULL')   // an item-specific rate beats an any-item rate
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        $maker = $worker->isMaker();
        if ($individual !== null) {
            $commission = $maker || $individual->commission === null ? null : (string) $individual->commission;

            return ['rate' => (string) $individual->rate, 'commission' => $commission, 'source' => 'individual'];
        }

        [$standard, $commission] = match (true) {
            $maker => [$stage->maker_rate, null],
            $worker->isContractor() => [$stage->contractor_rate, $stage->contractor_commission],
            default => [$stage->wage_rate, null],
        };

        return $standard === null
            ? ['rate' => null, 'commission' => null, 'source' => 'none']
            : ['rate' => (string) $standard, 'commission' => $commission === null ? null : (string) $commission, 'source' => 'standard'];
    }
}
