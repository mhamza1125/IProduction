<?php

namespace App\Modules\Purchasing\Livewire\Inspections;

use App\Modules\Core\Models\Lookup;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Services\QualityInspections;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** One inspection: record the result, with photos and reports as attachments (X5). */
class Show extends Component
{
    #[Locked]
    public QualityInspection $inspection;

    public string $inspected_on = '';

    public string $sample_size = '';

    public string $accepted_qty = '';

    public string $rejected_qty = '0';

    /** @var list<int|string> */
    public array $reasons = [];

    public string $remarks = '';

    public bool $create_return = true;

    public function mount(QualityInspection $inspection): void
    {
        $this->inspection = $inspection;
        $this->inspected_on = now()->format('Y-m-d');
        $this->accepted_qty = Decimal::round($inspection->quantity, 4);
    }

    public function record(QualityInspections $inspections): void
    {
        $this->authorize('quality_inspections.create');
        $data = $this->validate([
            'inspected_on' => ['required', 'date_format:Y-m-d'],
            'sample_size' => ['nullable', 'numeric', 'gt:0', 'max:99999999999999', 'decimal:0,4'],
            'accepted_qty' => ['required', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'rejected_qty' => ['required', 'numeric', 'min:0', 'max:99999999999999', 'decimal:0,4'],
            'reasons' => ['array'],
            'reasons.*' => ['integer'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'create_return' => ['boolean'],
        ]);
        if ($data['create_return'] && Decimal::compare((string) $data['rejected_qty'], '0') > 0) {
            $this->authorize('purchase_returns.create');
        }
        try {
            $inspections->record($this->inspection, [
                'inspected_on' => $data['inspected_on'], 'sample_size' => $data['sample_size'], 'accepted_qty' => $data['accepted_qty'],
                'rejected_qty' => $data['rejected_qty'], 'rejection_reasons' => $data['reasons'], 'remarks' => $data['remarks'], 'return' => $data['create_return'],
            ]);
        } catch (DocumentException $e) {
            $this->addError('accepted_qty', $e->getMessage());

            return;
        }
        $this->inspection->refresh();
        $this->dispatch('toast', message: __('Inspection recorded.'));
    }

    public function render(): View
    {
        $i = $this->inspection->loadMissing(['receipt', 'vendor', 'variant.item', 'location', 'targetLocation', 'inspector', 'purchaseReturn']);

        return view('purchasing::livewire.inspections.show', [
            'reasonOptions' => Lookup::query()->where('type', 'rejection_reason')->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'reasonNames' => Lookup::query()->whereIn('id', $i->rejection_reasons ?? [])->pluck('name')->all(),
        ])->title(__('Inspection of :sku', ['sku' => $i->variant->sku]));
    }
}
