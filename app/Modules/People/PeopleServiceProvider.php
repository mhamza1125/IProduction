<?php

namespace App\Modules\People;

use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\CustomFields;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\Vendor;
use App\Support\Imports\MasterImports;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use Illuminate\Support\Facades\DB;

/**
 * Customers, vendors, employees and contractors (Module 2). Each has its own
 * screens and ledger; vendor and contractor profiles of one business share a party.
 */
class PeopleServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'People';
    }

    public function boot(): void
    {
        parent::boot();
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();

        Contractor::whenUsed('people.team_head', fn (Contractor $c) => Employee::query()->where('team_contractor_id', $c->id)->exists());
        Lookup::whenUsed('people.lookup', fn (Lookup $l) => DB::table('employees')
            ->where(fn ($q) => $q->where('department_id', $l->id)->orWhere('designation_id', $l->id)->orWhere('payment_method_id', $l->id))->exists());
        // Custom fields (Y1).
        CustomFields::register('customer', 'Customers', Customer::class);
        CustomFields::register('vendor', 'Vendors', Vendor::class);
        CustomFields::register('employee', 'Employees', Employee::class);

        MasterImports::register(Imports\CustomersImport::class);
        MasterImports::register(Imports\VendorsImport::class);
        MasterImports::register(Imports\EmployeesImport::class);

        if ($this->app->runningInConsole()) {
            $this->commands([Console\SyncSalaries::class]);
        }
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('customers', 'Customers', PermissionSet::MASTER, 'Sales'),
            new PermissionSet('vendors', 'Vendors', PermissionSet::MASTER, 'Purchasing'),
            new PermissionSet('employees', 'Employees', PermissionSet::MASTER, 'HR'),
            new PermissionSet('contractors', 'Contractors', PermissionSet::MASTER, 'HR'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('customer', 'Customer code', 'CUS', approvable: false, yearFormat: 'none', table: 'customers', column: 'code'),
            new DocumentType('vendor', 'Vendor code', 'VEN', approvable: false, yearFormat: 'none', table: 'vendors', column: 'code'),
            new DocumentType('employee', 'Employee code', 'EMP', approvable: false, yearFormat: 'none', table: 'employees', column: 'code'),
            new DocumentType('contractor', 'Contractor code', 'CON', approvable: false, yearFormat: 'none', table: 'contractors', column: 'code'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Customers', 'people.customers.index', 'users', 'customers.view', 'Sales', 100, 'people.customers.*'),
            new NavItem('Vendors', 'people.vendors.index', 'building', 'vendors.view', 'Purchasing', 200, 'people.vendors.*'),
            new NavItem('Employees', 'people.employees.index', 'user', 'employees.view', 'HR', 700, 'people.employees.*'),
            new NavItem('Contractors', 'people.contractors.index', 'briefcase', 'contractors.view', 'HR', 750, 'people.contractors.*'),
        ];
    }
}
