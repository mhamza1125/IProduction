<?php

namespace App\Modules\Finance\Database\Seeders;

use App\Modules\Finance\Models\GlAccount;
use Illuminate\Database\Seeder;

/**
 * The default chart of accounts from the specification. Every account here
 * has a system_key because posting rules refer to it. Safe to re-run.
 *
 * Levels: one top-level group per type (Assets, Liabilities…), accounts under it;
 * Cash, Banks and Foreign Currency Accounts are groups holding the cash and bank accounts.
 *
 * The company's accountant should review this before go-live.
 */
class ChartOfAccountsSeeder extends Seeder
{
    /** system_key => [code, name, type, term?] (term: current | non_current, assets and liabilities only; default current) */
    public const ACCOUNTS = [
        // Assets
        'cash' => ['1100', 'Cash', 'asset'],
        'banks' => ['1200', 'Banks', 'asset'],
        'foreign_currency_accounts' => ['1250', 'Foreign Currency Accounts', 'asset'],
        'accounts_receivable' => ['1300', 'Accounts Receivable', 'asset'],
        'inventory' => ['1400', 'Inventory', 'asset'],
        'employee_advances' => ['1510', 'Employee Advances', 'asset'],
        'employee_loans' => ['1520', 'Employee Loans', 'asset'],
        'vendor_advances' => ['1530', 'Vendor Advances', 'asset'],
        'contractor_advances' => ['1540', 'Contractor Advances', 'asset'],
        'withholding_receivable' => ['1550', 'Tax Withheld by Customers', 'asset'],
        'fixed_assets' => ['1600', 'Fixed Assets', 'asset', 'non_current'],
        'accumulated_depreciation' => ['1690', 'Accumulated Depreciation', 'asset', 'non_current'],
        // Liabilities
        'accounts_payable' => ['2100', 'Accounts Payable', 'liability'],
        'grni' => ['2150', 'Goods Received Not Invoiced', 'liability'],
        'contractor_payable' => ['2200', 'Contractor Payable', 'liability'],
        'wages_payable' => ['2300', 'Wages and Salaries Payable', 'liability'],
        'customer_advances' => ['2400', 'Customer Advances', 'liability'],
        'taxes_payable' => ['2500', 'Taxes Payable', 'liability'],
        'withholding_payable' => ['2510', 'Withholding Tax Payable', 'liability'],
        'salary_tax_payable' => ['2520', 'Salary Tax Payable', 'liability'],
        'contributions_payable' => ['2530', 'EOBI and Social Security Payable', 'liability'],
        'provident_fund' => ['2540', 'Provident Fund Payable', 'liability', 'non_current'],
        'gratuity_provision' => ['2550', 'Gratuity Provision', 'liability', 'non_current'],
        // Equity
        'owner_capital' => ['3100', 'Owner Capital', 'equity'],
        'retained_earnings' => ['3200', 'Retained Earnings', 'equity'],
        'opening_balance' => ['3300', 'Opening Balance', 'equity'],
        // Income
        'sales' => ['4100', 'Sales', 'income'],
        'sales_rejected' => ['4200', 'Sales of Rejected Goods', 'income'],
        'foreign_receipts_realized' => ['4300', 'Foreign Receipts Realized', 'income'],
        'damage_recoveries' => ['4400', 'Damage Recoveries', 'income'],
        'fx_gain_loss' => ['4500', 'Exchange Gain or Loss', 'income'],
        'fx_unrealized' => ['4510', 'Unrealized Exchange Gain or Loss', 'income'],
        // Cost
        'cogs' => ['5100', 'Cost of Goods Sold', 'cost'],
        'purchase_returns' => ['5150', 'Purchase Returns and Allowances', 'cost'],
        'production_loss' => ['5200', 'Production Loss', 'cost'],
        'stock_adjustment' => ['5300', 'Stock Adjustment Loss', 'cost'],
        // Expenses
        'salaries' => ['6100', 'Salaries', 'expense'],
        'contract_labour' => ['6110', 'Contract Labour', 'expense'],
        'employer_contributions' => ['6120', 'Employer Contributions (EOBI, Social Security)', 'expense'],
        'gratuity' => ['6130', 'Gratuity', 'expense'],
        'employer_pf' => ['6140', 'Employer Provident Fund Contribution', 'expense'],
        'bank_charges' => ['6200', 'Bank Charges', 'expense'],
        'tax_deducted' => ['6300', 'Tax Deducted', 'expense'],
        'rent' => ['6400', 'Rent', 'expense'],
        'utilities' => ['6500', 'Utilities', 'expense'],
        'freight' => ['6600', 'Freight', 'expense'],
        'depreciation' => ['6700', 'Depreciation', 'expense'],
        'other_expenses' => ['6900', 'Other Expenses', 'expense'],
        'cash_over_short' => ['6910', 'Cash Over and Short', 'expense'],
        // Clearing
        'currency_exchange_clearing' => ['9100', 'Currency Exchange Clearing', 'clearing'],
    ];

    /** Top-level group accounts, one per type: system_key => [code, name, type]. Every account sits under one. */
    public const GROUPS = [
        'assets' => ['1000', 'Assets', 'asset'],
        'liabilities' => ['2000', 'Liabilities', 'liability'],
        'equity' => ['3000', 'Equity', 'equity'],
        'income' => ['4000', 'Income', 'income'],
        'cost_of_sales' => ['5000', 'Cost of Sales', 'cost'],
        'expenses' => ['6000', 'Expenses', 'expense'],
        'clearing' => ['9000', 'Clearing Accounts', 'clearing'],
    ];

    /** System accounts that are groups: cash and bank accounts are created under them. */
    public const GROUP_ACCOUNTS = ['cash', 'banks', 'foreign_currency_accounts'];

    public function run(): void
    {
        $roots = [];
        foreach (self::GROUPS as $key => [$code, $name, $type]) {
            $roots[$type] = $this->ensure($key, $code, $name, $type, null, true)->id;
        }

        foreach (self::ACCOUNTS as $key => $definition) {
            [$code, $name, $type] = $definition;
            $term = in_array($type, ['asset', 'liability', 'clearing'], true) ? ($definition[3] ?? 'current') : null;
            $this->ensure($key, $code, $name, $type, $term, in_array($key, self::GROUP_ACCOUNTS, true));
        }

        self::attachToRoots($roots);
    }

    /** @return array<string, int> type => id of its top-level group */
    public static function roots(): array
    {
        $out = [];
        foreach (self::GROUPS as $key => [, , $type]) {
            $id = GlAccount::query()->where('system_key', $key)->value('id');
            if ($id !== null) {
                $out[$type] = (int) $id;
            }
        }

        return $out;
    }

    /**
     * Accounts with no parent go under the top-level group of their type.
     *
     * @param  array<string, int>  $roots  type => group account id
     */
    public static function attachToRoots(array $roots): void
    {
        foreach ($roots as $type => $rootId) {
            GlAccount::withTrashed()->whereNull('parent_id')->where('type', $type)->whereKeyNot($rootId)
                ->where(fn ($q) => $q->whereNull('system_key')->orWhereNotIn('system_key', array_keys(self::GROUPS)))
                ->update(['parent_id' => $rootId]);
        }
    }

    private function ensure(string $key, string $code, string $name, string $type, ?string $term, bool $group): GlAccount
    {
        $account = GlAccount::query()->withTrashed()->where('system_key', $key)->first();

        if ($account === null) {
            // A company may already use this code for its own account (accounts added
            // in a later version): take the next free code rather than fail the deploy.
            while (GlAccount::query()->withTrashed()->where('code', $code)->exists()) {
                $code = (string) ((int) $code + 1);
            }
            $account = new GlAccount(['code' => $code, 'name' => $name, 'type' => $type]);
            $account->system_key = $key;
            $account->term = $term;
            $account->is_group = $group;
            $account->is_control = in_array($key, GlAccount::CONTROL_KEYS, true);
            $account->saveQuietly();

            return $account;
        }

        $dirty = false;
        if ($account->term === null && $term !== null) {
            [$account->term, $dirty] = [$term, true];
        }
        if ($group && ! $account->is_group) {
            [$account->is_group, $dirty] = [true, true];
        }
        if ($dirty) {
            $account->saveQuietly();
        }

        return $account;
    }
}
