<?php

namespace App\Modules\Finance\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\TaxCode;
use App\Modules\Finance\Models\TaxGroup;
use App\Modules\Finance\Models\TaxLine;
use App\Modules\Finance\Models\TaxRule;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Tax calculation (P7). A line's tax group lists tax codes in order; simple
 * codes are charged on the net amount, compound codes on the net amount plus
 * the taxes before them. With inclusive pricing the entered amount already
 * contains the taxes and the net is worked back from it. Rounding is per line
 * or per document (setting `tax.rounding`); with per-document rounding the
 * difference is put on the line with the largest tax so the lines still add
 * up to the document total.
 */
class TaxEngine
{
    public function __construct(private readonly Settings $settings) {}

    public function rounding(): string
    {
        return $this->settings->get('tax.rounding') === 'document' ? 'document' : 'line';
    }

    /**
     * Codes of a group that apply on a date (withholding codes are applied at payment, not on lines).
     *
     * @return Collection<int, TaxCode>
     */
    public function codes(?int $groupId, CarbonInterface $date): Collection
    {
        if ($groupId === null) {
            return collect();
        }
        $group = TaxGroup::query()->with('codes')->find($groupId) ?? throw new DocumentException('The tax group no longer exists.');

        return $group->codes->filter(fn (TaxCode $c) => ! $c->isWithholding() && $c->appliesOn($date))->values();
    }

    /**
     * @param  list<array{amount: string, codes: Collection<int, TaxCode>}>  $lines
     * @return list<array{net: string, tax: string, taxes: list<array{code: TaxCode, rate: string, base: string, amount: string}>}>
     */
    public function calculate(array $lines, bool $inclusive = false, ?string $rounding = null): array
    {
        $rounding ??= $this->rounding();
        $exact = [];
        foreach ($lines as $i => $line) {
            $amount = BigDecimal::of($line['amount']);
            // Factor: what 1 of net becomes with all the taxes.
            $running = BigDecimal::one();
            foreach ($line['codes'] as $code) {
                $base = $code->is_compound ? $running : BigDecimal::one();
                $running = $running->plus($base->multipliedBy($code->rate)->dividedBy(100, 12, RoundingMode::HalfUp));
            }
            $net = $inclusive ? $amount->dividedBy($running, 12, RoundingMode::HalfUp) : $amount;
            $taxes = [];
            $sofar = $net;
            foreach ($line['codes'] as $code) {
                $base = $code->is_compound ? $sofar : $net;
                $tax = $base->multipliedBy($code->rate)->dividedBy(100, 12, RoundingMode::HalfUp);
                $taxes[] = ['code' => $code, 'rate' => (string) $code->rate, 'base' => $base, 'exact' => $tax];
                $sofar = $sofar->plus($tax);
            }
            $exact[$i] = ['amount' => $amount, 'taxes' => $taxes];
        }

        // Round each tax; per-document rounding then moves the difference per code onto one line.
        $rounded = [];
        foreach ($exact as $i => $l) {
            foreach ($l['taxes'] as $k => $t) {
                $rounded[$i][$k] = $t['exact']->toScale(2, RoundingMode::HalfUp);
            }
        }
        if ($rounding === 'document') {
            $byCode = [];
            foreach ($exact as $i => $l) {
                foreach ($l['taxes'] as $k => $t) {
                    $byCode[$t['code']->id][] = [$i, $k];
                }
            }
            foreach ($byCode as $places) {
                $total = BigDecimal::zero();
                $sum = BigDecimal::zero();
                $largest = $places[0];
                foreach ($places as [$i, $k]) {
                    $total = $total->plus($exact[$i]['taxes'][$k]['exact']);
                    $sum = $sum->plus($rounded[$i][$k]);
                    if ($rounded[$i][$k]->isGreaterThan($rounded[$largest[0]][$largest[1]])) {
                        $largest = [$i, $k];
                    }
                }
                $diff = $total->toScale(2, RoundingMode::HalfUp)->minus($sum);
                if (! $diff->isZero()) {
                    $rounded[$largest[0]][$largest[1]] = $rounded[$largest[0]][$largest[1]]->plus($diff);
                }
            }
        }

        $out = [];
        foreach ($exact as $i => $l) {
            $taxTotal = BigDecimal::zero();
            $taxes = [];
            foreach ($l['taxes'] as $k => $t) {
                $amount = $rounded[$i][$k] ?? BigDecimal::zero();
                $taxTotal = $taxTotal->plus($amount);
                $taxes[] = ['code' => $t['code'], 'rate' => $t['rate'], 'base' => (string) $t['base']->toScale(2, RoundingMode::HalfUp), 'amount' => (string) $amount->toScale(2)];
            }
            // Inclusive: net = entered amount − taxes, so net + tax is exactly what was entered.
            $net = $inclusive ? $l['amount']->minus($taxTotal) : $l['amount'];
            $out[] = ['net' => (string) $net->toScale(2, RoundingMode::HalfUp), 'tax' => (string) $taxTotal->toScale(2), 'taxes' => $taxes];
        }

        return $out;
    }

    /** Default tax group for a direction, party tax status and item category (most specific rule wins). */
    public function defaultGroup(string $direction, ?string $partyStatus, ?string $itemCategory): ?int
    {
        $itemCategory ??= 'standard';
        $best = null;
        $bestScore = -1;
        foreach (TaxRule::query()->where('direction', $direction)->orderBy('id')->get() as $rule) {
            if (($rule->party_status !== null && $rule->party_status !== $partyStatus) || ($rule->item_category !== null && $rule->item_category !== $itemCategory)) {
                continue;
            }
            $score = ($rule->party_status !== null ? 2 : 0) + ($rule->item_category !== null ? 1 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$rule, $score];
            }
        }

        return $best?->tax_group_id;
    }

    /**
     * Replaces the tax lines of a document line (or document).
     *
     * @param  list<array{code: TaxCode, rate: string, base: string, amount: string}>  $taxes
     */
    public function record(Model $taxable, array $taxes): void
    {
        TaxLine::query()->where('taxable_type', $taxable->getMorphClass())->where('taxable_id', $taxable->getKey())->delete();
        foreach ($taxes as $t) {
            if (Decimal::isZero($t['amount']) && Decimal::isZero($t['base'])) {
                continue;
            }
            TaxLine::query()->create(['taxable_type' => $taxable->getMorphClass(), 'taxable_id' => $taxable->getKey(),
                'tax_code_id' => $t['code']->id, 'rate' => $t['rate'], 'base' => $t['base'], 'amount' => $t['amount']]);
        }
    }

    /** Withholding on an amount (rounded half up to 2 decimals). */
    public function withholding(TaxCode $code, string $base): string
    {
        return (string) BigDecimal::of($base)->multipliedBy($code->rate)->dividedBy(100, 2, RoundingMode::HalfUp);
    }

    /**
     * Tax lines of the given taxables summed per GL account id.
     *
     * @param  iterable<Model>  $taxables
     * @return array<int, string> gl account id => amount
     */
    public function byAccount(iterable $taxables): array
    {
        $out = [];
        foreach ($taxables as $t) {
            foreach (TaxLine::query()->with('taxCode.glAccount')->where('taxable_type', $t->getMorphClass())->where('taxable_id', $t->getKey())->get() as $line) {
                $id = $line->taxCode->account()->id;
                $out[$id] = Decimal::add($out[$id] ?? '0', $line->amount);
            }
        }

        return $out;
    }
}
