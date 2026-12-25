<?php

namespace App\Modules\Finance\Livewire\Journals;

use App\Modules\Finance\Models\Journal;
use App\Support\Livewire\WithDataTable;
use App\Support\Livewire\WithExport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The voucher register: every cash and bank payment, receipt, contra and journal voucher,
 * newest first. "All journals" adds the automatic postings (invoices, stock, depreciation).
 */
#[Title('Vouchers')]
class Index extends Component
{
    use WithDataTable, WithExport;

    /** '' = vouchers only, 'all' = every journal, else one voucher type (CPV, BPV…). */
    #[Url(except: '')]
    public string $voucherType = '';

    protected function sortable(): array
    {
        return ['journal_date', 'number', 'voucher_number'];
    }

    public function updatedVoucherType(): void
    {
        $this->resetPage();
    }

    /** @return Builder<Journal> */
    private function query(): Builder
    {
        $type = array_key_exists($this->voucherType, Journal::VOUCHER_TYPES) ? $this->voucherType : null;

        return $this->applyDateRange($this->applySearch(Journal::query()->with('source')->withSum('lines', 'debit')
            ->when($type !== null, fn ($q) => $q->where('voucher_type', $type))
            ->when($type === null && $this->voucherType !== 'all', fn ($q) => $q->whereNotNull('voucher_number')),
            ['number', 'voucher_number', 'description']), 'journal_date');
    }

    protected function exportPermission(): string
    {
        return 'journals.export';
    }

    protected function exportQuery(): Builder
    {
        return $this->query()->orderBy('journal_date')->orderBy('id');
    }

    protected function exportColumns(): array
    {
        return [
            'Date' => fn (Journal $j) => $j->journal_date->format('Y-m-d'),
            'Voucher' => 'voucher_number',
            'Type' => fn (Journal $j) => $j->voucher_type ? $j->voucherLabel() : 'Journal',
            'Journal' => 'number',
            'Description' => 'description',
            'Currency' => 'currency_code',
            'Amount' => fn (Journal $j) => (string) $j->lines_sum_debit,
        ];
    }

    public function render(): View
    {
        return view('finance::livewire.journals.index', [
            'journals' => $this->applySorting($this->query(), 'journal_date', 'desc')->orderByDesc('id')->paginate($this->perPage),
            'types' => Journal::VOUCHER_TYPES,
        ]);
    }
}
