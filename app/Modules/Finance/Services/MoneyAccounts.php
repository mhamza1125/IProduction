<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Illuminate\Support\Facades\DB;

class MoneyAccounts
{
    public function __construct(private readonly Ledgers $ledgers) {}

    /**
     * Creates a bank account with its own GL account under Banks (base currency) or
     * Foreign Currency Accounts (other currencies).
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create(array $attributes): MoneyAccount
    {
        return DB::transaction(function () use ($attributes) {
            $parent = GlAccount::system(($attributes['currency_code'] ?? base_currency()) === base_currency() ? ($attributes['type'] === MoneyAccount::CASH ? 'cash' : 'banks') : 'foreign_currency_accounts');
            // Lock the parent so two accounts created at once cannot both take the same child code.
            GlAccount::query()->whereKey($parent->id)->lockForUpdate()->first();

            $gl = GlAccount::query()->create([
                'code' => $this->nextChildCode($parent),
                'name' => $attributes['name'],
                'type' => 'asset',
                'parent_id' => $parent->id,
            ]);

            return MoneyAccount::query()->create($attributes + ['gl_account_id' => $gl->id]);
        });
    }

    /**
     * Throws when paying $amount would take the account below zero, unless overdraft is allowed.
     */
    public function assertCanPay(MoneyAccount $account, string $amount): void
    {
        if ($account->allow_overdraft) {
            return;
        }

        // Serialise payments from the same account.
        MoneyAccount::query()->whereKey($account->id)->lockForUpdate()->first();

        $balance = $this->ledgers->moneyBalance($account);

        if (Decimal::compare($amount, $balance) > 0) {
            throw new DocumentException("{$account->name} has {$account->currency_code} {$balance}; cannot pay {$amount}.");
        }
    }

    private function nextChildCode(GlAccount $parent): string
    {
        // A locking read sees codes committed after this transaction began; only "PARENT-<digits>" counts.
        $codes = GlAccount::withTrashed()->where('code', 'like', addcslashes($parent->code, '\\%_').'-%')->lockForUpdate()->pluck('code');
        $pattern = '/^'.preg_quote($parent->code, '/').'-(\\d+)$/';
        $max = $codes->map(fn ($c) => preg_match($pattern, (string) $c, $m) === 1 ? (int) $m[1] : 0)->max() ?? 0;

        return $parent->code.'-'.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }
}
