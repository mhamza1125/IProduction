<?php

namespace App\Modules\Payroll\Livewire\Runs;

use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Payroll\Models\BankFileTemplate;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\PayrollRun;
use App\Modules\Payroll\Services\BankTransfers;
use App\Modules\Payroll\Services\Payrolls;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Livewire\HandlesDocumentActions;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Show extends Component
{
    use HandlesDocumentActions;

    #[Locked]
    public PayrollRun $run;

    #[Locked]
    public ?int $editing = null;

    public string $allowances = '';

    public string $attendance = '';

    public string $reason = '';

    public function mount(PayrollRun $run): void
    {
        $this->run = $run;
    }

    protected function document(): Model&Document
    {
        return $this->run;
    }

    protected function postDocument(?string $overrideReason): void
    {
        app(Payrolls::class)->post($this->run, $overrideReason);
    }

    #[On('document-updated')]
    public function refreshRun(): void
    {
        $this->run->refresh();
    }

    public function recalculate(Payrolls $payrolls): void
    {
        $this->authorize('payroll.edit');
        try {
            $payrolls->generate($this->run);
        } catch (DocumentException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->run->refresh();
        $this->dispatch('toast', message: __('Recalculated from the latest attendance, wage work, loans, advances and fines.'));
    }

    public function edit(int $lineId): void
    {
        $this->authorize('payroll.edit');
        $line = $this->run->lines()->findOrFail($lineId);
        $this->editing = $line->id;
        $this->allowances = (string) $line->allowances;
        $this->attendance = (string) $line->attendance_deduction;
        $this->reason = (string) $line->deduction_override_reason;
    }

    public function saveLine(Payrolls $payrolls): void
    {
        $this->authorize('payroll.edit');
        $this->validate(['allowances' => ['required', 'numeric', 'min:0'], 'attendance' => ['required', 'numeric', 'min:0']]);
        $line = PayrollLine::query()->where('payroll_run_id', $this->run->id)->findOrFail($this->editing);
        try {
            $payrolls->editLine($line, (string) $this->allowances, (string) $this->attendance, $this->reason);
        } catch (DocumentException $e) {
            $this->addError('attendance', $e->getMessage());

            return;
        }
        $this->reset('editing', 'allowances', 'attendance', 'reason');
        $this->run->refresh();
        $this->dispatch('toast', message: __('Line updated.'));
    }

    public function delete(): void
    {
        $this->authorize('payroll.delete');
        abort_unless($this->run->isDraft(), 403);
        app(DocumentWorkflow::class)->deleteDraft($this->run, fn ($d) => $d->lines()->each(fn ($l) => $l->delete()));
        session()->flash('toast', __('Draft payroll deleted.'));
        $this->redirectRoute('payroll.runs.index', navigate: true);
    }

    /**
     * What the "Pay by bank" card needs (X2): banks with their totals, the cash list, layouts and company bank accounts.
     *
     * @return array{banks: array<string, array{count: int, total: string}>, cash: array{count: int, total: string}, templates: Collection<int, BankFileTemplate>, accounts: Collection<int, MoneyAccount>}
     */
    private function bankPay(): array
    {
        $split = app(BankTransfers::class)->split($this->run);
        $sum = fn (Collection $lines) => ['count' => $lines->count(), 'total' => Decimal::sum($lines->map(fn ($l) => BankTransfers::amountDue($l)))];

        return [
            'banks' => $split['banks']->map($sum)->all(),
            'cash' => $sum($split['cash']),
            'templates' => BankFileTemplate::query()->where('is_active', true)->orderBy('name')->get(),
            'accounts' => MoneyAccount::query()->where('type', MoneyAccount::BANK)->where('is_active', true)->orderBy('name')->get(),
        ];
    }

    public function render(): View
    {
        return view('payroll::livewire.runs.show', [
            'lines' => $this->run->lines()->with(['employee', 'items'])->get()->sortBy('employee.name')->values(),
            'canSee' => $canSee = auth()->user()->can('salary.view'),
            'pay' => $canSee && $this->run->isPosted() ? $this->bankPay() : null,
        ])->title($this->run->number.' · '.$this->run->monthLabel());
    }
}
