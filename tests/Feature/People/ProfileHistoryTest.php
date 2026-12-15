<?php

use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Receipt;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\People\Livewire\ProfileTabs;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Models\Vendor;
use App\Modules\People\Services\SalaryHistory;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Profiles\ProfileHistory;
use App\Support\Profiles\ProfileSections;
use Carbon\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    seedBase();
    $this->actingAs(admin());
    $this->history = app(ProfileHistory::class);
    $this->customer = Customer::factory()->create(['name' => 'Profile Customer', 'currency_code' => 'USD']);
});

function profileOrder(Customer $c, string $date, string $total, string $status = 'approved'): SalesOrder
{
    $o = SalesOrder::query()->create(['number' => 'SO-P-'.uniqid(), 'customer_id' => $c->id, 'order_date' => $date, 'currency_code' => $c->currency_code, 'total' => $total]);
    $o->forceFill(['status' => $status])->save();

    return $o;
}

it('summarises a customer across modules with per-currency totals', function () {
    profileOrder($this->customer, now()->subMonths(2)->toDateString(), '1000');
    profileOrder($this->customer, now()->subMonth()->toDateString(), '500');
    profileOrder($this->customer, now()->subDays(3)->toDateString(), '9999', 'cancelled');
    profileOrder($this->customer, now()->subYears(3)->toDateString(), '70');
    Receipt::query()->create(['number' => 'RC-P-1', 'customer_id' => $this->customer->id, 'receipt_date' => now()->subDays(10)->toDateString(), 'currency_code' => 'USD', 'amount' => '300', 'net_received' => '300',
        'money_account_id' => MoneyAccount::query()->value('id')]);

    $overview = collect($this->history->overview($this->customer, admin(), now()->subYear(), null))->keyBy('key');
    expect($overview->keys()->all())->toBe(['sales.orders', 'finance.receipts'])
        ->and($overview['sales.orders']['count'])->toBe(3)            // the cancelled one is listed…
        ->and($overview['sales.orders']['totals'])->toBe(['USD 1,500.00']) // …but not totalled; the old one is outside the period
        ->and($overview['finance.receipts']['latest'][0]['title'])->toBe('RC-P-1');

    $all = $this->history->timeline($this->customer, admin(), null, null, 10);
    expect(array_column($all, 'section'))->toBe(['Sales orders', 'Receipts', 'Sales orders', 'Sales orders', 'Sales orders'])
        ->and($all[0]['url'])->toContain('/sales/orders/');
    $page2 = $this->history->timeline($this->customer, admin(), null, null, 2, 2);
    expect(array_column($page2, 'key'))->toBe(array_column(array_slice($all, 2, 2), 'key'));
});

it('shows only the sections the user may see, and hides pay amounts without salary access', function () {
    profileOrder($this->customer, now()->toDateString(), '100');
    $viewer = userWith(['customers.view']);
    expect(ProfileSections::for($this->customer, $viewer))->toBe([])
        ->and($this->history->overview($this->customer, $viewer, null, null))->toBe([]);
    $sales = userWith(['customers.view', 'sales_orders.view']);
    expect(array_map(fn ($s) => $s->key, ProfileSections::for($this->customer, $sales)))->toBe(['sales.orders']);

    $e = Employee::factory()->create(['employee_type' => Employee::TYPE_SALARY, 'monthly_salary' => '40000', 'join_date' => '2025-01-01']);
    app(SalaryHistory::class)->add($e, SalaryRevision::MONTHLY, '40000', Carbon::parse('2025-01-01'));
    app(Payrolls::class)->create(now()->startOfMonth());
    $clerk = userWith(['employees.view', 'payroll.view']);
    $pay = collect($this->history->overview($e, $clerk, null, null))->keyBy('key');
    expect($pay->keys()->all())->toBe(['payroll.pay'])->and($pay['payroll.pay']['totals'])->toBe([])
        ->and($pay['payroll.pay']['latest'][0]['amount'])->toBeNull();
    $hr = userWith(['employees.view', 'payroll.view', 'salary.view']);
    $full = collect($this->history->overview($e, $hr, null, null))->keyBy('key');
    expect($full->keys()->all())->toContain('people.pay_rates', 'payroll.pay')
        ->and($full['payroll.pay']['latest'][0]['amount'])->not->toBeNull();
});

it('lists the same business in its other roles', function () {
    $vendor = Vendor::factory()->create(['name' => 'Dual Co']);
    $contractor = Contractor::factory()->create(['name' => 'Dual Co Stitching', 'party_id' => $vendor->party_id]);
    Livewire::withoutLazyLoading()->test(ProfileTabs::class, ['type' => 'vendor', 'profileId' => $vendor->id])->assertSee('Same business')->assertSee('Dual Co Stitching')
        ->assertSee(route('people.contractors.show', $contractor));
    Livewire::withoutLazyLoading()->test(ProfileTabs::class, ['type' => 'customer', 'profileId' => $this->customer->id])->assertDontSee('Same business');
});

it('switches tabs and periods and pages through records on screen', function () {
    foreach (range(1, 30) as $i) {
        profileOrder($this->customer, now()->subDays($i)->toDateString(), '10');
    }
    $old = profileOrder($this->customer, now()->subYears(2)->toDateString(), '10');
    Livewire::withoutLazyLoading()->test(ProfileTabs::class, ['type' => 'customer', 'profileId' => $this->customer->id])
        ->assertSee('Sales orders')->assertSee('USD 300.00')
        ->set('tab', 'sales.orders')->assertSee('Show more')->assertDontSee($old->number)
        ->call('showMore')->assertDontSee('Show more')
        ->set('period', '0')->assertSee('Show more')
        ->set('tab', 'activity')->assertSee('Sales orders')
        ->set('tab', 'nonsense')->assertSet('tab', 'overview');
    $this->get(route('people.customers.show', $this->customer))->assertOk()->assertSeeLivewire(ProfileTabs::class);
    Livewire::withoutLazyLoading()->test(ProfileTabs::class, ['type' => 'bogus', 'profileId' => 1])->assertStatus(404);
});
