<?php

namespace App\Modules\Finance\Models;

use App\Support\Documents\DocumentException;
use App\Support\Models\GuardsUsage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * An account in the chart of accounts.
 *
 * Posting code finds accounts by system_key, never by code or name:
 *   GlAccount::system('accounts_receivable')
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string $type
 * @property int|null $parent_id
 * @property string|null $system_key
 * @property string|null $description
 * @property bool $is_active
 * @property bool $requires_dimension1 lines need a value of dimension 1 (P11)
 * @property bool $requires_dimension2
 * @property string|null $term current | non_current (assets and liabilities)
 * @property bool $is_control lines must name a party (receivables, payables, advances)
 */
class GlAccount extends Model
{
    use GuardsUsage, LogsActivity, SoftDeletes;

    public const TYPES = [
        'asset' => 'Assets',
        'liability' => 'Liabilities',
        'equity' => 'Equity',
        'income' => 'Income',
        'cost' => 'Cost',
        'expense' => 'Expenses',
        'clearing' => 'Clearing',
    ];

    /** System accounts that are control accounts: every line names the party. */
    public const CONTROL_KEYS = [
        'accounts_receivable', 'accounts_payable', 'contractor_payable', 'wages_payable', 'customer_advances',
        'vendor_advances', 'employee_advances', 'employee_loans', 'contractor_advances',
    ];

    /** Debit-normal types: balance = debits − credits. Others are credit-normal. */
    public const DEBIT_NORMAL = ['asset', 'cost', 'expense', 'clearing'];

    protected $fillable = ['code', 'name', 'type', 'term', 'parent_id', 'description', 'is_active', 'requires_dimension1', 'requires_dimension2'];

    /** Balance sheet classification of assets and liabilities. */
    public const TERMS = ['current' => 'Current', 'non_current' => 'Non-current'];

    public function hasTerm(): bool
    {
        return in_array($this->type, ['asset', 'liability', 'clearing'], true);
    }

    protected function casts(): array
    {
        return ['is_control' => 'boolean', 'requires_dimension1' => 'boolean', 'requires_dimension2' => 'boolean', 'is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Assets and liabilities are current unless classified otherwise; other types have no term.
        static::saving(function (GlAccount $account) {
            if (! $account->hasTerm()) {
                $account->term = null;
            } elseif ($account->term === null) {
                $account->term = 'current';
            }
        });

        static::updating(function (GlAccount $account) {
            if ($account->system_key !== null && $account->isDirty(['type', 'system_key'])) {
                throw new DocumentException('System accounts cannot change type.');
            }

            if ($account->system_key !== null && $account->isDirty('is_active') && ! $account->is_active) {
                throw new DocumentException('System accounts cannot be deactivated.');
            }
        });

        static::deleting(function (GlAccount $account) {
            if ($account->system_key !== null) {
                throw new DocumentException('System accounts cannot be deleted.');
            }
        });
    }

    /**
     * Why a line cannot post to this account, or NULL when it can: group accounts take no postings,
     * a cash or bank account's ledger is posted only through that cash or bank account (so the cash
     * book sees it), and control accounts need the party on every line.
     */
    public function postingProblem(bool $viaMoneyAccount, bool $hasParty): ?string
    {
        if ($this->isGroup()) {
            return "{$this->code} {$this->name} is a group account; post to one of the accounts under it.";
        }

        if (! $viaMoneyAccount && ($owner = MoneyAccount::query()->where('gl_account_id', $this->id)->first()) !== null) {
            return "{$this->code} {$this->name} is the ledger of {$owner->name}; choose {$owner->name} as a cash or bank account instead.";
        }

        if ($this->is_control && ! $hasParty) {
            return "{$this->code} {$this->name} is a control account; each line on it needs the customer, vendor, employee or contractor.";
        }

        return null;
    }

    /** Accounts a person can pick for a journal line: active, no accounts under them, not a cash or bank ledger. */
    public function scopePostable(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNotExists(fn ($q) => $q->from('gl_accounts as child')->whereColumn('child.parent_id', 'gl_accounts.id')->whereNull('child.deleted_at'))
            ->whereNotExists(fn ($q) => $q->from('money_accounts')->whereColumn('money_accounts.gl_account_id', 'gl_accounts.id'));
    }

    /** A group account has accounts under it; only accounts with none take postings. */
    public function isGroup(): bool
    {
        return static::query()->where('parent_id', $this->id)->exists();
    }

    public static function system(string $key): self
    {
        return static::query()->where('system_key', $key)->firstOrFail();
    }

    public function isDebitNormal(): bool
    {
        return in_array($this->type, self::DEBIT_NORMAL, true);
    }

    /** @return BelongsTo<GlAccount, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @param Builder<GlAccount> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty();
    }
}
