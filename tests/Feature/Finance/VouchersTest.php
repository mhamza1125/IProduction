<?php

use App\Modules\Finance\Actions\PostPayment;
use App\Modules\Finance\Livewire\Journals\Index as VoucherRegister;
use App\Modules\Finance\Livewire\Vouchers\Form as VoucherForm;
use App\Modules\Finance\Models\Expense;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Models\JournalVoucher;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Support\AmountInWords;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\Reversals;
use App\Support\Modules\ModuleRegistry;
use Carbon\Carbon;
use Livewire\Livewire;

/*
 * Stage 3 of docs/STANDARDIZATION.md: vouchers, their numbers and printout, and reversal.
 */

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->moves = app(MoneyMovements::class);
    $this->ledgers = app(Ledgers::class);
    $this->cash = MoneyAccount::cashBook();
    $this->bank = app(MoneyAccounts::class)->create(['name' => 'Meezan', 'type' => MoneyAccount::BANK, 'currency_code' => base_currency()]);
    $this->vendor = Vendor::factory()->create();
});

function postedVoucher(array $header, array $lines): JournalVoucher
{
    $moves = app(MoneyMovements::class);

    return $moves->postVoucher(approver(DocumentWorkflow::class)->approve($moves->saveVoucher(null, $header + ['voucher_date' => '2026-11-01'], $lines)));
}

function journalOf($document): Journal
{
    return Journal::query()->where('source_type', $document->getMorphClass())->where('source_id', $document->getKey())->orderBy('id')->firstOrFail();
}

it('numbers every cash and bank movement as a voucher of its type', function () {
    $capital = 'gl:'.GlAccount::system('owner_capital')->id;
    $cashIn = postedVoucher(['description' => 'Capital in cash'], [['account' => 'money:'.$this->cash->id, 'debit' => '50000'], ['account' => $capital, 'credit' => '50000']]);
    $bankIn = postedVoucher(['description' => 'Capital in bank'], [['account' => 'money:'.$this->bank->id, 'debit' => '80000'], ['account' => $capital, 'credit' => '80000']]);
    $rent = postedVoucher(['description' => 'Rent'], [['account' => 'gl:'.GlAccount::system('rent')->id, 'debit' => '1000'], ['account' => 'money:'.$this->cash->id, 'credit' => '1000']]);
    $adjust = postedVoucher(['description' => 'Reclass'], [['account' => 'gl:'.GlAccount::system('utilities')->id, 'debit' => '10'], ['account' => 'gl:'.GlAccount::system('rent')->id, 'credit' => '10']]);
    $transfer = $this->moves->postTransfer(approver(DocumentWorkflow::class)->approve($this->moves->saveTransfer(null, ['transfer_date' => '2026-11-02', 'from_account_id' => $this->bank->id, 'to_account_id' => $this->cash->id, 'amount' => '5000'])));

    expect(journalOf($cashIn)->voucher_number)->toBe('CRV-26-0001')
        ->and(journalOf($bankIn)->voucher_number)->toBe('BRV-26-0001')
        ->and(journalOf($rent)->voucher_number)->toBe('CPV-26-0001')
        ->and(journalOf($adjust)->voucher_type)->toBe('JV')->and(journalOf($adjust)->voucher_number)->toBe($adjust->number)
        ->and(journalOf($transfer)->voucher_number)->toBe('CV-26-0001');

    // The register lists vouchers; the print shows the type, lines and the amount in words.
    Livewire::test(VoucherRegister::class)->assertSee('CRV-26-0001')->assertSee('CV-26-0001')
        ->set('voucherType', 'CPV')->assertSee('CPV-26-0001')->assertDontSee('BRV-26-0001');
    $this->get(route('finance.journals.print', journalOf($rent)))->assertOk()
        ->assertSee('Cash Payment Voucher')->assertSee('One Thousand only');
});

it('writes amounts in words in lakhs or millions', function () {
    expect(AmountInWords::format('120500.50', 'PKR', true))->toBe('PKR One Lakh Twenty Thousand Five Hundred and 50/100 only')
        ->and(AmountInWords::format('1250000', 'USD', false))->toBe('USD One Million Two Hundred Fifty Thousand only')
        ->and(AmountInWords::format('25000000', 'PKR', true))->toBe('PKR Two Crore Fifty Lakh only')
        ->and(AmountInWords::format('0', 'PKR', true))->toBe('PKR Zero only');
});

it('records a receipt from any source over several lines', function () {
    Livewire::withQueryParams(['mode' => 'receipt'])->test(VoucherForm::class)
        ->set('description', 'Scrap sold and a vendor refund')->set('money_account_id', $this->bank->id)
        ->set('lines.0', ['account' => 'gl:'.GlAccount::system('sales_rejected')->id, 'party' => '', 'debit' => '', 'credit' => '700', 'memo' => '', 'deduct_from_payroll' => false, 'dimension1_id' => '', 'dimension2_id' => ''])
        ->call('addLine')
        ->set('lines.1', ['account' => 'gl:'.GlAccount::system('accounts_payable')->id, 'party' => $this->vendor->getMorphClass().':'.$this->vendor->id, 'debit' => '', 'credit' => '300', 'memo' => 'Refund', 'deduct_from_payroll' => false, 'dimension1_id' => '', 'dimension2_id' => ''])
        ->call('save')->assertHasNoErrors();

    $voucher = JournalVoucher::query()->latest('id')->firstOrFail();
    $this->moves->postVoucher(approver(DocumentWorkflow::class)->approve($voucher));

    expect(journalOf($voucher)->voucher_type)->toBe('BRV')
        ->and($this->ledgers->moneyBalance($this->bank))->toBe('1000.00')
        ->and($this->ledgers->partyBalance($this->vendor))->toBe('-300.00');
});

it('reverses a posted payment, re-opening the bill it paid', function () {
    postedVoucher(['description' => 'Float'], [['account' => 'money:'.$this->cash->id, 'debit' => '10000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '10000']]);
    $bill = $this->moves->postExpense(approver(DocumentWorkflow::class)->approve($this->moves->saveExpense(null, ['expense_date' => '2026-11-05', 'expense_account_id' => GlAccount::system('utilities')->id, 'vendor_id' => $this->vendor->id, 'amount' => '2500'])));
    $payment = Payment::query()->create(['number' => 'PAY-T-1', 'payment_date' => '2026-11-06', 'payee_kind' => 'vendor', 'payee_type' => $this->vendor->getMorphClass(), 'payee_id' => $this->vendor->id, 'money_account_id' => $this->cash->id, 'amount' => '2500']);
    app(PostPayment::class)(approver(DocumentWorkflow::class)->approve($payment), [['allocatable' => $bill, 'amount' => '2500']]);
    expect(Expense::query()->find($bill->id)->payableBalance())->toBe('0.00');

    $reversals = app(Reversals::class);
    expect(fn () => $reversals->reverse($payment->fresh(), Carbon::parse('2026-11-07'), ''))->toThrow(DocumentException::class, 'reason')
        ->and(fn () => $reversals->reverse($payment->fresh(), Carbon::parse('2026-11-01'), 'Wrong vendor'))->toThrow(DocumentException::class, 'before');
    // The bill cannot be reversed while a payment settles it.
    expect(fn () => $reversals->reverse($bill->fresh(), Carbon::parse('2026-11-07'), 'Duplicate'))->toThrow(DocumentException::class, 'already paid');

    $reversals->reverse($payment->fresh(), Carbon::parse('2026-11-07'), 'Paid the wrong vendor');

    expect($payment->fresh()->status)->toBe('reversed')
        ->and(Expense::query()->find($bill->id)->payableBalance())->toBe('2500.00')
        ->and($this->ledgers->partyBalance($this->vendor))->toBe('-2500.00')
        ->and($this->ledgers->moneyBalance($this->cash))->toBe('10000.00')
        ->and(fn () => $reversals->reverse($payment->fresh(), Carbon::parse('2026-11-08'), 'again'))->toThrow(DocumentException::class, 'already reversed');

    // Now the bill itself can go.
    $reversals->reverse($bill->fresh(), Carbon::parse('2026-11-08'), 'Duplicate bill');
    expect($this->ledgers->partyBalance($this->vendor))->toBe('0.00');
});

it('needs the reverse permission', function () {
    $jv = postedVoucher(['description' => 'Reclass'], [['account' => 'gl:'.GlAccount::system('utilities')->id, 'debit' => '10'], ['account' => 'gl:'.GlAccount::system('rent')->id, 'credit' => '10']]);
    $this->actingAs(userWith(['journal_vouchers.view']));

    expect(fn () => app(Reversals::class)->reverse($jv->fresh(), now(), 'Mistake'))->toThrow(DocumentException::class, 'permission');
});

it('keeps the finance menu to about ten links, with old addresses still working', function () {
    $finance = collect(app(ModuleRegistry::class)->navigationFor(auth()->user())['Finance']);

    expect($finance->count())->toBeLessThanOrEqual(10)
        ->and($finance->pluck('label')->all())->toContain('Vouchers', 'Finance Setup')->not->toContain('Expenses', 'Transfers', 'Journals');

    $this->get(route('finance.setup'))->assertRedirect(route('finance.taxes'));
    $this->get(route('finance.payments.index'))->assertOk()->assertSee('All vouchers');
    $this->get(route('finance.transfers.index'))->assertOk()->assertSee('Contra vouchers');
});

it('reverses an employee loan paid by mistake, but not once payroll is recovering it', function () {
    postedVoucher(['description' => 'Float'], [['account' => 'money:'.$this->cash->id, 'debit' => '200000'], ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '200000']]);
    $loans = app(LoansAndAdvances::class);
    $ali = Employee::factory()->create(['employee_type' => 'salary', 'monthly_salary' => '50000']);
    $loan = fn () => $loans->postLoan(approver(DocumentWorkflow::class)->approve($loans->saveLoan(null, ['employee_id' => $ali->id, 'loan_date' => '2026-11-02',
        'amount' => '30000', 'money_account_id' => $this->cash->id, 'installment' => '10000', 'start_month' => '2026-11-01'])));

    $wrong = $loan();
    app(Reversals::class)->reverse($wrong, Carbon::parse('2026-11-03'), 'Wrong employee');
    expect($wrong->fresh()->status)->toBe('reversed')->and($this->ledgers->partyBalance($ali))->toBe('0.00')
        ->and($this->ledgers->moneyBalance($this->cash))->toBe('200000.00');

    $kept = $loan();
    app(Payrolls::class)->create(Carbon::parse('2026-11-01'));
    expect(fn () => app(Reversals::class)->reverse($kept->fresh(), Carbon::parse('2026-11-05'), 'Changed mind'))->toThrow(DocumentException::class, 'recovered through payroll');
});
