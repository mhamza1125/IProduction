<?php

namespace App\Modules\Finance\Livewire\Cheques;

use App\Modules\Finance\Models\Cheque;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\Cheques;
use App\Support\Documents\DocumentException;
use App\Support\Format;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Cheque register (P25): received and issued cheques, post-dated ones by due
 * date, and deposit / clear / bounce / return / cancel.
 */
#[Title('Cheques')]
class Index extends Component
{
    use WithDataTable, WithExport;

    #[Url(except: '')]
    public string $direction = '';

    #[Url(except: 'open')]
    public string $status = 'open';

    /** deposit | clear | bounce | return | cancel */
    public ?string $action = null;

    #[Locked]
    public ?int $chequeId = null;

    public ?string $action_date = null;

    public ?int $bank_id = null;

    public string $reason = '';

    public string $charges = '';

    protected function sortable(): array
    {
        return ['cheque_date', 'cheque_no', 'amount', 'status'];
    }

    /** @return Builder<Cheque> */
    private function query(): Builder
    {
        return $this->applyDateRange($this->applySearch(Cheque::query()->with(['party', 'receipt', 'payment', 'moneyAccount']), ['cheque_no', 'bank_name'])
            ->when($this->direction !== '', fn ($q) => $q->where('direction', $this->direction))
            ->when($this->status === 'open', fn ($q) => $q->whereIn('status', Cheque::OPEN), fn ($q) => $q->when($this->status !== '', fn ($q2) => $q2->where('status', $this->status))), 'cheque_date');
    }

    protected function exportPermission(): string
    {
        return 'cheques.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('cheque_date');
    }

    protected function exportColumns(): array
    {
        return ['Cheque date' => fn (Cheque $c) => Format::date($c->cheque_date), 'Direction' => 'direction', 'Cheque no.' => 'cheque_no', 'Bank' => 'bank_name',
            'Party' => fn (Cheque $c) => $c->party?->getAttribute('name'), 'Document' => fn (Cheque $c) => $c->receipt->number ?? $c->payment->number ?? null,
            'Amount' => 'amount', 'Currency' => 'currency_code', 'Status' => fn (Cheque $c) => Cheque::STATUSES[$c->status] ?? $c->status,
            'Cleared' => fn (Cheque $c) => Format::date($c->cleared_on), 'Reason' => 'reason'];
    }

    public function start(string $action, int $id): void
    {
        abort_unless(in_array($action, ['deposit', 'clear', 'bounce', 'return', 'cancel'], true), 404);
        $this->authorize('cheques.edit');
        $cheque = Cheque::query()->findOrFail($id);
        $this->resetValidation();
        $this->reset('reason', 'charges', 'bank_id');
        $this->chequeId = $cheque->id;
        $this->action = $action;
        $this->bank_id = $cheque->money_account_id;
        $this->action_date = now()->format('Y-m-d');
    }

    public function confirm(Cheques $cheques): void
    {
        $this->authorize('cheques.edit');
        $cheque = Cheque::query()->findOrFail($this->chequeId);
        $this->validate([
            'action' => ['required', Rule::in(['deposit', 'clear', 'bounce', 'return', 'cancel'])],
            'action_date' => ['required', 'date_format:Y-m-d'],
            'bank_id' => [Rule::requiredIf(in_array($this->action, ['deposit'], true) || ($this->action === 'clear' && $cheque->direction === Cheque::RECEIVED && $cheque->money_account_id === null)), 'nullable', Rule::exists('money_accounts', 'id')],
            'reason' => [Rule::requiredIf(in_array($this->action, ['bounce', 'return', 'cancel'], true)), 'nullable', 'string', 'max:255'],
            'charges' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'decimal:0,2'],
        ]);
        $date = Carbon::parse($this->action_date);
        $bank = $this->bank_id ? MoneyAccount::query()->find($this->bank_id) : null;
        try {
            match ($this->action) {
                'deposit' => $cheques->deposit($cheque, $bank ?? throw new DocumentException('Choose the bank.'), $date),
                'clear' => $cheques->clear($cheque, $date, $bank),
                'bounce' => $cheques->bounce($cheque, $date, $this->reason, $this->charges !== '' ? $this->charges : null, $bank),
                'return' => $cheques->returnToCustomer($cheque, $date, $this->reason),
                'cancel' => $cheques->cancel($cheque, $date, $this->reason),
                default => null,
            };
        } catch (DocumentException $e) {
            $this->addError('action_date', $e->getMessage());

            return;
        }
        $this->action = null;
        $this->dispatch('toast', message: __('Cheque :no updated.', ['no' => $cheque->cheque_no]));
    }

    public function cancelAction(): void
    {
        $this->action = null;
    }

    public function render(Cheques $cheques): View
    {
        $cheque = $this->chequeId ? Cheque::query()->with('party')->find($this->chequeId) : null;

        return view('finance::livewire.cheques.index', [
            'cheques' => $this->applySorting($this->query(), 'cheque_date', 'asc')->orderBy('id')->paginate($this->perPage),
            'dueThisWeek' => $cheques->dueQuery(now()->startOfDay(), now()->addDays(7))->get()->groupBy('direction'),
            'overdue' => Cheque::query()->whereIn('status', Cheque::OPEN)->whereDate('cheque_date', '<', now()->toDateString())->count(),
            'statuses' => ['open' => __('Not cleared yet')] + Cheque::STATUSES,
            'current' => $cheque,
            'banks' => $cheque ? MoneyAccount::query()->selectable()->where('currency_code', $cheque->currency_code)->orderBy('name')->pluck('name', 'id') : collect(),
        ]);
    }
}
