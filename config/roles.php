<?php

/*
| Default roles from the specification and the permissions they start with.
|
| Patterns use "*" wildcards: "sales_orders.*" (every action on sales orders),
| "*.view" (view anything). "except" removes matches again.
|
| `php artisan permissions:sync` creates missing roles and grants each NEW
| permission to the roles whose patterns match it. Permissions an admin has
| already changed in the UI are left alone.
|
| Admin is not listed: it always has every permission (see AppServiceProvider).
*/

$documentWork = ['view', 'create', 'edit', 'delete', 'post', 'cancel', 'print', 'export'];

$on = function (array $resources, array $actions = ['*']): array {
    $out = [];
    foreach ($resources as $resource) {
        foreach ($actions as $action) {
            $out[] = "{$resource}.{$action}";
        }
    }

    return $out;
};

return [

    'admin' => 'Admin',

    'defaults' => [

        'Manager' => [
            'allow' => ['*.view', '*.approve', '*.print', '*.export', 'reports.*', 'cost.view', 'profit.view', 'bank_balance.view', 'salary.view'],
            'except' => ['users.*', 'roles.*', 'settings.*', 'audit_log.*'],
        ],

        'Sales' => [
            'allow' => [
                ...$on(['customers', 'quotations', 'sales_orders', 'planning', 'deliveries', 'packing_lists', 'invoices', 'delivery_returns', 'credit_notes'], $documentWork),
                'items.view', 'stock.view', 'reservations.*', 'ledgers.view',
                // Reports for their own area (each report also needs its area's permission).
                'reports.view',
            ],
            'except' => ['*.approve', '*.override'],
        ],

        'Purchase' => [
            'allow' => [
                ...$on(['vendors', 'purchase_orders', 'purchase_returns', 'landed_costs', 'debit_notes', 'purchase_requisitions'], $documentWork),
                'goods_receipts.view', 'goods_receipts.print', 'quality_inspections.view', 'quality_inspections.export', 'items.view', 'stock.view', 'planning.view', 'ledgers.view', 'reports.view',
            ],
            'except' => ['*.approve', '*.override'],
        ],

        'Store' => [
            'allow' => [
                ...$on(['stock', 'stock_movements', 'lots', 'reservations', 'goods_receipts', 'production_transactions'], $documentWork),
                'stock_adjustments.view', 'stock_adjustments.create', 'stock_adjustments.edit', 'stock_adjustments.delete', 'stock_adjustments.print',
                'items.view', 'ptcs.view', 'purchase_orders.view', 'deliveries.view', 'reports.view',
                'purchase_requisitions.view', 'purchase_requisitions.create', 'purchase_requisitions.edit', 'purchase_requisitions.delete',
                'quality_inspections.view', 'quality_inspections.create', 'quality_inspections.export',
            ],
            'except' => ['*.approve', '*.override'],
        ],

        'Production' => [
            'allow' => [
                ...$on(['ptcs', 'material_processes', 'contractor_jobs', 'rejections', 'wage_work', 'production_transactions', 'worker_rates'], $documentWork),
                'items.view', 'routes.view', 'boms.view', 'stock.view', 'lots.view', 'contractors.view', 'employees.view', 'planning.view', 'reports.view',
                'purchase_requisitions.view', 'purchase_requisitions.create', 'purchase_requisitions.edit', 'purchase_requisitions.delete',
            ],
            'except' => ['*.approve', '*.override'],
        ],

        'Accountant' => [
            'allow' => [
                ...$on(['accounts', 'payments', 'receipts', 'transfers', 'currency_conversions', 'expenses', 'journal_vouchers', 'chart_of_accounts', 'invoices', 'vendor_bills', 'credit_notes', 'debit_notes', 'assets', 'landed_costs'], $documentWork),
                'ledgers.*', 'reports.*', 'bank_balance.view', 'cost.view', 'profit.view',
                'journals.view', 'journals.print', 'journals.export', 'month_end.view', 'month_end.post',
                'cheques.view', 'cheques.edit', 'cheques.export',
                'tax_codes.view', 'tax_codes.create', 'tax_codes.edit',
                'exchange_rates.view', 'exchange_rates.create', 'exchange_rates.edit', 'exchange_rates.post',
                'dimensions.view', 'dimensions.create', 'dimensions.edit',
                'budgets.view', 'budgets.create', 'budgets.edit', 'budgets.export',
                'bank_reconciliations.view', 'bank_reconciliations.create', 'bank_reconciliations.edit', 'bank_reconciliations.post',
                'customers.view', 'vendors.view', 'contractors.view', 'employees.view',
            ],
            'except' => ['*.approve', '*.override'],
        ],

        'HR' => [
            'allow' => [
                'attendance_devices.view', 'attendance_devices.create', 'attendance_devices.edit', 'attendance_devices.export',
                ...$on(['employees', 'attendance', 'wage_work', 'loans', 'advances', 'leave', 'final_settlements'], $documentWork),
                'leave_types.view', 'leave_types.create', 'leave_types.edit',
                'bank_file_templates.view', 'bank_file_templates.create', 'bank_file_templates.edit', 'bank_file_templates.delete',
                'payroll.view', 'payroll.create', 'payroll.edit', 'payroll.delete', 'payroll.print', 'payroll.export',
                'payroll_policies.view', 'payroll_statutory.view', 'payroll_statutory.edit',
                'pay_setup.view', 'pay_setup.create', 'pay_setup.edit', 'pay_setup.delete',
                'salary.view', 'salary.edit', 'ledgers.view', 'worker_rates.view', 'worker_rates.export', 'reports.view',
                // Piece rates are pay: HR sets them (they need salary.view to see them).
                'worker_rates.create', 'worker_rates.edit', 'worker_rates.delete',
            ],
            'except' => ['*.approve', '*.override'],
        ],

    ],

];
