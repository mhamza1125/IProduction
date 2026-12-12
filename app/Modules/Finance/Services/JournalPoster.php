<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\MoneyAccount;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Writes journals. The only way accounting changes.
 *
 * Rules (specification, Posting map):
 *  - every journal is in one currency and must balance: debits = credits;
 *  - each line is a debit or a credit, never both, never zero;
 *  - lines on a cash/bank account must be in that account's currency;
 *  - journals and lines are never edited or deleted: reverse() posts the mirror image.
 *  - with FX accounting on (P8): each line also gets a base-currency amount and
 *    the base amounts must balance too (see JournalEntry).
 * Must run inside the transaction that posts the source document.
 */
class JournalPoster
{
    public function __construct(private readonly DocumentNumber $numbers, private readonly ExchangeRates $rates, private readonly Dimensions $dimensions) {}

    public function post(JournalEntry $entry): Journal
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Journals must be posted inside a database transaction.');
        }

        $fx = $this->rates->enabled();
        $this->dimensions->flush();
        $lines = array_values(array_filter($entry->lines, fn ($l) => ! Decimal::isZero($l['debit']) || ! Decimal::isZero($l['credit']) || (($l['base_only'] ?? false) && $fx && ! Decimal::isZero((string) $l['base']))));

        if (count($lines) < 2) {
            throw new DocumentException('A journal needs at least one debit and one credit.');
        }

        $debits = Decimal::sum(array_column($lines, 'debit'));
        $credits = Decimal::sum(array_column($lines, 'credit'));

        if (Decimal::compare($debits, $credits) !== 0) {
            throw new DocumentException("The journal does not balance: debits {$debits}, credits {$credits} ({$entry->currency}).");
        }

        $resolved = [];
        foreach ($lines as $line) {
            if (Decimal::isNegative($line['debit']) || Decimal::isNegative($line['credit'])
                || (! Decimal::isZero($line['debit']) && ! Decimal::isZero($line['credit']))) {
                throw new LogicException('Each journal line is either a positive debit or a positive credit.');
            }

            $money = $line['account'] instanceof MoneyAccount ? $line['account'] : null;
            $account = match (true) {
                $money !== null => $money->glAccount()->firstOrFail(),
                $line['account'] instanceof GlAccount => $line['account'],
                default => GlAccount::system($line['account']),
            };

            if ($money !== null && $money->currency_code !== $entry->currency) {
                throw new DocumentException("{$money->name} is a {$money->currency_code} account; this journal is in {$entry->currency}.");
            }

            if (! $account->is_active) {
                throw new DocumentException("Account {$account->code} {$account->name} is inactive.");
            }

            // Analytic dimensions (P11): line, entry, party, then the source document's defaults.
            $line['dims'] = $this->dimensions->resolve($account, $line['dims'] ?? null, $entry->dimensions, $line['ledgerable'], $entry->source);
            $resolved[] = [$line, $account, $money];
        }

        [$rate, $resolved] = $fx ? $this->baseAmounts($entry, $resolved) : [null, array_map(fn ($r) => [...$r, null, null], $resolved)];

        $journal = Journal::query()->create([
            'number' => $this->numbers->next('journal', $entry->date),
            'journal_date' => $entry->date->format('Y-m-d'),
            'currency_code' => $entry->currency,
            'exchange_rate' => $rate,
            'description' => mb_substr($entry->description, 0, 500),
            'source_type' => $entry->source?->getMorphClass(),
            'source_id' => $entry->source?->getKey(),
            'created_by' => auth()->id(),
        ]);

        foreach ($resolved as [$line, $account, $money, $baseDebit, $baseCredit]) {
            $ledgerable = $line['ledgerable'];

            $journal->lines()->create([
                'line_date' => $entry->date->format('Y-m-d'),
                'gl_account_id' => $account->id,
                'currency_code' => $entry->currency,
                'debit' => Decimal::round($line['debit']),
                'credit' => Decimal::round($line['credit']),
                'base_debit' => $baseDebit,
                'base_credit' => $baseCredit,
                'ledgerable_type' => $ledgerable?->getMorphClass(),
                'ledgerable_id' => $ledgerable?->getKey(),
                'party_id' => $ledgerable?->getAttribute('party_id'),
                'money_account_id' => $money?->id,
                'memo' => $line['memo'],
                'dimension1_id' => $line['dims'][0] ?? null,
                'dimension2_id' => $line['dims'][1] ?? null,
            ]);
        }

        return $journal;
    }

    /**
     * Posts the mirror image of a journal (debits become credits).
     */
    public function reverse(Journal $journal, CarbonInterface $date, string $reason, ?Model $source = null): Journal
    {
        if (trim($reason) === '') {
            throw new DocumentException('A reason is required to reverse a journal.');
        }

        if ($journal->reversal()->exists()) {
            throw new DocumentException("{$journal->number} is already reversed.");
        }

        if ($journal->reverses_journal_id !== null) {
            throw new DocumentException("{$journal->number} is itself a reversal.");
        }

        if ($journal->lines()->whereNotNull('bank_reconciliation_id')->exists()) {
            throw new DocumentException("{$journal->number} is part of a finalized bank reconciliation; unreconcile it first.");
        }

        $entry = (new JournalEntry($date, $journal->currency_code, "Reversal of {$journal->number}: {$reason}", $source ?? $journal->source))
            ->withRate($journal->exchange_rate === null ? null : (string) $journal->exchange_rate);

        foreach ($journal->lines()->with(['account', 'moneyAccount', 'ledgerable'])->get() as $line) {
            $account = $line->moneyAccount ?? $line->account;
            // The mirror keeps the original base-currency amounts, so a reversal undoes them exactly.
            $base = $line->base_debit === null ? null : Decimal::sub((string) $line->base_debit, (string) $line->base_credit);
            if (Decimal::isZero($line->debit) && Decimal::isZero($line->credit)) {
                if ($base !== null) {
                    $entry->baseOnly($account, Decimal::mul($base, '-1'), $line->ledgerable, $line->memo)->dims($line->dimension1_id, $line->dimension2_id);
                }

                continue;
            }
            Decimal::isZero($line->debit)
                ? $entry->debit($account, $line->credit, $line->ledgerable, $line->memo, $base === null ? null : Decimal::mul($base, '-1'))
                : $entry->credit($account, $line->debit, $line->ledgerable, $line->memo, $base);
            $entry->dims($line->dimension1_id, $line->dimension2_id);
        }

        $reversal = $this->post($entry);
        DB::table('journals')->where('id', $reversal->id)->update(['reverses_journal_id' => $journal->id]);

        activity('journals')->performedOn($journal)->event('reversed')->withProperties(['reason' => $reason, 'reversal' => $reversal->number])->log('Reversed');

        return $reversal->refresh();
    }

    /**
     * Base-currency amounts for each line (FX accounting). Lines without their own base get
     * amount × rate; a difference goes to the entry's fxAccount, or (rounding only) onto the largest line.
     *
     * @param  list<array{0: array<string, mixed>, 1: GlAccount, 2: MoneyAccount|null}>  $resolved
     * @return array{0: string, 1: list<array{0: array<string, mixed>, 1: GlAccount, 2: MoneyAccount|null, 3: string, 4: string}>}
     */
    private function baseAmounts(JournalEntry $entry, array $resolved): array
    {
        $rate = $entry->rate ?? $this->rates->requireRate($entry->currency, $entry->date);
        $out = [];
        $diff = '0';
        foreach ($resolved as [$line, $account, $money]) {
            if ($line['base_only'] ?? false) {
                $signed = Decimal::round((string) $line['base']);
            } elseif (($line['base'] ?? null) !== null) {
                $amount = Decimal::round((string) $line['base']);
                // Given as a positive amount on the line's own side.
                $signed = Decimal::isZero($line['debit']) ? Decimal::mul($amount, '-1') : $amount;
            } else {
                $value = Decimal::round(Decimal::mul(Decimal::isZero($line['debit']) ? $line['credit'] : $line['debit'], $rate, 8));
                $signed = Decimal::isZero($line['debit']) ? Decimal::mul($value, '-1') : $value;
            }
            $diff = Decimal::add($diff, $signed);
            $out[] = [$line, $account, $money, Decimal::isNegative($signed) ? '0.00' : Decimal::round($signed), Decimal::isNegative($signed) ? Decimal::round(ltrim($signed, '-')) : '0.00'];
        }
        $diff = Decimal::round($diff);
        if (! Decimal::isZero($diff)) {
            if ($entry->fxAccount !== null) {
                // Debits exceed credits in base: the rest is a gain (credit); otherwise a loss (debit).
                $out[] = [['ledgerable' => null, 'memo' => 'Exchange difference', 'debit' => '0', 'credit' => '0'], GlAccount::system($entry->fxAccount), null,
                    Decimal::isNegative($diff) ? Decimal::round(ltrim($diff, '-')) : '0.00', Decimal::isNegative($diff) ? '0.00' : $diff];
            } elseif (Decimal::compare(ltrim($diff, '-'), Decimal::mul('0.01', (string) count($out))) <= 0) {
                // Rounding of amount × rate: adjust the largest line on the side that is too big.
                $side = Decimal::isNegative($diff) ? 4 : 3;
                $largest = null;
                foreach ($out as $k => $o) {
                    if (! Decimal::isZero($o[$side]) && ($largest === null || Decimal::compare($o[$side], $out[$largest][$side]) > 0)) {
                        $largest = $k;
                    }
                }
                if ($largest === null) {
                    throw new DocumentException('The journal does not balance in the base currency.');
                }
                $out[$largest][$side] = Decimal::sub($out[$largest][$side], ltrim($diff, '-'));
            } else {
                throw new DocumentException("The journal does not balance in the base currency (difference {$diff}).");
            }
        }

        return [Decimal::round($rate, 8), $out];
    }
}
