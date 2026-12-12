<?php

namespace App\Modules\Payroll\Livewire\Settlements;

use App\Modules\Payroll\Models\FinalSettlement;
use App\Modules\Payroll\Services\Settlements;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

class Form extends Component
{
    #[Locked]
    public ?FinalSettlement $settlement = null;

    public ?int $employee_id = null;

    public ?string $exit_date = null;

    public string $exit_reason = 'resignation';

    public string $notice_short_days = '';

    public string $notes = '';

    /** @var list<array{kind?: string, description?: string, amount?: string}> other additions and deductions, as sent by the browser */
    public array $manual = [];

    public function mount(?FinalSettlement $settlement = null): void
    {
        abort_unless(auth()->user()?->can('salary.view'), 403);
        if ($settlement?->exists) {
            abort_unless($settlement->isDraft(), 403, 'Only drafts can be edited.');
            $this->settlement = $settlement;
            $this->employee_id = $settlement->employee_id;
            $this->exit_date = $settlement->exit_date->format('Y-m-d');
            $this->exit_reason = $settlement->exit_reason;
            $this->notes = (string) $settlement->notes;
            foreach ($settlement->lines as $l) {
                if (in_array($l['kind'], ['addition', 'deduction'], true)) {
                    $this->manual[] = ['kind' => $l['kind'], 'description' => $l['description'], 'amount' => ltrim((string) $l['amount'], '-')];
                }
                if ($l['kind'] === 'notice') {
                    preg_match('/short by ([\d.]+) days/', $l['description'], $m);
                    $this->notice_short_days = $m[1] ?? '';
                }
            }

            return;
        }
        $this->exit_date = now()->format('Y-m-d');
    }

    public function addLine(string $kind): void
    {
        $this->manual[] = ['kind' => $kind === 'deduction' ? 'deduction' : 'addition', 'description' => '', 'amount' => ''];
    }

    public function removeLine(int $i): void
    {
        unset($this->manual[$i]);
        $this->manual = array_values($this->manual);
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'employee_id' => ['required', Rule::exists('employees', 'id')],
            'exit_date' => ['required', 'date_format:Y-m-d'],
            'exit_reason' => ['required', Rule::in(array_keys(FinalSettlement::REASONS))],
            'notice_short_days' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'manual' => ['array', 'max:20'],
            'manual.*.kind' => ['required', Rule::in(['addition', 'deduction'])],
            'manual.*.description' => ['required', 'string', 'max:200'],
            'manual.*.amount' => ['required', 'numeric', 'gt:0', 'max:999999999', 'decimal:0,2'],
        ];
    }

    public function save(Settlements $settlements): void
    {
        $this->authorize($this->settlement ? 'final_settlements.edit' : 'final_settlements.create');
        $data = $this->validate($this->rules());
        try {
            $settlement = $settlements->save($this->settlement, $data, $data['manual'] ?? []);
        } catch (DocumentException $e) {
            $this->addError('exit_date', $e->getMessage());

            return;
        }
        session()->flash('toast', "{$settlement->number} saved.");
        $this->redirectRoute('payroll.settlements.show', $settlement, navigate: true);
    }

    public function render(Settlements $settlements): View
    {
        $preview = null;
        $employee = $this->employee_id ? Employee::query()->find($this->employee_id) : null;
        if ($employee && $this->exit_date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->exit_date)) {
            try {
                $preview = $settlements->calculate($employee, Carbon::parse($this->exit_date), is_numeric($this->notice_short_days) ? (string) $this->notice_short_days : '0',
                    array_values(array_map(fn ($m) => ['kind' => (string) ($m['kind'] ?? 'addition'), 'description' => (string) ($m['description'] ?? ''), 'amount' => (string) $m['amount']],
                        array_filter($this->manual, fn ($m) => is_numeric($m['amount'] ?? null)))));
            } catch (Throwable) {
                $preview = null;
            }
        }

        return view('payroll::livewire.settlements.form', [
            'employees' => Employee::query()->orderBy('name')->pluck('name', 'id'),
            'reasons' => FinalSettlement::REASONS,
            'preview' => $preview,
        ])->title($this->settlement ? 'Edit '.$this->settlement->number : 'New final settlement');
    }
}
