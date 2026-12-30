<?php

namespace App\Modules\Finance\Livewire\BankReconciliation;

use App\Modules\Finance\Models\BankReconciliation;
use App\Modules\Finance\Models\BankStatementLine;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Services\BankReconciliations;
use App\Support\Dates;
use App\Support\Documents\DocumentException;
use App\Support\Security\Throttle;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Bank reconciliation for one bank account: statement import, matching and
 * the reconciliation statement (P9).
 */
#[Title('Bank reconciliation')]
class Index extends Component
{
    use WithFileUploads;

    #[Url(as: 'account')]
    public ?int $accountId = null;

    /** @var array<string, string> field => heading */
    public array $columns = [];

    public string $date_format = 'd/m/Y';

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var list<int|string> */
    public array $pickStatement = [];

    /** @var list<int|string> */
    public array $pickBook = [];

    public ?int $entryLineId = null;

    public ?int $entry_account_id = null;

    public string $entry_memo = '';

    public string $as_of = '';

    public string $statement_balance = '';

    public string $reason = '';

    public function mount(): void
    {
        $this->as_of = now()->format('Y-m-d');
        $this->accountId ??= MoneyAccount::query()->where('type', MoneyAccount::BANK)->where('is_active', true)->orderBy('name')->value('id');
        $this->loadMapping();
    }

    public function updatedAccountId(): void
    {
        $this->reset('pickStatement', 'pickBook', 'entryLineId', 'statement_balance');
        $this->loadMapping();
    }

    private function account(): MoneyAccount
    {
        return MoneyAccount::query()->whereKey($this->accountId)->firstOrFail();
    }

    private function loadMapping(): void
    {
        $map = $this->accountId ? app(BankReconciliations::class)->mapping($this->account()) : null;
        $this->columns = array_map('strval', $map['columns'] ?? []);
        $this->date_format = $map['date_format'] ?? 'd/m/Y';
    }

    public function saveMapping(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.edit');
        $this->validate(['columns.*' => ['nullable', 'string', 'max:60'], 'date_format' => ['required', Rule::in(['d/m/Y', 'd-m-Y', 'd.m.Y', 'm/d/Y', 'Y-m-d', 'd/m/y', 'd-M-Y', 'd M Y'])]]);
        $this->attempt(fn () => $service->saveMapping($this->account(), $this->columns, $this->date_format), __('Statement columns saved.'), 'columns');
    }

    public function importFile(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.create');
        Throttle::hit('imports', static::class);
        $this->validate(['file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:5120']]);
        $this->attempt(function () use ($service) {
            $statement = $service->import($this->account(), $this->file->getRealPath(), $this->file->getClientOriginalName());
            $this->reset('file');

            return __(':n statement lines imported.', ['n' => $statement->lines()->count()]);
        }, null, 'file');
    }

    public function autoMatch(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.edit');
        $n = $service->autoMatch($this->account());
        $this->dispatch('toast', message: __(':n lines matched.', ['n' => $n]));
    }

    public function matchSelected(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.edit');
        $this->attempt(function () use ($service) {
            $service->match($this->account(), array_map('intval', $this->pickStatement), array_map('intval', $this->pickBook));
            $this->reset('pickStatement', 'pickBook');
        }, __('Matched.'), 'pickStatement');
    }

    public function unmatch(string $group, BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.edit');
        $this->attempt(fn () => $service->unmatch($group), __('Match removed.'));
    }

    public function startEntry(int $lineId): void
    {
        $this->entryLineId = $lineId;
        $this->reset('entry_account_id', 'entry_memo');
    }

    public function createEntry(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.edit');
        $this->validate(['entry_account_id' => ['required', Rule::exists('gl_accounts', 'id')->where('is_active', true)->whereIn('type', ['expense', 'income', 'cost'])], 'entry_memo' => ['nullable', 'string', 'max:255']],
            [], ['entry_account_id' => 'account']);
        $line = BankStatementLine::query()->where('money_account_id', $this->accountId)->findOrFail($this->entryLineId);
        $this->attempt(function () use ($service, $line) {
            $service->createEntry($line, GlAccount::query()->findOrFail($this->entry_account_id), $this->entry_memo ?: null);
            $this->reset('entryLineId', 'entry_account_id', 'entry_memo');
        }, __('Entry created and matched.'), 'entry_account_id');
    }

    public function finalize(BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.post');
        $this->validate(['as_of' => ['required', 'date_format:Y-m-d'], 'statement_balance' => ['nullable', 'numeric']]);
        $this->attempt(fn () => $service->finalize($this->account(), Carbon::parse($this->as_of), $this->statement_balance === '' ? null : (string) $this->statement_balance), __('Reconciliation finalized.'), 'as_of');
    }

    public function unreconcile(int $id, BankReconciliations $service): void
    {
        $this->authorize('bank_reconciliations.override');
        $this->validate(['reason' => ['required', 'string', 'max:500']]);
        $this->attempt(fn () => $service->unreconcile(BankReconciliation::query()->where('money_account_id', $this->accountId)->findOrFail($id), $this->reason), __('Reconciliation reopened.'), 'reason');
    }

    private function attempt(callable $action, ?string $message, ?string $errorField = null): void
    {
        try {
            $result = $action();
        } catch (DocumentException $e) {
            $errorField ? $this->addError($errorField, $e->getMessage()) : $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', message: is_string($result) ? $result : (string) $message);
    }

    public function render(BankReconciliations $service): View
    {
        $account = $this->accountId ? MoneyAccount::query()->find($this->accountId) : null;
        $date = Dates::isYmd($this->as_of) ? Carbon::parse($this->as_of) : now();

        return view('finance::livewire.bank-reconciliation.index', [
            'accounts' => MoneyAccount::query()->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($a) => [$a->id => $a->name.' ('.$a->currency_code.')']),
            'account' => $account,
            'statementLines' => $account ? $service->openStatementLines($account) : collect(),
            'bookLines' => $account ? $service->openBookLines($account) : collect(),
            'matches' => $account ? DB::table('bank_matches as m')->leftJoin('bank_statement_lines as s', 's.id', '=', 'm.bank_statement_line_id')->leftJoin('journal_lines as j', 'j.id', '=', 'm.journal_line_id')
                ->where(fn ($q) => $q->where('s.money_account_id', $account->id)->orWhere('j.money_account_id', $account->id))
                ->orderByDesc('m.id')->limit(300)->get(['m.group', 's.line_date as s_date', 's.description', 's.amount', 'j.line_date as j_date', 'j.debit', 'j.credit', 'j.memo'])->groupBy('group') : collect(),
            'figures' => $account ? $service->statement($account, $date, $this->statement_balance === '' || ! is_numeric($this->statement_balance) ? null : (string) $this->statement_balance) : null,
            'reconciliations' => $account ? BankReconciliation::query()->where('money_account_id', $account->id)->orderByDesc('reconciliation_date')->limit(12)->get() : collect(),
            'heads' => GlAccount::query()->postable()->whereIn('type', ['expense', 'income', 'cost'])->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->code} {$a->name}"]),
            'fields' => BankReconciliations::FIELDS,
        ]);
    }
}
