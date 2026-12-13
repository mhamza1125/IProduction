<?php

namespace App\Modules\Core\Services;

use App\Models\User;
use App\Support\Decimal;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Owner dashboard figures for the phone (Y3). Each figure is shown only with
 * its permission and links to the screen or report behind it.
 */
class OwnerDashboard
{
    /**
     * @return list<array{title: string, value: string, detail: string|null, url: string|null, rows?: list<array{0: string, 1: string}>, alert?: bool}>
     */
    public function for(User $user): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $cards = [];
        $perCurrency = fn ($rows) => $rows->map(fn ($r) => [$r->currency_code, Format::money((string) $r->t)])->values()->all();

        if ($user->can('invoices.view')) {
            $q = fn (string $from) => DB::table('invoices')->whereNotNull('posted_at')->whereBetween('invoice_date', [$from, $today])->groupBy('currency_code')->get(['currency_code', DB::raw('SUM(total) as t')]);
            $cards[] = ['title' => __('Sales today'), 'value' => $this->summary($q($today)), 'detail' => null, 'url' => route('delivery.invoices.index'), 'rows' => $perCurrency($q($today))];
            $cards[] = ['title' => __('Sales this month'), 'value' => $this->summary($q($monthStart)), 'detail' => null, 'url' => route('delivery.invoices.index'), 'rows' => $perCurrency($q($monthStart))];
            $overdue = DB::table('invoices as i')->whereNotNull('i.posted_at')->where('i.due_date', '<', $today)->whereNotIn('i.status', ['paid', 'cancelled'])
                ->whereRaw('i.total > (select coalesce(sum(a.amount), 0) from invoice_allocations a where a.invoice_id = i.id)')->distinct()->count('i.customer_id');
            $cards[] = ['title' => __('Customers overdue'), 'value' => (string) $overdue, 'detail' => __('With an invoice past its due date'), 'url' => route('reports.show', 'receivables'), 'alert' => $overdue > 0];
        }
        if ($user->can('receipts.view')) {
            $q = fn (string $from) => DB::table('receipts')->whereNotNull('posted_at')->whereBetween('receipt_date', [$from, $today])->groupBy('currency_code')->get(['currency_code', DB::raw('SUM(amount) as t')]);
            $cards[] = ['title' => __('Receipts this month'), 'value' => $this->summary($q($monthStart)), 'detail' => __('Today: :v', ['v' => $this->summary($q($today))]), 'url' => route('finance.receipts.index'), 'rows' => $perCurrency($q($monthStart))];
        }
        if ($user->can('payments.view')) {
            $q = fn (string $from) => DB::table('payments as p')->join('money_accounts as m', 'm.id', '=', 'p.money_account_id')->whereNotNull('p.posted_at')
                ->whereBetween('p.payment_date', [$from, $today])->groupBy('m.currency_code')->get(['m.currency_code as currency_code', DB::raw('SUM(p.amount) as t')]);
            $cards[] = ['title' => __('Payments this month'), 'value' => $this->summary($q($monthStart)), 'detail' => __('Today: :v', ['v' => $this->summary($q($today))]), 'url' => route('finance.payments.index'), 'rows' => $perCurrency($q($monthStart))];
        }
        if ($user->can('bank_balance.view') && $user->can('accounts.view')) {
            $b = DB::table('journal_lines as l')->join('money_accounts as m', 'm.id', '=', 'l.money_account_id')->groupBy('m.currency_code')->get(['m.currency_code', DB::raw('SUM(l.debit) - SUM(l.credit) as t')]);
            $cards[] = ['title' => __('Cash and bank'), 'value' => $this->summary($b), 'detail' => null, 'url' => route('reports.show', 'money-balances'), 'rows' => $perCurrency($b)];
        }
        if ($user->can('ledgers.view')) {
            $ar = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->where('a.system_key', 'accounts_receivable')->groupBy('l.currency_code')
                ->get(['l.currency_code', DB::raw('SUM(l.debit) - SUM(l.credit) as t')]);
            $ap = DB::table('journal_lines as l')->join('gl_accounts as a', 'a.id', '=', 'l.gl_account_id')->whereIn('a.system_key', ['accounts_payable', 'contractor_payable', 'wages_payable'])
                ->groupBy('l.currency_code')->get(['l.currency_code', DB::raw('SUM(l.credit) - SUM(l.debit) as t')]);
            $cards[] = ['title' => __('Receivables'), 'value' => $this->summary($ar), 'detail' => __('Owed by customers'), 'url' => route('reports.show', 'receivables'), 'rows' => $perCurrency($ar)];
            $cards[] = ['title' => __('Payables'), 'value' => $this->summary($ap), 'detail' => __('Owed to vendors, contractors and workers'), 'url' => route('reports.show', 'party-balances'), 'rows' => $perCurrency($ap)];
        }
        if ($user->can('cheques.view')) {
            $week = DB::table('cheques')->whereIn('status', ['in_hand', 'deposited', 'issued'])->whereBetween('cheque_date', [$today, now()->addDays(7)->toDateString()]);
            $count = (clone $week)->count();
            $cards[] = ['title' => __('Cheques due this week'), 'value' => (string) $count, 'detail' => null, 'url' => route('finance.cheques.index'),
                'rows' => (clone $week)->groupBy('direction', 'currency_code')->get(['direction', 'currency_code', DB::raw('SUM(amount) as t')])
                    ->map(fn ($r) => [$r->direction === 'issued' ? __('To pay').' '.$r->currency_code : __('To collect').' '.$r->currency_code, Format::money((string) $r->t)])->values()->all(),
                'alert' => $count > 0];
        }
        if ($user->can('ptcs.view')) {
            $out = fn (string $from) => (string) DB::table('ptc_transactions')->where('type', 'release')->whereBetween('transaction_date', [$from, $today])->sum('quantity');
            $cards[] = ['title' => __('Production output this month'), 'value' => Format::qty($out($monthStart)), 'detail' => __('Today: :v pieces', ['v' => Format::qty($out($today))]), 'url' => route('production.ptcs.index')];
        }
        $pending = app(ApprovalInbox::class)->count($user);
        if ($pending > 0) {
            $cards[] = ['title' => __('Waiting for my approval'), 'value' => (string) $pending, 'detail' => null, 'url' => route('mobile.approvals'), 'alert' => true];
        }

        return $cards;
    }

    /**
     * "1,200.00" with its currency code for one currency, "n currencies" for several, "0" for none.
     *
     * @param  Collection<int, \stdClass>  $rows
     */
    private function summary(Collection $rows): string
    {
        $rows = $rows->filter(fn ($r) => ! Decimal::isZero((string) $r->t));

        return match ($rows->count()) {
            0 => '0',
            1 => Format::money((string) $rows->first()->t, $rows->first()->currency_code),
            default => __(':n currencies', ['n' => $rows->count()]),
        };
    }
}
