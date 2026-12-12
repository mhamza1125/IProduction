<?php

namespace App\Modules\Sales\Services;

use App\Modules\Core\Services\Settings;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\People\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Decimal;
use App\Support\Documents\DocumentException;
use Closure;

/**
 * Customer credit control (P10). Exposure = what the customer owes (ledger,
 * net of advances) + open orders not yet invoiced (+ the new order). A
 * customer is on hold when exposure is above the credit limit or an invoice is
 * overdue by more than `credit.overdue_days`. Checked on sales order approval
 * and on delivery allocation. Setting `credit.mode`:
 *   off      no check;
 *   warn     allowed, with a warning (logged);
 *   block    refused;
 *   override refused unless someone with credit.override approves with a reason (logged).
 */
class CreditControl
{
    public const MODES = ['off' => 'No credit check', 'warn' => 'Warn only', 'block' => 'Block', 'override' => 'Block unless overridden (permission credit.override and a reason)'];

    /** Reason given for an override in progress (set by withOverride()). */
    private ?string $overrideReason = null;

    /** @var list<string> warnings raised in warn mode during this request */
    public array $warnings = [];

    public function __construct(private readonly Settings $settings, private readonly Ledgers $ledgers) {}

    public function mode(): string
    {
        $mode = (string) ($this->settings->get('credit.mode') ?? 'warn');

        return isset(self::MODES[$mode]) ? $mode : 'warn';
    }

    /**
     * @return array{limit: string|null, owed: string, open_orders: string, exposure: string, available: string|null, overdue: int, hold: bool, reasons: list<string>}
     */
    public function status(Customer $customer, string $extra = '0', ?int $exceptOrderId = null): array
    {
        $owed = $this->ledgers->partyBalance($customer);
        $openOrders = '0';
        foreach (SalesOrder::query()->where('customer_id', $customer->id)->whereIn('status', SalesOrder::OPEN)->when($exceptOrderId, fn ($q) => $q->whereKeyNot($exceptOrderId))->with('lines')->get() as $order) {
            foreach ($order->lines as $l) {
                $open = Decimal::sub(Decimal::sub($l->quantity, $l->invoiced_qty, 4), $l->closed_qty, 4);
                if (Decimal::compare($open, '0') > 0) {
                    $openOrders = Decimal::add($openOrders, Decimal::mul($open, $l->unit_price));
                }
            }
        }
        $exposure = Decimal::add(Decimal::add($owed, $openOrders), $extra);
        $limit = $customer->credit_limit === null ? null : (string) $customer->credit_limit;
        $days = (int) ($this->settings->get('credit.overdue_days') ?? 0);
        $overdue = Invoice::query()->where('customer_id', $customer->id)->whereNotNull('posted_at')->whereNull('cancelled_at')
            ->whereNotNull('due_date')->whereDate('due_date', '<', now()->subDays($days)->toDateString())->get()
            ->filter(fn (Invoice $i) => Decimal::compare($i->balance(), '0') > 0)->count();

        $reasons = [];
        if ($limit !== null && Decimal::compare($exposure, $limit) > 0) {
            $reasons[] = __(':customer would owe :exposure :currency, over the credit limit of :limit.', ['customer' => $customer->name, 'exposure' => Decimal::round($exposure), 'currency' => $customer->currency_code, 'limit' => Decimal::round($limit)]);
        }
        if ($overdue > 0) {
            $reasons[] = __(':customer has :n invoice(s) overdue by more than :days days.', ['customer' => $customer->name, 'n' => $overdue, 'days' => $days]);
        }

        return ['limit' => $limit, 'owed' => Decimal::round($owed), 'open_orders' => Decimal::round($openOrders), 'exposure' => Decimal::round($exposure),
            'available' => $limit === null ? null : Decimal::sub($limit, Decimal::round($exposure)), 'overdue' => $overdue, 'hold' => $reasons !== [], 'reasons' => $reasons];
    }

    /** Runs the check for a document step; throws DocumentException when refused. */
    public function check(Customer $customer, string $extra, string $context, ?int $exceptOrderId = null): void
    {
        $mode = $this->mode();
        if ($mode === 'off') {
            return;
        }
        $status = $this->status($customer, $extra, $exceptOrderId);
        if (! $status['hold']) {
            return;
        }
        $message = implode(' ', $status['reasons']);
        if ($mode === 'warn') {
            $this->warnings[] = $message;
            activity('credit')->performedOn($customer)->event('warning')->withProperties(['context' => $context, 'reasons' => $status['reasons']])->log('Credit warning');

            return;
        }
        if ($mode === 'override' && $this->overrideReason !== null) {
            if (! auth()->user()?->can('credit.override')) {
                throw new DocumentException(__('Overriding the credit hold needs permission.'));
            }
            activity('credit')->performedOn($customer)->event('override')->withProperties(['context' => $context, 'reason' => $this->overrideReason, 'reasons' => $status['reasons']])->log('Credit hold overridden');

            return;
        }
        throw new DocumentException(__('Credit hold').': '.$message.($mode === 'override' ? ' '.__('A user with permission can override it with a reason.') : ''));
    }

    /**
     * Runs $action with a credit-hold override and its reason.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    public function withOverride(string $reason, Closure $action): mixed
    {
        if (trim($reason) === '') {
            throw new DocumentException(__('Give a reason for overriding the credit hold.'));
        }
        $this->overrideReason = trim($reason);
        try {
            return $action();
        } finally {
            $this->overrideReason = null;
        }
    }
}
