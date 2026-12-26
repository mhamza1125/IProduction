<?php

namespace App\Modules\Purchasing;

use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Services\CustomFields;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Services\BudgetControl;
use App\Modules\Finance\Services\Payables;
use App\Modules\People\Models\Vendor;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Printing\GoodsReceiptTemplate;
use App\Modules\Purchasing\Printing\PurchaseOrderTemplate;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\Tolerance;
use App\Support\Decimal;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Purchasing (Module 6): purchase orders, goods receipts, vendor bills and
 * purchase returns. Vendor payments are in Finance.
 */
class PurchasingServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Purchasing';
    }

    public function required(): bool
    {
        return false;
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(PurchaseOrders::class);
        $this->app->singleton(Tolerance::class);
    }

    public function boot(): void
    {
        // An account charged on a vendor bill line (even a draft) can only be deactivated.
        GlAccount::whenUsed('purchasing.bill_lines', fn (GlAccount $a) => DB::table('vendor_bill_lines')->where('gl_account_id', $a->id)->exists());

        // Budgets (X6): each expense line of a vendor bill against its account's budget.
        BudgetControl::source(VendorBill::class, fn (Model $b) => VendorBill::query()->whereKey($b->getKey())->firstOrFail()->lines()->whereNotNull('gl_account_id')->get()
            ->groupBy('gl_account_id')->map(fn ($g, $id) => [(int) $id, Decimal::sum($g->pluck('amount')->map(fn ($a) => (string) $a)->all())])->values()->all());

        parent::boot();
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();
        // Print templates (Y2).
        PrintTemplates::register(PurchaseOrderTemplate::class);
        PrintTemplates::register(GoodsReceiptTemplate::class);
        // Custom fields (Y1).
        CustomFields::register('purchase_order', 'Purchase orders', PurchaseOrder::class);

        // Budgets (X6): purchase orders are checked against the purchases budget account, when one is set.
        BudgetControl::source(PurchaseOrder::class, fn ($po) => [app(Settings::class)->get('finance.budget_purchase_account'), (string) $po->getAttribute('total')]);
        Vendor::whenUsed('purchasing.orders', fn (Vendor $v) => PurchaseOrder::query()->where('vendor_id', $v->id)->exists());
        ItemVariant::whenUsed('purchasing.lines', fn (ItemVariant $v) => PurchaseOrderLine::query()->where('item_variant_id', $v->id)->exists());
        Item::whenUsed('purchasing.lines', fn (Item $i) => PurchaseOrderLine::query()->whereIn('item_variant_id', $i->variants()->withTrashed()->select('id'))->exists());
        ItemVariant::whenUsed('purchasing.other_lines', fn (ItemVariant $v) => DB::table('purchase_requisition_lines')->where('item_variant_id', $v->id)->exists()
            || DB::table('quality_inspections')->where('item_variant_id', $v->id)->exists());
        Lookup::whenUsed('purchasing.lookup', fn (Lookup $l) => DB::table('purchase_requisitions')->where('department_id', $l->id)->exists()
            || DB::table('goods_receipt_lines')->where('reject_reason_id', $l->id)->exists());

        Payables::register('purchasing.landed_costs', fn (Model $payee) => $payee instanceof Vendor
            ? LandedCost::query()->where('vendor_id', $payee->id)->whereNull('money_account_id')->whereNotNull('posted_at')->whereColumn('paid_amount', '<', 'total')->orderBy('cost_date')->get()
            : collect());
        Payables::register('purchasing.bills', fn (Model $payee) => $payee instanceof Vendor
            ? VendorBill::query()->where('vendor_id', $payee->id)->whereNotNull('posted_at')->whereColumn('paid_amount', '<', 'total')->orderBy('bill_date')->get()
            : collect());
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('purchase_requisitions', 'Purchase requisitions', ['view', 'create', 'edit', 'delete', 'approve', 'cancel', 'export'], 'Purchasing'),
            new PermissionSet('purchase_orders', 'Purchase orders', PermissionSet::DOCUMENT, 'Purchasing'),
            new PermissionSet('quality_inspections', 'Quality inspections (create = record a result, edit = setup)', ['view', 'create', 'edit', 'export'], 'Purchasing'),
            new PermissionSet('goods_receipts', 'Goods receipts', [...PermissionSet::DOCUMENT, 'override'], 'Purchasing'),
            new PermissionSet('vendor_bills', 'Vendor bills', [...PermissionSet::DOCUMENT, 'override'], 'Purchasing'),
            new PermissionSet('purchase_returns', 'Purchase returns', PermissionSet::DOCUMENT, 'Purchasing'),
            new PermissionSet('debit_notes', 'Vendor debit notes', PermissionSet::DOCUMENT, 'Purchasing'),
            new PermissionSet('landed_costs', 'Landed costs (purchase charges)', PermissionSet::DOCUMENT, 'Purchasing'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('purchase_requisition', 'Purchase Requisition', 'REQ', table: 'purchase_requisitions'),
            new DocumentType('purchase_order', 'Purchase Order', 'PO', table: 'purchase_orders'),
            new DocumentType('goods_receipt', 'Goods Receipt', 'GRN', table: 'goods_receipts'),
            new DocumentType('vendor_bill', 'Vendor Bill', 'BILL', table: 'vendor_bills'),
            new DocumentType('purchase_return', 'Purchase Return', 'PR', table: 'purchase_returns'),
            new DocumentType('debit_note', 'Debit Note', 'DBN', table: 'debit_notes'),
            new DocumentType('landed_cost', 'Landed Cost', 'LC', table: 'landed_costs'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Requisitions', 'purchasing.requisitions.index', 'list', 'purchase_requisitions.view', 'Purchasing', 205, 'purchasing.requisitions.*'),
            new NavItem('Purchase Orders', 'purchasing.orders.index', 'clipboard', 'purchase_orders.view', 'Purchasing', 210, 'purchasing.orders.*'),
            new NavItem('Goods Receipts', 'purchasing.receipts.index', 'inbox', 'goods_receipts.view', 'Purchasing', 220, 'purchasing.receipts.*'),
            new NavItem('Quality Inspections', 'purchasing.inspections.index', 'check', 'quality_inspections.view', 'Purchasing', 225, 'purchasing.inspections.*'),
            new NavItem('Vendor Bills', 'purchasing.bills.index', 'document', 'vendor_bills.view', 'Purchasing', 230, 'purchasing.bills.*'),
            new NavItem('Debit Notes', 'purchasing.debit-notes.index', 'arrow-uturn-left', 'debit_notes.view', 'Purchasing', 235, 'purchasing.debit-notes.*'),
            new NavItem('Purchase Returns', 'purchasing.returns.index', 'arrow-uturn-left', 'purchase_returns.view', 'Purchasing', 240, 'purchasing.returns.*'),
            new NavItem('Landed Costs', 'purchasing.landed-costs.index', 'truck', 'landed_costs.view', 'Purchasing', 250, 'purchasing.landed-costs.*'),
        ];
    }
}
