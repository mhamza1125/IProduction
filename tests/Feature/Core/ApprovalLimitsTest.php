<?php

use App\Models\User;
use App\Modules\Core\Livewire\Settings\Approvals as ApprovalsScreen;
use App\Modules\Core\Models\ApprovalLevel;
use App\Modules\Core\Models\DocumentApproval;
use App\Modules\Core\Services\ApprovalInbox;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Livewire\Orders\Show as PurchaseOrderShow;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Sales\Models\SalesOrder;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentException;
use App\Support\Documents\DocumentStatus;
use App\Support\Documents\DocumentWorkflow;
use Carbon\Carbon;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedBase();
    $this->creator = userWith(['purchase_orders.view', 'purchase_orders.create', 'purchase_orders.approve']);
    $this->manager = userWith(['purchase_orders.view', 'purchase_orders.approve']);
    $this->manager2 = userWith(['purchase_orders.view', 'purchase_orders.approve']);
    $this->director = userWith(['purchase_orders.view', 'purchase_orders.approve', 'high_value_documents.approve']);
    ApprovalLevel::query()->create(['document_type' => 'purchase_order', 'min_amount' => '500000', 'permission' => 'high_value_documents.approve', 'label' => 'Director approval']);
    $this->workflow = app(DocumentWorkflow::class);
    $this->limits = app(ApprovalLimits::class);
    $this->limits->forgetCache();
});

function limitPo(string $total, ?User $by = null): PurchaseOrder
{
    test()->actingAs($by ?? test()->creator);

    return PurchaseOrder::query()->create(['number' => 'PO-T-'.uniqid(), 'vendor_id' => Vendor::factory()->create()->id, 'order_date' => '2026-03-01', 'total' => $total]);
}

function approveAs(User $user, $doc)
{
    test()->actingAs($user);

    return app(DocumentWorkflow::class)->approve($doc);
}

it('needs one approver up to the limit, as before', function () {
    $po = limitPo('500000');
    expect($this->limits->steps($po))->toHaveCount(1);
    expect(approveAs($this->manager, $po)->status)->toBe(DocumentStatus::APPROVED)
        ->and(DocumentApproval::query()->where('approvable_id', $po->id)->sole()->only(['level', 'amount', 'user_id']))
        ->toBe(['level' => 1, 'amount' => '500000.00', 'user_id' => $this->manager->id]);
});

it('needs a second, different approver with the higher permission above the limit', function () {
    $po = limitPo('500000.01');
    expect($this->limits->steps($po))->toHaveCount(2);

    // Level 1 by the manager: still a draft, waiting for level 2.
    $po = approveAs($this->manager, $po);
    expect($po->status)->toBe(DocumentStatus::DRAFT)->and($this->limits->next($po)['level'])->toBe(2);

    // Another manager without the permission cannot give level 2; the creator never can.
    $this->actingAs($this->manager2);
    expect(fn () => $this->workflow->approve($po))->toThrow(DocumentException::class, 'needs another permission');
    $this->actingAs($this->creator);
    expect(fn () => $this->workflow->approve($po))->toThrow(DocumentException::class, 'another user must approve');

    // The same person cannot approve twice, even with the permission.
    $this->manager->givePermissionTo('high_value_documents.approve');
    $this->actingAs($this->manager->fresh());
    expect(fn () => $this->workflow->approve($po))->toThrow(DocumentException::class, 'You approved level 1');

    $po = approveAs($this->director, $po);
    expect($po->status)->toBe(DocumentStatus::APPROVED)->and($po->approved_by)->toBe($this->director->id)
        ->and($this->limits->history($po)->pluck('level')->all())->toBe([1, 2]);
    $events = Activity::query()->where('subject_id', $po->id)->where('event', 'approved')->pluck('properties');
    expect($events->map(fn ($p) => $p['level'] ?? null)->all())->toBe([1, 2]);
});

it('starts the levels again when the amount goes up', function () {
    $po = limitPo('100000');
    $po = approveAs($this->manager, $po);
    expect($po->status)->toBe(DocumentStatus::APPROVED);

    // A sales order may change its total after approval (amendments): raising it returns it for approval.
    $this->actingAs($this->creator);
    $customer = Customer::factory()->create();
    $so = SalesOrder::query()->create(['number' => 'SO-T-1', 'customer_id' => $customer->id, 'order_date' => '2026-03-01', 'currency_code' => base_currency(), 'total' => '1000']);
    $this->manager->givePermissionTo('sales_orders.approve');
    $so = approveAs($this->manager, $so);
    $so->update(['total' => '900']);
    expect($so->fresh()->status)->toBe(DocumentStatus::APPROVED);
    $so->update(['total' => '1200']);
    $so->refresh();
    expect($so->status)->toBe(DocumentStatus::DRAFT)->and($so->approved_by)->toBeNull()
        ->and(DocumentApproval::query()->where('approvable_id', $so->id)->where('approvable_type', $so->getMorphClass())->sole()->void_reason)->toBe('Amount increased after approval');

    // A partly approved draft whose amount rises needs level 1 again.
    $big = limitPo('600000');
    $big = approveAs($this->manager, $big);
    $big->update(['total' => '650000']);
    expect($this->limits->next($big->fresh())['level'])->toBe(1);
    $big = approveAs($this->manager2, $big->fresh());
    expect($this->limits->next($big)['level'])->toBe(2);
});

it('compares foreign currency in base currency and needs every level without a rate', function () {
    $this->manager->givePermissionTo('sales_orders.approve');
    ApprovalLevel::query()->create(['document_type' => 'sales_order', 'min_amount' => '1000000', 'permission' => 'high_value_documents.approve', 'label' => 'Director']);
    $this->limits->forgetCache();
    $this->actingAs($this->creator);
    $so = SalesOrder::query()->create(['number' => 'SO-T-2', 'customer_id' => Customer::factory()->create()->id, 'order_date' => '2026-03-01', 'currency_code' => 'USD', 'total' => '5000']);
    expect($this->limits->baseAmount($so))->toBeNull()->and($this->limits->steps($so))->toHaveCount(2);

    app(ExchangeRates::class)->set('USD', Carbon::parse('2026-02-28'), '280');
    expect($this->limits->baseAmount($so))->toBe('1400000.00')->and($this->limits->steps($so))->toHaveCount(2);
    app(ExchangeRates::class)->set('USD', Carbon::parse('2026-03-01'), '150');
    expect($this->limits->baseAmount($so))->toBe('750000.00')->and($this->limits->steps($so))->toHaveCount(1);
});

it('returning to draft or cancelling voids the approvals', function () {
    $po = approveAs($this->director, approveAs($this->manager, limitPo('700000')));
    expect($po->status)->toBe(DocumentStatus::APPROVED);
    $this->workflow->returnToDraft($po, 'Wrong vendor');
    expect($this->limits->next($po->fresh())['level'])->toBe(1)
        ->and(DocumentApproval::query()->whereNull('voided_at')->count())->toBe(0);
    $po = approveAs($this->manager, $po->fresh());
    $this->workflow->cancel($po, 'Not needed');
    expect(DocumentApproval::query()->whereNull('voided_at')->count())->toBe(0);
});

it('shows each user only what they can approve next, on screen and in the inbox', function () {
    $po = limitPo('800000');
    $inbox = app(ApprovalInbox::class);
    expect($inbox->for($this->manager)->pluck('id')->all())->toBe([$po->id])
        ->and($inbox->for($this->director)->pluck('id')->all())->toBe([$po->id]);
    approveAs($this->manager, $po);
    expect($inbox->for($this->manager)->all())->toBe([])->and($inbox->count($this->manager))->toBe(0)
        ->and($inbox->for($this->director)->pluck('id')->all())->toBe([$po->id])
        ->and($inbox->for($this->manager2)->all())->toBe([]);

    $this->actingAs($this->manager2);
    Livewire::test(PurchaseOrderShow::class, ['order' => $po->fresh()])->assertSee('Waiting: level 2 of 2')->call('approve')->assertForbidden();
    $this->actingAs($this->director);
    Livewire::test(PurchaseOrderShow::class, ['order' => $po->fresh()])->assertSee('Approve (level 2 of 2)')->call('approve');
    expect($po->fresh()->status)->toBe(DocumentStatus::APPROVED);
});

it('saves levels on the approval settings screen', function () {
    $this->actingAs(admin());
    Livewire::test(ApprovalsScreen::class)->assertSet('levels.purchase_order.0.label', 'Director approval')
        ->call('addLevel', 'purchase_order')->set('levels.purchase_order.1.min_amount', '2000000')->set('levels.purchase_order.1.label', 'Board')
        ->call('save')->assertHasNoErrors();
    expect(ApprovalLevel::query()->where('document_type', 'purchase_order')->orderBy('min_amount')->pluck('label')->all())->toBe(['Director approval', 'Board']);

    Livewire::test(ApprovalsScreen::class)->set('levels.purchase_order.1.min_amount', '500000')->call('save')->assertHasErrors('levels.purchase_order');
    Livewire::test(ApprovalsScreen::class)->set('levels.purchase_order.1.permission', 'users.edit')->set('levels.purchase_order.0.min_amount', '-5')->call('save')
        ->assertHasErrors(['levels.purchase_order.1.permission', 'levels.purchase_order.0.min_amount']);
    Livewire::test(ApprovalsScreen::class)->call('removeLevel', 'purchase_order', 1)->call('save');
    expect(ApprovalLevel::query()->count())->toBe(1);

    $this->actingAs(userWith(['settings.view']));
    Livewire::test(ApprovalsScreen::class)->call('save')->assertForbidden();
});
