<?php

namespace App\Modules\Payroll\Livewire\BankFiles;

use App\Modules\Payroll\Models\BankFileTemplate;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Salary transfer file layouts per bank (X2): columns, headers and formats, no code. */
#[Title('Bank file layouts')]
class Index extends Component
{
    public bool $showForm = false;

    #[Locked]
    public ?int $templateId = null;

    /** @var array<string, mixed> */
    public array $template = [];

    /** @var list<array{field?: string, header?: string, value?: string|null}> */
    public array $columns = [];

    /** @return array<string, mixed> */
    private function blank(): array
    {
        return ['name' => '', 'bank_match' => '', 'format' => 'csv', 'delimiter' => ',', 'include_header' => true, 'date_format' => 'd/m/Y',
            'amount_decimals' => 2, 'decimal_mark' => '.', 'narration' => 'Salary {month}', 'is_active' => true];
    }

    public function create(): void
    {
        $this->resetValidation();
        $this->templateId = null;
        $this->template = $this->blank();
        $this->columns = [['field' => 'account_title', 'header' => 'Beneficiary'], ['field' => 'account_or_iban', 'header' => 'Account'], ['field' => 'amount', 'header' => 'Amount'], ['field' => 'narration', 'header' => 'Narration']];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $t = BankFileTemplate::query()->findOrFail($id);
        $this->resetValidation();
        $this->templateId = $t->id;
        $this->template = $t->only(array_keys($this->blank()));
        $this->template['bank_match'] = (string) $t->bank_match;
        $this->template['narration'] = (string) $t->narration;
        $this->columns = array_map(fn ($c) => ['field' => $c['field'], 'header' => $c['header'], 'value' => $c['value'] ?? ''], $t->columns);
        $this->showForm = true;
    }

    public function addColumn(): void
    {
        $this->columns[] = ['field' => 'employee_name', 'header' => '', 'value' => ''];
    }

    public function removeColumn(int $i): void
    {
        unset($this->columns[$i]);
        $this->columns = array_values($this->columns);
    }

    public function moveColumn(int $i, int $by): void
    {
        $j = $i + $by;
        if (isset($this->columns[$i], $this->columns[$j])) {
            [$this->columns[$i], $this->columns[$j]] = [$this->columns[$j], $this->columns[$i]];
        }
    }

    public function save(): void
    {
        $this->authorize($this->templateId ? 'bank_file_templates.edit' : 'bank_file_templates.create');
        $data = $this->validate([
            'template.name' => ['required', 'string', 'max:100'],
            'template.bank_match' => ['nullable', 'string', 'max:100'],
            'template.format' => ['required', Rule::in(['csv', 'xlsx'])],
            'template.delimiter' => ['required', Rule::in(array_keys(BankFileTemplate::DELIMITERS))],
            'template.include_header' => ['boolean'],
            'template.date_format' => ['required', Rule::in(array_keys(BankFileTemplate::DATE_FORMATS))],
            'template.amount_decimals' => ['required', Rule::in([0, 2, '0', '2'])],
            'template.decimal_mark' => ['required', Rule::in(['.', ','])],
            'template.narration' => ['nullable', 'string', 'max:140'],
            'template.is_active' => ['boolean'],
            'columns' => ['required', 'array', 'min:1', 'max:30'],
            'columns.*.field' => ['required', Rule::in(array_keys(BankFileTemplate::FIELDS))],
            'columns.*.header' => ['nullable', 'string', 'max:60'],
            'columns.*.value' => ['nullable', 'string', 'max:100'],
        ], [], ['columns' => 'columns']);
        $values = $data['template'];
        $values['bank_match'] = trim((string) $values['bank_match']) ?: null;
        $values['narration'] = trim((string) $values['narration']) ?: null;
        $values['amount_decimals'] = (int) $values['amount_decimals'];
        $values['columns'] = array_map(fn ($c) => ['field' => $c['field'], 'header' => trim((string) ($c['header'] ?? '')) ?: BankFileTemplate::FIELDS[$c['field']],
            'value' => $c['field'] === 'fixed' ? (string) ($c['value'] ?? '') : null], $data['columns']);
        ($this->templateId ? BankFileTemplate::query()->findOrFail($this->templateId) : new BankFileTemplate)->fill($values)->save();
        $this->showForm = false;
        $this->dispatch('toast', message: __('Layout saved.'));
    }

    public function delete(int $id): void
    {
        $this->authorize('bank_file_templates.delete');
        BankFileTemplate::query()->findOrFail($id)->delete();
        $this->dispatch('toast', message: __('Layout deleted.'));
    }

    public function render(): View
    {
        return view('payroll::livewire.bank-files.index', ['templates' => BankFileTemplate::query()->orderBy('name')->get()]);
    }
}
