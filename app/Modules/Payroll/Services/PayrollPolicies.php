<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollPolicy;
use App\Modules\People\Models\Employee;
use App\Support\Documents\DocumentException;
use Illuminate\Support\Facades\DB;

/**
 * Named payroll policies and which employees they apply to. Editing a policy
 * only affects payrolls calculated afterwards: posted lines keep a snapshot.
 */
class PayrollPolicies
{
    /**
     * @param  array<string, mixed>  $values  column => value
     * @param  list<int>|null  $employeeIds  employees to pay by this policy (null = leave assignments alone)
     */
    public function save(?PayrollPolicy $policy, array $values, ?array $employeeIds = null): PayrollPolicy
    {
        return DB::transaction(function () use ($policy, $values, $employeeIds) {
            $policy ??= new PayrollPolicy;
            $policy->fill($values)->save();

            if ($employeeIds !== null) {
                if (! $policy->is_active && $employeeIds !== []) {
                    throw new DocumentException('An inactive policy cannot be given to employees.');
                }
                $employeeIds = Employee::query()->whereIn('id', $employeeIds)->pluck('id')->all();
                // Each employee has one policy: taking them onto this one moves them off any other.
                DB::table('employee_payroll_policies')->where('payroll_policy_id', $policy->id)->whereNotIn('employee_id', $employeeIds)->delete();
                foreach ($employeeIds as $id) {
                    DB::table('employee_payroll_policies')->updateOrInsert(['employee_id' => $id], ['payroll_policy_id' => $policy->id, 'updated_at' => now(), 'created_at' => now()]);
                }
                activity('settings')->performedOn($policy)->event('updated')->withProperties(['attributes' => ['employees' => $employeeIds]])->log('Assigned payroll policy');
            }

            return $policy;
        });
    }

    public function delete(PayrollPolicy $policy): void
    {
        if ($policy->isUsed()) {
            throw new DocumentException("{$policy->name} is used by employees or payrolls; deactivate it instead.");
        }
        $policy->delete();
    }
}
