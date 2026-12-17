<?php

namespace App\Modules\Sales;

use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Core\Services\CustomFields;
use App\Modules\People\Models\Customer;
use App\Modules\Purchasing\Actions\PostGoodsReceipt;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Services\QualityInspections;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Printing\ProformaTemplate;
use App\Modules\Sales\Services\CreditControl;
use App\Modules\Sales\Services\Planning;
use App\Modules\Sales\Services\ReceiptReservations;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use App\Support\Printing\Templates\PrintTemplates;
use Illuminate\Support\Facades\DB;

/**
 * Sales (Module 5, later Module 9): sales orders and planning.
 */
class SalesServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Sales';
    }

    public function required(): bool
    {
        return false;
    }

    public function register(): void
    {
        parent::register();

        $this->app->singleton(SalesOrders::class);
        $this->app->singleton(Planning::class);
        $this->app->singleton(CreditControl::class);
    }

    /** @return array<string, string> route => label for the Settings tabs */
    public function settingsTabs(): array
    {
        return ['sales.settings.credit' => 'Credit control'];
    }

    public function boot(): void
    {
        parent::boot();
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();
        // Print templates (Y2).
        PrintTemplates::register(ProformaTemplate::class);
        // Custom fields (Y1).
        CustomFields::register('sales_order', 'Sales orders', SalesOrder::class);

        Customer::whenUsed('sales.orders', fn (Customer $c) => SalesOrder::query()->where('customer_id', $c->id)->exists());
        ItemVariant::whenUsed('sales.lines', fn (ItemVariant $v) => SalesOrderLine::query()->where('item_variant_id', $v->id)->exists());
        Item::whenUsed('sales.lines', fn (Item $i) => SalesOrderLine::query()->whereIn('item_variant_id', $i->variants()->withTrashed()->select('id'))->exists());
        Customer::whenUsed('sales.quotations', fn (Customer $c) => DB::table('quotations')->where('customer_id', $c->id)->exists());
        ItemVariant::whenUsed('sales.quotation_lines', fn (ItemVariant $v) => DB::table('quotation_lines')->where('item_variant_id', $v->id)->exists());

        if ($this->app->runningInConsole()) {
            $this->commands([Console\ExpireQuotations::class]);
        }

        // Credit check when a sales order is approved (P10).
        DocumentWorkflow::beforeApprove('sales.credit', function ($doc) {
            if ($doc instanceof SalesOrder) {
                app(CreditControl::class)->check($doc->customer()->firstOrFail(), (string) $doc->total, "{$doc->number} approval", $doc->id);
            }
        });

        // Finished goods bought for an order are reserved to it when they arrive.
        PostGoodsReceipt::after('sales.reserve', fn (GoodsReceipt $grn) => app(ReceiptReservations::class)($grn));
        QualityInspections::afterInspection('sales.reserve', fn (QualityInspection $inspection) => app(ReceiptReservations::class)->afterInspection($inspection));
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('sales_orders', 'Sales orders', [...PermissionSet::DOCUMENT, 'override'], 'Sales'),
            new PermissionSet('planning', 'Planning', ['view', 'create'], 'Sales'),
            new PermissionSet('quotations', 'Quotations', ['view', 'create', 'edit', 'delete', 'print', 'export'], 'Sales'),
            // Approve orders and deliveries for customers on credit hold (with a reason).
            new PermissionSet('credit', 'Credit hold', ['override'], 'Sales'),
        ];
    }

    public function documentTypes(): array
    {
        return [new DocumentType('sales_order', 'Sales Order', 'SO', table: 'sales_orders'), new DocumentType('quotation', 'Quotation', 'QT', table: 'quotations')];
    }

    public function navigation(): array
    {
        return [
            new NavItem('Sales Orders', 'sales.orders.index', 'document', 'sales_orders.view', 'Sales', 110, 'sales.orders.*'),
            new NavItem('Quotations', 'sales.quotations.index', 'clipboard', 'quotations.view', 'Sales', 105, 'sales.quotations.*'),
            new NavItem('Planning', 'sales.planning', 'calendar', 'planning.view', 'Sales', 120),
        ];
    }
}
