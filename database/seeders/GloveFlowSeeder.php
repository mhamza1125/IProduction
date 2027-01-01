<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\AttributeValue;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\PtcStage;
use App\Modules\Production\Models\WageWork;
use App\Modules\Production\Services\Ptcs;
use App\Modules\Production\Services\PtcTransactions;
use App\Modules\Production\Services\WageWorks;
use App\Modules\Production\Services\Worker;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Documents\DocumentWorkflow;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Role;

/**
 * Test entries for the parts flow (Way A), for looking through on a real database:
 *   php artisan db:seed --class=GloveFlowSeeder --force
 *
 * Sets up a boxing glove made from three cut parts (palm, finger, back) in sizes, then runs
 * one order of 100 gloves (12oz) through every step with the app's own services: leather into
 * stock, three part cards (cutting by one or several people, embossing, printing, a rejection),
 * parts into stock, the glove card taking the 12oz parts at Stitching (a contractor's team),
 * finishing, gloves into stock reserved to the order, and the piece work approved by a second
 * user (team work owed to the contractor with commission).
 *
 * Everything it creates starts with "TF-" (test flow) or "(Test flow)". It runs in one
 * transaction (all or nothing) and does nothing if TF-GLOVE already exists. Take a backup first.
 */
class GloveFlowSeeder extends Seeder
{
    private User $approver;

    private CarbonInterface $day;

    public function run(): void
    {
        if (Item::query()->where('code', 'TF-GLOVE')->exists()) {
            $this->command?->warn('The test flow is already loaded (item TF-GLOVE exists). Nothing was changed.');

            return;
        }
        $admin = User::role('Admin')->where('is_active', true)->orderBy('id')->first();
        if ($admin === null) {
            throw new RuntimeException('No active Admin user found.');
        }
        Auth::guard()->setUser($admin);
        $this->approver = $this->approverFor($admin);
        $this->day = now()->startOfDay();

        DB::transaction(function () {
            [$stages, $size] = $this->setup();
            $this->runOrder($stages, $size);
        });

        $this->command?->info('Test flow loaded. Look for TF- items, the (Test flow) customer, contractor and employees, and today\'s PTCs.');
        $this->command?->info("Approvals were made by: {$this->approver->name} ({$this->approver->email}).");
    }

    /** Another Admin or Manager; else an inactive helper user that cannot sign in. */
    private function approverFor(User $admin): User
    {
        $other = User::role(['Admin', 'Manager'])->whereKeyNot($admin->id)->orderBy('id')->first();
        if ($other !== null) {
            return $other;
        }
        $helper = User::query()->firstOrCreate(['email' => 'test-flow-approver@iproduction.local'], [
            'name' => 'Test Flow Approver', 'username' => 'test-flow-approver', 'password' => bcrypt(Str::random(40)), 'is_active' => false,
        ]);
        if (Role::query()->where('name', 'Manager')->exists()) {
            $helper->assignRole('Manager');
        }

        return $helper;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $action
     * @return T
     */
    private function asApprover(Closure $action): mixed
    {
        $me = Auth::guard()->user();
        Auth::guard()->setUser($this->approver);
        try {
            return $action();
        } finally {
            Auth::guard()->setUser($me);
        }
    }

    /** @return array{0: array<string, Stage>, 1: Attribute} */
    private function setup(): array
    {
        $order = Stage::query()->max('sort_order') ?? 0;
        $stages = [];
        foreach (['Cutting', 'Embossing', 'Printing', 'Stitching', 'Finishing'] as $name) {
            $stages[$name] = Stage::query()->firstOrCreate(['name' => $name], ['sort_order' => ++$order]);
        }

        $size = Attribute::query()->firstOrCreate(['name' => 'Glove size (test flow)']);
        foreach (['10oz', '12oz'] as $i => $value) {
            AttributeValue::query()->firstOrCreate(['attribute_id' => $size->id, 'value' => $value], ['sort_order' => $i]);
        }

        $pcs = $this->unit('pcs', 'Piece', false);
        $kg = $this->unit('kg', 'Kilogram', true);
        $m = $this->unit('m', 'Metre', true);

        // Materials, with stock brought in by a posted stock adjustment (journal included).
        $leather = $this->item('TF-LEATHER', 'Glove leather (test flow)', Item::RAW_MATERIAL, $kg, buy: true);
        $thread = $this->item('TF-THREAD', 'Stitching thread (test flow)', Item::RAW_MATERIAL, $m, buy: true);
        $adjustment = StockAdjustment::query()->create([
            'number' => app(DocumentNumber::class)->next('stock_adjustment', $this->day), 'adjustment_date' => $this->day->toDateString(),
            'reason_id' => Lookup::query()->where('type', 'adjustment_reason')->value('id'), 'notes' => 'Test flow: opening stock of leather and thread',
        ]);
        foreach ([[$leather, '100', '1500'], [$thread, '1000', '5']] as [$item, $qty, $cost]) {
            $adjustment->lines()->create(['item_variant_id' => $item->variants()->value('id'), 'stage_id' => null, 'status' => 'available',
                'location_id' => Location::mainStore()->id, 'lot_id' => null, 'quantity' => $qty, 'unit_cost' => $cost]);
        }
        $this->asApprover(fn () => app(DocumentWorkflow::class)->approve($adjustment));
        app(PostStockAdjustment::class)($adjustment);

        // Parts (semi-finished, in sizes) and the glove.
        $palm = $this->sized($this->item('TF-PALM', 'Palm (test flow)', Item::SEMI_FINISHED, $pcs, make: true), $size);
        $finger = $this->sized($this->item('TF-FINGER', 'Finger (test flow)', Item::SEMI_FINISHED, $pcs, make: true), $size);
        $back = $this->sized($this->item('TF-BACK', 'Back (test flow)', Item::SEMI_FINISHED, $pcs, make: true), $size);
        $glove = $this->sized($this->item('TF-GLOVE', 'Boxing glove (test flow)', Item::FINISHED_GOOD, $pcs, make: true, sell: true, price: '2500'), $size);

        // Process flows with piece rates (employee rate; contractor rate + commission at Stitching).
        $this->flow($palm, [['Cutting', '3'], ['Embossing', '2']], $stages);
        $this->flow($finger, [['Cutting', '2']], $stages);
        $this->flow($back, [['Cutting', '3'], ['Printing', '2']], $stages);
        $this->flow($glove, [['Stitching', '40', '40', '5'], ['Finishing', '10']], $stages);

        // Material lists: leather for each part at Cutting; the glove takes one of each part
        // ("same size as product", so 12oz takes 12oz) and thread at Stitching.
        $this->materialList($palm, [[$leather, '0.12', $kg, $stages['Cutting']]]);
        $this->materialList($finger, [[$leather, '0.10', $kg, $stages['Cutting']]]);
        $this->materialList($back, [[$leather, '0.15', $kg, $stages['Cutting']]]);
        $this->materialList($glove, [[$palm, '1', $pcs, $stages['Stitching']], [$finger, '1', $pcs, $stages['Stitching']],
            [$back, '1', $pcs, $stages['Stitching']], [$thread, '2', $m, $stages['Stitching']]]);

        return [$stages, $size];
    }

    /** @param array<string, Stage> $stages */
    private function runOrder(array $stages, Attribute $size): void
    {
        // People: a contractor heading a stitching team, cutters and a finisher (wage, piece rate).
        $aslam = Contractor::query()->create(['name' => 'Aslam Stitching (Test flow)', 'kind' => 'contractor', 'is_active' => true]);
        $wage = fn (string $name, ?Contractor $head = null) => Employee::query()->create(['name' => $name.' (Test flow)', 'employee_type' => Employee::TYPE_WAGE,
            'team_contractor_id' => $head?->id, 'join_date' => $this->day->copy()->subMonth()->toDateString(), 'is_active' => true]);
        $ali = $wage('Ali Cutter');
        $bilal = $wage('Bilal Cutter');
        $kashif = $wage('Kashif Embosser');
        $sajid = $wage('Sajid Stitcher', $aslam);
        $tariq = $wage('Tariq Stitcher', $aslam);
        $nadeem = $wage('Nadeem Finisher');
        $w = fn (Employee $e) => Worker::from('employee', $e->id, null);

        // The order: 100 gloves of 12oz.
        $customer = Customer::query()->create(['name' => 'Test Customer (Test flow)', 'currency_code' => base_currency(), 'is_active' => true]);
        $glove12 = $this->variant('TF-GLOVE', '12oz');
        $order = app(SalesOrders::class)->save(null, ['customer_id' => $customer->id, 'order_date' => $this->day->toDateString(),
            'due_date' => $this->day->copy()->addWeeks(3)->toDateString(), 'customer_po_number' => 'TF-PO-1'],
            [['item_variant_id' => $glove12->id, 'quantity' => '100', 'unit_price' => '2500', 'description' => '', 'tax_rate' => '', 'due_date' => null]]);
        $order = $this->asApprover(fn () => app(DocumentWorkflow::class)->approve($order));
        /** @var SalesOrder $order */
        $orderLine = $order->lines()->sole();

        $tx = app(PtcTransactions::class);
        $leather = ItemVariant::query()->where('sku', 'TF-LEATHER')->value('id');

        // Palm card: 102 cut by two people (2 rejected), 100 embossed, into stock.
        $palm = $this->card('TF-PALM', '12oz', '102');
        $s = $this->stagesOf($palm);
        $tx->issueMaterial($palm, $s['Cutting'], $leather, '12.24', $w($ali), $this->day);
        $tx->issueStage($palm, $s['Cutting'], '60', $w($ali), $this->day);
        $tx->issueStage($palm, $s['Cutting'], '42', $w($bilal), $this->day);
        $tx->receiveStage($palm, $s['Cutting'], $w($ali), '58', '2', $this->day, 'Cut off-size');
        $tx->receiveStage($palm, $s['Cutting'], $w($bilal), '42', '0', $this->day);
        $tx->issueStage($palm, $s['Embossing'], '100', $w($kashif), $this->day);
        $tx->receiveStage($palm, $s['Embossing'], $w($kashif), '100', '0', $this->day);
        $this->finishCard($palm, '100');

        // Finger card: one cutter, into stock.
        $finger = $this->card('TF-FINGER', '12oz', '100');
        $s = $this->stagesOf($finger);
        $tx->issueMaterial($finger, $s['Cutting'], $leather, '10', $w($bilal), $this->day);
        $tx->issueStage($finger, $s['Cutting'], '100', $w($bilal), $this->day);
        $tx->receiveStage($finger, $s['Cutting'], $w($bilal), '100', '0', $this->day);
        $this->finishCard($finger, '100');

        // Back card: cut, then printed, into stock.
        $back = $this->card('TF-BACK', '12oz', '100');
        $s = $this->stagesOf($back);
        $tx->issueMaterial($back, $s['Cutting'], $leather, '15', $w($ali), $this->day);
        $tx->issueStage($back, $s['Cutting'], '100', $w($ali), $this->day);
        $tx->receiveStage($back, $s['Cutting'], $w($ali), '100', '0', $this->day);
        $tx->issueStage($back, $s['Printing'], '100', $w($kashif), $this->day);
        $tx->receiveStage($back, $s['Printing'], $w($kashif), '100', '0', $this->day);
        $this->finishCard($back, '100');

        // Glove card for the order line: the 12oz parts and thread at Stitching (Aslam's team),
        // finishing, gloves into stock reserved to the order.
        $gloveCard = $this->card('TF-GLOVE', '12oz', '100', $orderLine->id);
        $s = $this->stagesOf($gloveCard);
        foreach (['TF-PALM', 'TF-FINGER', 'TF-BACK'] as $part) {
            $tx->issueMaterial($gloveCard, $s['Stitching'], $this->variant($part, '12oz')->id, '100', $w($sajid), $this->day);
        }
        $tx->issueMaterial($gloveCard, $s['Stitching'], ItemVariant::query()->where('sku', 'TF-THREAD')->value('id'), '200', $w($sajid), $this->day);
        $tx->issueStage($gloveCard, $s['Stitching'], '60', $w($sajid), $this->day);
        $tx->issueStage($gloveCard, $s['Stitching'], '40', $w($tariq), $this->day);
        $tx->receiveStage($gloveCard, $s['Stitching'], $w($sajid), '60', '0', $this->day);
        $tx->receiveStage($gloveCard, $s['Stitching'], $w($tariq), '40', '0', $this->day);
        $tx->issueStage($gloveCard, $s['Finishing'], '100', $w($nadeem), $this->day);
        $tx->receiveStage($gloveCard, $s['Finishing'], $w($nadeem), '100', '0', $this->day);
        $this->finishCard($gloveCard, '100');

        // Piece work approved by a second user: cutters, embosser and finisher owed as wages,
        // the stitchers' work owed to Aslam (rate + commission).
        $ids = WageWork::query()->whereIn('ptc_id', [$palm->id, $finger->id, $back->id, $gloveCard->id])->where('status', 'pending')->pluck('id');
        foreach ($ids as $id) {
            $this->asApprover(fn () => app(WageWorks::class)->approve(WageWork::query()->findOrFail($id)));
        }
    }

    private function unit(string $symbol, string $name, bool $decimal): Unit
    {
        return Unit::query()->firstOrCreate(['symbol' => $symbol], ['name' => $name, 'allows_decimal' => $decimal, 'is_active' => true]);
    }

    private function item(string $code, string $name, string $type, Unit $unit, bool $buy = false, bool $make = false, bool $sell = false, ?string $price = null): Item
    {
        return Item::query()->create(['code' => $code, 'name' => $name, 'type' => $type, 'stock_unit_id' => $unit->id,
            'can_buy' => $buy, 'can_make' => $make, 'can_sell' => $sell, 'default_selling_price' => $price, 'is_active' => true]);
    }

    private function sized(Item $item, Attribute $size): Item
    {
        app(VariantGenerator::class)->generate($item, [$size->id => $size->values()->pluck('id')->all()]);

        return $item;
    }

    private function variant(string $code, string $label): ItemVariant
    {
        return ItemVariant::query()->whereHas('item', fn ($q) => $q->where('code', $code))->where('label', $label)->where('is_active', true)->sole();
    }

    /**
     * @param  list<array{0: string, 1: string, 2?: string, 3?: string}>  $steps  stage, employee rate, contractor rate, commission
     * @param  array<string, Stage>  $stages
     */
    private function flow(Item $item, array $steps, array $stages): void
    {
        $route = ProductionRoute::query()->create(['item_id' => $item->id, 'name' => 'Standard', 'is_default' => true, 'is_active' => true]);
        foreach ($steps as $i => $step) {
            $route->stages()->create(['stage_id' => $stages[$step[0]]->id, 'sequence' => $i + 1, 'wage_rate' => $step[1],
                'contractor_rate' => $step[2] ?? null, 'contractor_commission' => $step[3] ?? null]);
        }
    }

    /** @param list<array{0: Item, 1: string, 2: Unit, 3: Stage}> $lines */
    private function materialList(Item $item, array $lines): void
    {
        $bom = app(BomService::class)->newVersion($item);
        foreach ($lines as $i => [$component, $qty, $unit, $stage]) {
            $bom->lines()->create(['component_item_id' => $component->id, 'quantity' => $qty, 'unit_id' => $unit->id,
                'wastage_percent' => 0, 'stage_id' => $stage->id, 'sort_order' => $i]);
        }
        $this->asApprover(fn () => app(BomService::class)->approve($bom));
    }

    private function card(string $code, string $size, string $qty, ?int $orderLineId = null): Ptc
    {
        $variant = $this->variant($code, $size);
        $route = ProductionRoute::query()->where('item_id', $variant->item_id)->where('is_default', true)->firstOrFail();
        $ptc = app(Ptcs::class)->save(null, ['item_variant_id' => $variant->id, 'planned_qty' => $qty, 'route_id' => $route->id,
            'sales_order_line_id' => $orderLineId, 'start_date' => $this->day->toDateString(), 'notes' => 'Test flow']);

        return $this->asApprover(fn () => app(Ptcs::class)->approve($ptc));
    }

    /** @return array<string, PtcStage> */
    private function stagesOf(Ptc $ptc): array
    {
        return $ptc->stages()->with('stage')->get()->keyBy(fn (PtcStage $s) => $s->stage->name)->all();
    }

    /** Good pieces of the last stage into stock, then complete the card. */
    private function finishCard(Ptc $ptc, string $qty): void
    {
        app(PtcTransactions::class)->release($ptc, $qty, $this->day);
        app(Ptcs::class)->complete($ptc->fresh());
    }
}
