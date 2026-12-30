<?php

namespace App\Modules\Finance\Services;

use App\Models\User;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentException;
use App\Support\Documents\HasApprovalAmount;
use App\Support\Documents\WorkflowWarnings;
use App\Support\Format;
use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * Budget check on spending documents (X6). Setting finance.budget_control:
 *  - off (default): nothing;
 *  - warn: approving or posting an over-budget document works, with a warning;
 *  - approval: only a user with budgets.override may approve it, or post it
 *    when it was not approved by such a user.
 *
 * Checked: documents registered with source(): expenses and expense payments
 * (their expense account, Finance) and purchase orders (the account in
 * finance.budget_purchase_account, Purchasing).
 * Amounts are compared year to date: actual to the end of the document's
 * month plus the document, against the active budget to that month.
 */
class BudgetControl
{
    public const MODES = ['off' => 'Off', 'warn' => 'Warn', 'approval' => 'Require approval'];

    /** @var array<class-string, Closure(Model): array<int, mixed>> document class => [GL account id, amount], or a list of such pairs */
    private static array $sources = [];

    /**
     * Registers a spending document: $source returns [GL account id, amount] (base currency).
     * Modules register their own documents, keyed by class.
     *
     * @param  class-string  $class
     * @param  Closure(Model): array<int, mixed>  $source  [GL account id, amount], or a list of such pairs (one per expense account)
     */
    public static function source(string $class, Closure $source): void
    {
        self::$sources[$class] = $source;
    }

    public function __construct(private readonly Settings $settings, private readonly Budgets $budgets) {}

    public function mode(): string
    {
        $mode = (string) $this->settings->get('finance.budget_control', 'off');

        return array_key_exists($mode, self::MODES) ? $mode : 'off';
    }

    /** Over-budget message for the document, or null when within budget or not checked. */
    public function overBudget(Model&Document $doc): ?string
    {
        if ($this->mode() === 'off') {
            return null;
        }
        $source = self::$sources[$doc::class] ?? null;
        $result = $source ? $source($doc) : [null, null];
        // A source gives one [account id, amount] pair, or a list of them (a bill with several expense lines).
        $pairs = isset($result[0]) && is_array($result[0]) ? $result : [$result];
        $single = count($pairs) === 1;
        foreach ($pairs as [$accountId, $amount]) {
            if (! $accountId || $amount === null) {
                continue;
            }
            [$docAmount, $currency] = $single && $doc instanceof HasApprovalAmount ? $doc->approvalAmount() : [(string) $amount, base_currency()];
            if ($currency !== base_currency()) {
                continue;
            }
            $account = GlAccount::query()->find((int) $accountId);
            $check = $account ? $this->budgets->headroom($account, $doc->documentDate(), (string) $docAmount) : null;
            if ($check === null || Decimal::compare($check['over'], '0') <= 0) {
                continue;
            }

            return __(':number is over the :account budget by :over (budget to date :budget, spent :actual).', [
                'number' => (string) $doc->getAttribute('number'), 'account' => $account->code.' '.$account->name, 'over' => Format::money($check['over']),
                'budget' => Format::money($check['budget']), 'actual' => Format::money($check['actual']),
            ]);
        }

        return null;
    }

    /** beforeApprove: in approval mode the approver needs budgets.override. */
    public function onApprove(Model&Document $doc): void
    {
        $this->enforce($doc);
    }

    /** beforePost: in approval mode, posting needs budgets.override unless such a user approved it. */
    public function onPost(Model&Document $doc): void
    {
        $approver = $doc->getAttribute('approved_by');
        if ($this->mode() === 'approval' && $approver && User::query()->find($approver)?->can('budgets.override')) {
            return;
        }
        $this->enforce($doc);
    }

    private function enforce(Model&Document $doc): void
    {
        $message = $this->overBudget($doc);
        if ($message === null) {
            return;
        }
        if ($this->mode() === 'approval' && ! auth()->user()?->can('budgets.override')) {
            throw new DocumentException($message.' '.__('A user with budget override must approve it.'));
        }
        WorkflowWarnings::add($message);
        activity('finance')->performedOn($doc)->event('over budget')->withProperties(['message' => $message])->log('Over budget');
    }
}
