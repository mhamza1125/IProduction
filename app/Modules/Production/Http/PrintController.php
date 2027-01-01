<?php

namespace App\Modules\Production\Http;

use App\Modules\People\Models\Contractor;
use App\Modules\Production\Models\ContractorJob;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\PtcTransaction;
use App\Modules\Production\Models\WageWork;
use App\Modules\Production\Services\ContractorJobs;
use App\Modules\Production\Services\PtcCosting;
use App\Support\Dates;
use App\Support\Decimal;
use App\Support\Printing\Printer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class PrintController
{
    public function ptc(Request $request, Ptc $ptc, Printer $printer, PtcCosting $costing): Response
    {
        abort_if($ptc->isDraft(), 403, 'Approve the PTC before printing its card.');
        $ptc->load(['variant.item.stockUnit', 'orderLine.order.customer', 'route', 'responsible', 'outputLot', 'parent']);

        return $printer->respond($request, 'production::print.ptc', [
            'ptc' => $ptc,
            'stages' => $ptc->stages()->get(),
            'materials' => $ptc->materials()->with('variant.item')->get(),
            'transactions' => $ptc->transactions()->with(['ptcStage', 'employee', 'contractor', 'variant.item'])->get(),
            'reconciliation' => $costing->reconciliation($ptc),
        ], $ptc->number);
    }

    /**
     * Slip for one PTC transaction. A Stage Issue slip goes with the pieces to the worker, who returns
     * it with the good and rejected counts filled in; the others record what moved (material issued,
     * pieces received or rejected, released to store...) for signing.
     */
    public function slip(Request $request, Ptc $ptc, PtcTransaction $transaction, Printer $printer): Response
    {
        abort_unless($transaction->ptc_id === $ptc->id, 404);
        $transaction->load(['ptcStage.stage', 'employee', 'contractor', 'variant.item.stockUnit', 'lot', 'creator']);
        $ptc->load(['orderLine.order.customer']);

        return $printer->respond($request, 'production::print.slip', ['ptc' => $ptc, 't' => $transaction,
            'next' => $ptc->stages()->with('stage')->where('sequence', '>', $transaction->ptcStage->sequence ?? 0)->orderBy('sequence')->first()],
            $ptc->number.' '.$transaction->label());
    }

    /**
     * Contractor pay sheet: the approved piece work owed to one contractor between two dates, employee by
     * employee (their team) plus the contractor's own work, with rate, commission and amount. One sheet,
     * signed by the contractor as the receiver of the whole amount.
     */
    public function paySheet(Request $request, Contractor $contractor, Printer $printer): Response
    {
        abort_unless($request->user()?->can('salary.view'), 403, 'The pay sheet shows rates and amounts: it needs the salary.view permission.');
        $from = Dates::isYmd((string) $request->query('from')) ? (string) $request->query('from') : now()->startOfMonth()->toDateString();
        $to = Dates::isYmd((string) $request->query('to')) ? (string) $request->query('to') : now()->toDateString();
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $rows = WageWork::query()->with(['employee', 'contractor', 'ptc.variant.item', 'stage'])
            ->where('status', 'approved')->whereBetween('work_date', [$from, $to])
            ->where(fn ($q) => $q->where('paid_to_contractor_id', $contractor->id)
                ->orWhere(fn ($own) => $own->where('contractor_id', $contractor->id)->whereNull('paid_to_contractor_id')))
            ->orderBy('work_date')->orderBy('id')->get();

        $groups = $rows->groupBy(fn (WageWork $w) => $w->employee_id ? 'e'.$w->employee_id : 'own')
            ->map(fn ($items) => [
                'name' => $items->first()->employee->name ?? $contractor->name.' ('.__('own work').')',
                'code' => $items->first()->employee?->code,
                'rows' => $items,
                'pieces' => Decimal::sum($items->map(fn (WageWork $w) => Decimal::add((string) $w->quantity, (string) $w->paid_rejected_qty, 4))->all(), Decimal::QUANTITY),
                'amount' => Decimal::sum($items->pluck('amount')->map(fn ($a) => (string) $a)->all()),
            ])->sortBy(fn ($g) => $g['code'] === null ? 'zzz' : $g['name'])->values();

        return $printer->respond($request, 'production::print.pay-sheet', [
            'contractor' => $contractor, 'from' => $from, 'to' => $to, 'groups' => $groups,
            'total' => Decimal::sum($groups->pluck('amount')->all()),
            'pending' => WageWork::query()->where('status', 'pending')->whereBetween('work_date', [$from, $to])
                ->where(fn ($q) => $q->where('paid_to_contractor_id', $contractor->id)->orWhere('contractor_id', $contractor->id))->count(),
        ], __('Pay sheet').' '.$contractor->name);
    }

    public function job(Request $request, ContractorJob $job, Printer $printer, ContractorJobs $jobs): Response
    {
        abort_if($job->isDraft(), 403, 'Approve the job before printing it.');
        $job->load(['contractor', 'lines.variant.item.stockUnit', 'lines.stage', 'materials.variant.item', 'orderLine.order']);

        return $printer->respond($request, 'production::print.job', ['job' => $job, 'reconciliation' => $jobs->reconciliation($job)], $job->number);
    }
}
