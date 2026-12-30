<?php

namespace App\Modules\Finance\Services;

use App\Modules\Finance\Models\Cheque;
use App\Modules\Finance\Models\CurrencyConversion;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalVoucher;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Finance\Models\Transfer;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use App\Support\Documents\Reversals;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * How each finance voucher is reversed (registered with Support\Documents\Reversals):
 * re-open what it settled, then post the mirror of each of its journals.
 */
class VoucherReversals
{
    public function __construct(private readonly JournalPoster $journals, private readonly Cheques $cheques) {}

    public static function register(): void
    {
        Reversals::register(Payment::class, fn (Payment $p, CarbonInterface $date, string $why) => app(self::class)->payment($p, $date, $why));
        Reversals::register(Receipt::class, fn (Receipt $r, CarbonInterface $date, string $why) => app(self::class)->receipt($r, $date, $why));
        Reversals::register(Transfer::class, fn (Transfer $t, CarbonInterface $date, string $why) => app(self::class)->journalsOf($t, $date, $why));
        Reversals::register(CurrencyConversion::class, fn (CurrencyConversion $c, CarbonInterface $date, string $why) => app(self::class)->journalsOf($c, $date, $why));
        Reversals::register(JournalVoucher::class, fn (JournalVoucher $v, CarbonInterface $date, string $why) => app(self::class)->voucher($v, $date, $why));
        Reversals::register(Expense::class, fn (Expense $e, CarbonInterface $date, string $why) => app(self::class)->expense($e, $date, $why));
    }

    public function payment(Payment $payment, CarbonInterface $date, string $why): void
    {
        $this->refuseCheque($payment);
        $this->cheques->unallocatePayment($payment, $date);
        $this->journalsOf($payment, $date, $why);
    }

    public function receipt(Receipt $receipt, CarbonInterface $date, string $why): void
    {
        $this->refuseCheque($receipt);
        $this->cheques->unallocateReceipt($receipt, $receipt, $date);
        $this->journalsOf($receipt, $date, $why);
    }

    public function voucher(JournalVoucher $voucher, CarbonInterface $date, string $why): void
    {
        if ($voucher->lines()->whereNotNull('payroll_line_id')->exists()) {
            throw new DocumentException("A fine on {$voucher->number} was already deducted in payroll; reverse that payroll first.");
        }
        $this->journalsOf($voucher, $date, $why);
    }

    public function expense(Expense $expense, CarbonInterface $date, string $why): void
    {
        if ($expense->money_account_id === null && Decimal::compare((string) $expense->paid_amount, '0') > 0) {
            throw new DocumentException("{$expense->number} is already paid (in part); reverse the payment first.");
        }
        $this->journalsOf($expense, $date, $why);
    }

    /** Mirrors every journal the document posted that is not yet reversed. */
    public function journalsOf(Model $document, CarbonInterface $date, string $why): void
    {
        $journals = Journal::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())
            ->whereNull('reverses_journal_id')->whereDoesntHave('reversal')->orderBy('id')->get();
        if ($journals->isEmpty()) {
            throw new DocumentException("{$document->getAttribute('number')} has no journal to reverse.");
        }
        foreach ($journals as $journal) {
            $this->journals->reverse($journal, $date, $why, $document);
        }
    }

    private function refuseCheque(Payment|Receipt $document): void
    {
        $cheque = Cheque::query()->where($document instanceof Receipt ? 'receipt_id' : 'payment_id', $document->id)->first();
        if ($cheque !== null) {
            throw new DocumentException("{$document->number} was paid by cheque {$cheque->cheque_no}: bounce, return or cancel the cheque in Finance › Cheques instead.");
        }
    }
}
