<?php

namespace App\Modules\Core\Services;

use App\Modules\Core\Models\NumberSequence;
use App\Support\Modules\ModuleRegistry;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

/**
 * Unique document numbers such as "SO-26-0001", configurable per document
 * type in Settings > Numbering.
 *
 * Call it inside the DB transaction that saves the document:
 *
 *   DB::transaction(function () use ($order) {
 *       $order->number = app(DocumentNumber::class)->next('sales_order', $order->order_date);
 *       $order->save();
 *   });
 *
 * The counter row stays locked until the transaction commits, so two users
 * saving together never get the same number. The year part comes from the
 * document date (calendar year).
 *
 * Never COUNT + 1: the number issued is the higher of the counter and the highest
 * number of the same series already stored (DocumentType::$table) + 1, so a code
 * typed by hand or imported, or a "next number" set too low in Settings, can never
 * make it repeat one. Only values in the exact format count (SO-26-0042 for
 * SO-26-....); anything typed in another shape is ignored. Deleting leaves a gap;
 * a number is never reused.
 */
class DocumentNumber
{
    public function __construct(private readonly ModuleRegistry $modules) {}

    public function next(string $documentType, ?CarbonInterface $date = null): string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('DocumentNumber::next() must be called inside a database transaction.');
        }

        $sequence = $this->sequence($documentType);
        $period = $this->period($sequence, $date ?? Date::now());

        // Make sure the counter exists, then lock it. insertOrIgnore avoids a
        // race when two transactions create the first number of a year together.
        DB::table('number_sequence_counters')->insertOrIgnore([
            'document_type' => $documentType,
            'period' => $period,
            'next_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $counter = DB::table('number_sequence_counters')
            ->where('document_type', $documentType)
            ->where('period', $period)
            ->lockForUpdate()
            ->first(['id', 'next_number']);

        if ($counter === null) {
            throw new LogicException("Could not lock the number counter for [{$documentType}].");
        }

        $number = max((int) $counter->next_number, $this->highestUsed($documentType, $sequence, $period) + 1);

        DB::table('number_sequence_counters')
            ->where('id', $counter->id)
            ->update(['next_number' => $number + 1, 'updated_at' => now()]);

        return $this->format($sequence, $period, $number);
    }

    /**
     * What the next number will look like, without using it up.
     */
    public function preview(string $documentType, ?CarbonInterface $date = null): string
    {
        $sequence = $this->sequence($documentType);
        $period = $this->period($sequence, $date ?? Date::now());

        return $this->format($sequence, $period, $this->nextValue($documentType, $date));
    }

    /**
     * The highest number of this series already stored, parsed with the exact format
     * (prefix, separator, year part, at least `padding` digits). 0 when there is none
     * or the type does not declare its table.
     */
    public function highestUsed(string $documentType, NumberSequence $sequence, string $period): int
    {
        $type = $this->modules->documentType($documentType);
        if ($type?->table === null) {
            return 0;
        }

        $head = $this->format($sequence, $period, 0);
        $pad = max(1, $sequence->padding);
        $head = substr($head, 0, strlen($head) - $pad);
        // Exactly `padding` digits, or more digits without a leading zero (SO-26-0042, SO-26-12345).
        $pattern = '/^'.preg_quote($head, '/').'(\d{'.$pad.'}|[1-9]\d{'.$pad.',})$/';
        $column = $type->column;

        // The longest value is the largest number; values in another shape are skipped.
        // Soft-deleted rows count too: numbers are never reused.
        $query = DB::table($type->table)
            ->where($column, 'like', addcslashes($head, '\\%_').'%')
            ->orderByRaw('LENGTH('.DB::getQueryGrammar()->wrap($column).') desc')
            ->orderByDesc($column);

        foreach ((clone $query)->limit(50)->pluck($column) as $value) {
            if (preg_match($pattern, (string) $value, $m) === 1) {
                return (int) $m[1];
            }
        }

        // Fifty hand-typed values in another shape at the top: check them all.
        return (int) $query->pluck($column)
            ->map(fn ($v) => preg_match($pattern, (string) $v, $m) === 1 ? (int) $m[1] : 0)
            ->max();
    }

    /**
     * The number the next document of this type (and year) will get: the counter, or
     * the highest number already used + 1 when that is higher.
     */
    public function nextValue(string $documentType, ?CarbonInterface $date = null): int
    {
        $sequence = $this->sequence($documentType);
        $period = $this->period($sequence, $date ?? Date::now());
        $counter = (int) (DB::table('number_sequence_counters')
            ->where('document_type', $documentType)
            ->where('period', $period)
            ->value('next_number') ?? 1);

        return max($counter, $this->highestUsed($documentType, $sequence, $period) + 1);
    }

    /**
     * Set the next number for the current year (Settings > Numbering). A value at or
     * below a number already used is harmless: next() still continues after the highest.
     */
    public function setNext(string $documentType, int $next, ?CarbonInterface $date = null): void
    {
        $period = $this->period($this->sequence($documentType), $date ?? Date::now());

        DB::table('number_sequence_counters')->updateOrInsert(
            ['document_type' => $documentType, 'period' => $period],
            ['next_number' => max(1, $next), 'updated_at' => now(), 'created_at' => now()],
        );
    }

    /**
     * The saved format, or a default built from the module's DocumentType.
     */
    public function sequence(string $documentType): NumberSequence
    {
        $sequence = NumberSequence::query()->where('document_type', $documentType)->first();

        if ($sequence !== null) {
            return $sequence;
        }

        $type = $this->modules->documentType($documentType)
            ?? throw new InvalidArgumentException("Unknown document type [{$documentType}].");

        // createOrFirst: two users saving the very first document of a type at once both get the row.
        return NumberSequence::query()->createOrFirst(['document_type' => $documentType], [
            'prefix' => $type->prefix,
            'separator' => '-',
            'year_format' => $type->yearFormat,
            'padding' => 4,
        ]);
    }

    private function period(NumberSequence $sequence, CarbonInterface $date): string
    {
        return match ($sequence->year_format) {
            'YYYY' => $date->format('Y'),
            'none' => '',
            default => $date->format('y'),
        };
    }

    private function format(NumberSequence $sequence, string $period, int $number): string
    {
        $parts = [$sequence->prefix, $period, str_pad((string) $number, $sequence->padding, '0', STR_PAD_LEFT)];

        return implode($sequence->separator, array_filter($parts, fn (string $part) => $part !== ''));
    }
}
