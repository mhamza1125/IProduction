<?php

use App\Modules\Core\Livewire\Mobile;
use App\Modules\Core\Models\ApprovalLevel;
use App\Modules\Core\Notifications\ApprovalRequested;
use App\Modules\Core\Services\NotificationPreferences;
use App\Modules\Core\Services\OwnerDashboard;
use App\Modules\Core\Services\Settings;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Support\Documents\ApprovalLimits;
use App\Support\Documents\DocumentStatus;
use App\Support\Documents\DocumentWorkflow;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedBase();
    $this->creator = userWith(['purchase_orders.view', 'purchase_orders.create']);
    $this->boss = userWith(['mobile.view', 'purchase_orders.view', 'purchase_orders.approve', 'invoices.view', 'ledgers.view']);
    // The approval notice is opt-in: the approvers here turned it on.
    app(NotificationPreferences::class)->set($this->boss, 'approval_requested', 'in_app');
});

function mobilePo(string $total = '1000'): PurchaseOrder
{
    test()->actingAs(test()->creator);

    return PurchaseOrder::query()->create(['number' => 'PO-M-'.uniqid(), 'vendor_id' => Vendor::factory()->create()->id, 'order_date' => '2026-06-01', 'total' => $total]);
}

it('tells approvers who turned the notice on about a new draft, never its creator', function () {
    $quiet = userWith(['purchase_orders.view', 'purchase_orders.approve']);
    $po = mobilePo();
    expect($quiet->notifications()->count())->toBe(0); // off by default: the bell already counts waiting documents
    expect($this->boss->notifications()->count())->toBe(1)
        ->and($this->boss->notifications()->first()->data['url'])->toContain('/m/approvals/purchase_order/'.$po->id)
        ->and($this->creator->notifications()->count())->toBe(0);

    // With a second level, the next approver hears once level 1 is given.
    $director = userWith(['purchase_orders.view', 'high_value_documents.approve']);
    app(NotificationPreferences::class)->set($director, 'approval_requested', 'both');
    ApprovalLevel::query()->create(['document_type' => 'purchase_order', 'min_amount' => '500', 'permission' => 'high_value_documents.approve', 'label' => 'Director']);
    app(ApprovalLimits::class)->forgetCache();
    $this->actingAs($this->boss);
    app(DocumentWorkflow::class)->approve($po);
    expect($director->notifications()->where('type', ApprovalRequested::class)->count())->toBe(1);
});

it('approves and rejects from the phone with the desktop rules', function () {
    $po = mobilePo();
    $this->actingAs($this->boss);
    $this->get(route('mobile.approvals'))->assertOk()->assertSee($po->number);
    Livewire::test(Mobile\Approval::class, ['type' => 'purchase_order', 'id' => $po->id])->assertSee($po->number)->assertSee('Approve')
        ->set('reason', '')->call('reject')->assertHasErrors('reason')
        ->set('reason', 'Wrong vendor')->call('reject')->assertRedirect(route('mobile.approvals'));
    expect($po->fresh()->status)->toBe(DocumentStatus::DRAFT)
        ->and(Activity::query()->where('subject_id', $po->id)->where('event', 'rejected')->value('properties')['reason'])->toBe('Wrong vendor')
        ->and($this->creator->notifications()->latest()->first()->data['message'])->toContain('Wrong vendor');

    Livewire::test(Mobile\Approval::class, ['type' => 'purchase_order', 'id' => $po->id])->call('approve')->assertRedirect(route('mobile.approvals'));
    expect($po->fresh()->status)->toBe(DocumentStatus::APPROVED)->and($po->fresh()->approved_by)->toBe($this->boss->id);

    // The creator sees it but cannot act; others without permission cannot open it; unknown types 404.
    $other = mobilePo();
    Livewire::test(Mobile\Approval::class, ['type' => 'purchase_order', 'id' => $other->id])->assertSee('another user must approve')->call('approve')->assertForbidden();
    $this->actingAs(userWith(['mobile.view']));
    $this->get(route('mobile.approval', ['type' => 'purchase_order', 'id' => $other->id]))->assertForbidden();
    $this->actingAs(userWith(['purchase_orders.approve']))->get(route('mobile.approvals'))->assertForbidden(); // no phone access
    $this->actingAs($this->boss)->get(route('mobile.approval', ['type' => 'nope', 'id' => 1]))->assertNotFound();
});

it('shows only the dashboard figures the user may see', function () {
    $this->actingAs($this->boss);
    $titles = collect(app(OwnerDashboard::class)->for($this->boss))->pluck('title')->all();
    expect($titles)->toContain('Sales today', 'Sales this month', 'Customers overdue', 'Receivables', 'Payables')
        ->not->toContain('Cash and bank', 'Cheques due this week', 'Payments this month');
    $this->get(route('mobile.home'))->assertOk()->assertSee('Sales this month')->assertSee('manifest.webmanifest');
    $everything = collect(app(OwnerDashboard::class)->for(admin()))->pluck('title')->all();
    expect($everything)->toContain('Cash and bank', 'Cheques due this week', 'Payments this month', 'Receipts this month', 'Production output this month');
});

it('serves a manifest and a service worker that caches static assets only', function () {
    $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);
    expect($manifest['start_url'])->toBe('/m')->and($manifest['display'])->toBe('standalone');
    $sw = (string) file_get_contents(public_path('sw.js'));
    expect($sw)->toContain('/^\\/(build|icons)\\//')->toContain("event.request.method !== 'GET'");
});

it('uses the phone idle timeout on the phone area', function () {
    app(Settings::class)->setMany(['security.idle_minutes' => 240, 'security.mobile_idle_minutes' => 15]);
    $this->actingAs($this->boss);
    $this->get(route('mobile.home'))->assertOk();
    expect(config('session.lifetime'))->toBe(15);
    $this->get(route('dashboard'))->assertOk();
    expect(config('session.lifetime'))->toBe(240);
});
