<?php

namespace App\Modules\Production;

use App\Models\User;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Core\Services\ApprovalInbox;
use App\Modules\Core\Services\CustomFields;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Actions\PostMaterialProcess;
use App\Modules\Production\Models\ContractorJob;
use App\Modules\Production\Models\ContractorJobLine;
use App\Modules\Production\Models\MaterialProcess;
use App\Modules\Production\Models\MaterialProcessLine;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\PtcTransaction;
use App\Modules\Production\Models\WageWork;
use App\Modules\Production\Services\ContractorJobs;
use App\Modules\Production\Services\ProductionAccounting;
use App\Modules\Production\Services\PtcCosting;
use App\Modules\Production\Services\Ptcs;
use App\Modules\Production\Services\PtcTransactions;
use App\Modules\Production\Services\Rejections;
use App\Modules\Production\Services\WageWorks;
use App\Modules\Purchasing\Models\LandedCost;
use App\Modules\Purchasing\Services\LandedCosts;
use App\Support\Barcodes\Labels;
use App\Support\Barcodes\ScanLookup;
use App\Support\Format;
use App\Support\Modules\DocumentType;
use App\Support\Modules\ModuleServiceProvider;
use App\Support\Modules\NavItem;
use App\Support\Modules\PermissionSet;
use Illuminate\Support\Facades\DB;

/**
 * Production (specification, Modules 7 and 8): PTCs, child and merged PTCs,
 * wage work, contractor jobs, material processing and rejections.
 */
class ProductionServiceProvider extends ModuleServiceProvider
{
    public function name(): string
    {
        return 'Production';
    }

    public function required(): bool
    {
        return false;
    }

    public function register(): void
    {
        parent::register();

        foreach ([PtcCosting::class, ProductionAccounting::class, WageWorks::class, Rejections::class, PtcTransactions::class, Ptcs::class, ContractorJobs::class, PostMaterialProcess::class] as $service) {
            $this->app->singleton($service);
        }
    }

    public function boot(): void
    {
        parent::boot();
        // Records shown on customer / vendor / employee / contractor profiles.
        Profile\Sections::register();
        // Custom fields (Y1).
        CustomFields::register('ptc', 'PTCs', Ptc::class);

        // Labels and scanning (P14): job cards by PTC number.
        Labels::entity('ptc', 'Job cards (PTCs)', ['number' => 'PTC number', 'item' => 'Item', 'quantity' => 'Planned quantity'],
            fn (array $ids) => Ptc::query()->with('variant')->whereIn('id', $ids)->get()->map(fn ($p) => ['code' => (string) $p->number,
                'values' => ['number' => (string) $p->number, 'item' => $p->variant->fullLabel(), 'quantity' => Format::qty((string) $p->planned_qty)]])->all(),
            'ptcs.view', 'production');
        ScanLookup::register('production.ptc', function (string $code) {
            $p = Ptc::query()->where('number', $code)->first();

            return $p ? ['type' => 'ptc', 'id' => $p->id, 'label' => $p->number, 'variant_id' => $p->item_variant_id] : null;
        });

        ItemVariant::whenUsed('production.variant', fn (ItemVariant $v) => Ptc::query()->where('item_variant_id', $v->id)->exists()
            || PtcTransaction::query()->where('item_variant_id', $v->id)->exists()
            || ContractorJobLine::query()->where('item_variant_id', $v->id)->exists()
            || MaterialProcessLine::query()->where('item_variant_id', $v->id)->exists());
        Item::whenUsed('production.item', fn (Item $i) => Ptc::query()->whereIn('item_variant_id', $i->variants()->withTrashed()->select('id'))->exists());
        ProductionRoute::whenUsed('production.route', fn (ProductionRoute $r) => Ptc::query()->where('route_id', $r->id)->exists());
        Employee::whenUsed('production.employee', fn (Employee $e) => PtcTransaction::query()->where('employee_id', $e->id)->exists() || WageWork::query()->where('employee_id', $e->id)->exists());
        Contractor::whenUsed('production.contractor', fn (Contractor $c) => ContractorJob::query()->where('contractor_id', $c->id)->exists()
            || PtcTransaction::query()->where('contractor_id', $c->id)->exists() || MaterialProcess::query()->where('contractor_id', $c->id)->exists()
            || WageWork::query()->where('paid_to_contractor_id', $c->id)->exists());
        ItemVariant::whenUsed('production.variant.materials', fn (ItemVariant $v) => DB::table('ptc_materials')->where('item_variant_id', $v->id)->exists()
            || DB::table('contractor_job_materials')->where('item_variant_id', $v->id)->exists());
        Item::whenUsed('production.item.rates', fn (Item $i) => DB::table('worker_rates')->where('item_id', $i->id)->exists());

        // Landed cost on a material lot: PTCs still holding that material take their share.
        LandedCosts::afterLotCost('production.held_material', fn (int $lotId, string $perUnit, LandedCost $doc) => app(PtcCosting::class)
            ->addLandedCost($lotId, $perUnit, $doc, "Landed cost {$doc->number}"));

        // Pending piece work shows in "Awaiting your approval" for people who may approve it.
        app(ApprovalInbox::class)->register('production.piece_work', fn (User $user) => [
            'label' => 'Piece work', 'url' => route('production.wage-work'),
            'count' => $user->can('wage_work.approve')
                ? WageWork::query()->where('status', 'pending')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id))->count()
                : 0,
        ]);
    }

    public function permissions(): array
    {
        return [
            new PermissionSet('ptcs', 'PTCs', [...PermissionSet::DOCUMENT, 'override'], 'Production'),
            new PermissionSet('production_transactions', 'Stage transactions', ['view', 'create', 'export'], 'Production'),
            new PermissionSet('wage_work', 'Piece work (wages and contractors)', ['view', 'create', 'approve', 'override', 'print', 'export'], 'Production'),
            new PermissionSet('contractor_jobs', 'Contractor jobs', PermissionSet::DOCUMENT, 'Production'),
            new PermissionSet('material_processes', 'Material processing', PermissionSet::DOCUMENT, 'Production'),
            new PermissionSet('rejections', 'Rejections', [...PermissionSet::DOCUMENT], 'Production'),
            new PermissionSet('worker_rates', 'Worker rates', ['view', 'create', 'edit', 'delete', 'export'], 'Production'),
        ];
    }

    public function documentTypes(): array
    {
        return [
            new DocumentType('ptc', 'PTC', 'PTC', table: 'ptcs'),
            new DocumentType('contractor_job', 'Contractor Job', 'CJ', table: 'contractor_jobs'),
            new DocumentType('material_process', 'Material Processing', 'MP', table: 'material_processes'),
            new DocumentType('rejection', 'Rejection', 'REJ', approvable: false, table: 'rejections'),
            new DocumentType('rejection_decision', 'Rejection Decision', 'RD', table: 'rejection_decisions'),
        ];
    }

    public function navigation(): array
    {
        return [
            new NavItem('PTCs', 'production.ptcs.index', 'cog', 'ptcs.view', 'Production', 200, 'production.ptcs.*'),
            new NavItem('Contractor Jobs', 'production.jobs.index', 'users', 'contractor_jobs.view', 'Production', 210, 'production.jobs.*'),
            new NavItem('Material Processing', 'production.processes.index', 'arrows', 'material_processes.view', 'Production', 220, 'production.processes.*'),
            new NavItem('Rejections', 'production.rejections.index', 'shield', 'rejections.view', 'Production', 230, 'production.rejections.*'),
            new NavItem('Piece Work', 'production.wage-work', 'clock', 'wage_work.view', 'Production', 240),
            new NavItem('Worker Rates', 'production.worker-rates', 'currency', 'worker_rates.view', 'Production', 250),
        ];
    }
}
