<?php

namespace App\Modules\Production\Services;

use App\Modules\Finance\Models\Journal;
use App\Modules\Finance\Services\JournalEntry;
use App\Modules\Finance\Services\JournalPoster;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Support\Decimal;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Production journals from the posting map. All in base currency.
 *   Wage work approved (on a PTC) Dr Inventory      Cr Wages and Salaries Payable
 *   Manual piece work (no PTC)  Dr Salaries or Contract Labour  Cr the payable
 *   Contractor receipt accepted Dr Inventory        Cr Contractor Payable
 *   Wastage or scrap            Dr Production Loss  Cr Inventory
 *   Recover charge (rejection)  Dr party payable    Cr Damage Recoveries
 */
class ProductionAccounting
{
    public function __construct(private readonly JournalPoster $poster) {}

    /**
     * Labour owed to a worker. Work on stock (a PTC, a contractor job, material processing) adds to
     * Inventory; work on nothing in stock ($onStock false: manual piece work) is a wage expense.
     */
    public function labor(Employee|Contractor $worker, string $amount, CarbonInterface $date, Model $source, string $description, bool $onStock = true): ?Journal
    {
        if (Decimal::compare($amount, '0') <= 0) {
            return null;
        }
        $payable = $worker instanceof Employee ? 'wages_payable' : 'contractor_payable';
        $debit = $onStock ? 'inventory' : ($worker instanceof Employee ? 'salaries' : 'contract_labour');

        return $this->poster->post((new JournalEntry($date, base_currency(), $description, $source))
            ->debit($debit, $amount)
            ->credit($payable, $amount, $worker));
    }

    public function loss(string $amount, CarbonInterface $date, Model $source, string $description): ?Journal
    {
        if (Decimal::compare($amount, '0') <= 0) {
            return null;
        }

        return $this->poster->post((new JournalEntry($date, base_currency(), $description, $source))
            ->debit('production_loss', $amount)
            ->credit('inventory', $amount));
    }

    public function recoverCharge(Employee|Contractor $party, string $amount, CarbonInterface $date, Model $source, string $description): Journal
    {
        $payable = $party instanceof Employee ? 'wages_payable' : 'contractor_payable';

        return $this->poster->post((new JournalEntry($date, base_currency(), $description, $source))
            ->debit($payable, $amount, $party)
            ->credit('damage_recoveries', $amount));
    }
}
