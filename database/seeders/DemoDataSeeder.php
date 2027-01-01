<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalog\Models\Attribute;
use App\Modules\Catalog\Models\Item;
use App\Modules\Catalog\Models\ItemVariant;
use App\Modules\Catalog\Models\ProductionRoute;
use App\Modules\Catalog\Services\BomService;
use App\Modules\Catalog\Services\VariantGenerator;
use App\Modules\Core\Console\SyncPermissions;
use App\Modules\Core\Models\ApprovalLevel;
use App\Modules\Core\Models\CustomField;
use App\Modules\Core\Models\Lookup;
use App\Modules\Core\Models\Stage;
use App\Modules\Core\Models\Unit;
use App\Modules\Core\Services\CustomFields;
use App\Modules\Core\Services\DocumentNumber;
use App\Modules\Core\Services\Settings;
use App\Modules\Delivery\Models\Delivery;
use App\Modules\Delivery\Models\Invoice;
use App\Modules\Delivery\Services\CreditNotes;
use App\Modules\Delivery\Services\Deliveries;
use App\Modules\Delivery\Services\DeliveryReturns;
use App\Modules\Delivery\Services\Invoices;
use App\Modules\Delivery\Services\Packing;
use App\Modules\Finance\Actions\PostPayment;
use App\Modules\Finance\Models\Asset;
use App\Modules\Finance\Models\BudgetLine;
use App\Modules\Finance\Models\Dimension;
use App\Modules\Finance\Models\DimensionValue;
use App\Modules\Finance\Models\GlAccount;
use App\Modules\Finance\Models\MoneyAccount;
use App\Modules\Finance\Models\Payment;
use App\Modules\Finance\Services\BankReconciliations;
use App\Modules\Finance\Services\Budgets;
use App\Modules\Finance\Services\CashClosings;
use App\Modules\Finance\Services\Depreciation;
use App\Modules\Finance\Services\Dimensions;
use App\Modules\Finance\Services\ExchangeRates;
use App\Modules\Finance\Services\FxRevaluation;
use App\Modules\Finance\Services\Ledgers;
use App\Modules\Finance\Services\MoneyAccounts;
use App\Modules\Finance\Services\MoneyMovements;
use App\Modules\Finance\Services\Receipts;
use App\Modules\Finance\Services\TaxSetup;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Models\Location;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Opening\Services\Openings;
use App\Modules\Payroll\Models\AttendanceDevice;
use App\Modules\Payroll\Models\BankFileTemplate;
use App\Modules\Payroll\Models\Holiday;
use App\Modules\Payroll\Models\LeaveType;
use App\Modules\Payroll\Models\PayrollLine;
use App\Modules\Payroll\Models\Shift;
use App\Modules\Payroll\Services\Attendance;
use App\Modules\Payroll\Services\AttendanceDevices;
use App\Modules\Payroll\Services\Leave;
use App\Modules\Payroll\Services\LoansAndAdvances;
use App\Modules\Payroll\Services\PayComponents;
use App\Modules\Payroll\Services\PayrollPolicies;
use App\Modules\Payroll\Services\Payrolls;
use App\Modules\Payroll\Services\ProvidentFund;
use App\Modules\Payroll\Services\Settlements;
use App\Modules\Payroll\Services\Statutory;
use App\Modules\People\Models\Contractor;
use App\Modules\People\Models\Customer;
use App\Modules\People\Models\Employee;
use App\Modules\People\Models\SalaryRevision;
use App\Modules\People\Models\Vendor;
use App\Modules\People\Services\SalaryHistory;
use App\Modules\Production\Actions\PostMaterialProcess;
use App\Modules\Production\Models\Ptc;
use App\Modules\Production\Models\Rejection;
use App\Modules\Production\Models\WageWork;
use App\Modules\Production\Models\WorkerRate;
use App\Modules\Production\Services\ContractorJobs;
use App\Modules\Production\Services\Ptcs;
use App\Modules\Production\Services\PtcTransactions;
use App\Modules\Production\Services\Rejections;
use App\Modules\Production\Services\WageWorks;
use App\Modules\Production\Services\Worker;
use App\Modules\Purchasing\Actions\PostGoodsReceipt;
use App\Modules\Purchasing\Actions\PostPurchaseReturn;
use App\Modules\Purchasing\Actions\PostVendorBill;
use App\Modules\Purchasing\Models\GoodsReceipt;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\QualityInspection;
use App\Modules\Purchasing\Models\VendorBill;
use App\Modules\Purchasing\Services\DebitNotes;
use App\Modules\Purchasing\Services\LandedCosts;
use App\Modules\Purchasing\Services\PurchaseOrders;
use App\Modules\Purchasing\Services\PurchaseRequisitions;
use App\Modules\Purchasing\Services\QualityInspections;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\Quotations;
use App\Modules\Sales\Services\SalesOrders;
use App\Support\Decimal;
use App\Support\Documents\Document;
use App\Support\Documents\DocumentWorkflow;
use App\Support\Documents\Reversals;
use App\Support\Printing\Templates\PrintTemplates;
use App\Support\Regional\PackField;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Sample company for viewing and testing the software locally. Not part of
 * DatabaseSeeder, so it never reaches a real deployment:
 *
 *   php artisan db:seed --class=DemoDataSeeder
 *
 * Documents go through the real services and posting actions, so stock,
 * journals and ledgers agree. Everything runs in one transaction: a failure
 * leaves the database as it was. Strict mode stays on, so a missing eager load
 * in a service fails here exactly as it would on screen
 * (tests/Feature/Foundation/DemoDataTest.php runs this seeder and opens every page).
 */
class DemoDataSeeder extends Seeder
{
    public const PASSWORD = 'Demo@12345';

    private const USERS = [
        'manager@demo.test' => ['Maria Manager', 'Manager'],
        'sales@demo.test' => ['Sana Sales', 'Sales'],
        'purchase@demo.test' => ['Pervez Purchase', 'Purchase'],
        'store@demo.test' => ['Salman Store', 'Store'],
        'production@demo.test' => ['Parveen Production', 'Production'],
        'accountant@demo.test' => ['Asif Accountant', 'Accountant'],
        'hr@demo.test' => ['Hina HR', 'HR'],
    ];

    private DocumentWorkflow $workflow;

    private DocumentNumber $numbers;

    /** The demo manager approves what the admin creates: nobody approves their own documents. */
    private ?User $approver = null;

    /** @var array<string, ItemVariant> */
    private array $variants = [];

    /** @var array<string, Item> */
    private array $items = [];

    /** @var array<string, ProductionRoute> */
    private array $routes = [];

    /** @var array<string, Customer> */
    private array $customers = [];

    /** @var array<string, Vendor> */
    private array $vendors = [];

    /** @var array<string, Employee> */
    private array $employees = [];

    /** @var array<string, Contractor> */
    private array $contractors = [];

    /** @var array<string, MoneyAccount> */
    private array $money = [];

    /** @var array<string, SalesOrder> */
    private array $orders = [];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must not be loaded in production.');
        }

        if (User::query()->where('email', array_key_first(self::USERS))->exists()) {
            $this->command?->warn('Demo data is already loaded. Nothing was changed.');

            return;
        }

        $admin = User::role(SyncPermissions::ADMIN)->orderBy('id')->first();
        if ($admin === null) {
            throw new RuntimeException('Run the base seeders first: php artisan db:seed');
        }

        // Services read auth() for permissions and created_by.
        Auth::guard()->setUser($admin);
        $this->workflow = app(DocumentWorkflow::class);
        $this->numbers = app(DocumentNumber::class);

        DB::transaction(function () {
            $this->seedUsers();
            $this->seedCompany();
            $this->seedParties();
            $this->seedItems();
            $this->seedMoney();
            $this->seedPurchasing();
            $this->seedSalesOrders();
            $this->seedProduction();
            $this->seedDeliveries();
            $this->seedFinance();
            $this->seedPayrollSetup();
            $this->seedPayroll();
            $this->seedExtras();
            $this->seedStandards();
            $this->seedRemainingScreens();
        });

        $this->command?->info('Demo data loaded. Every demo user has the password: '.self::PASSWORD);
        $this->command?->table(['Email', 'Role'], collect(self::USERS)->map(fn ($u, $email) => [$email, $u[1]])->values()->all());
    }

    /**
     * @template T of Model&Document
     *
     * @param  T  $document
     * @return T
     */
    private function approve(Model&Document $document): Model&Document
    {
        return $this->asApprover(fn () => $this->workflow->approve($document));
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
        Auth::guard()->setUser($this->approver ??= User::query()->where('email', 'manager@demo.test')->firstOrFail());
        try {
            return $action();
        } finally {
            if ($me !== null) {
                Auth::guard()->setUser($me);
            }
        }
    }

    private function seedUsers(): void
    {
        foreach (self::USERS as $email => [$name, $role]) {
            User::query()->create(['name' => $name, 'email' => $email, 'password' => self::PASSWORD, 'is_active' => true])->assignRole($role);
        }
    }

    private function seedCompany(): void
    {
        $settings = app(Settings::class);
        if ($settings->get('company.name') === 'My Company') {
            $settings->setMany([
                'company.name' => 'Demo Sports Industries (Pvt) Ltd',
                'company.address' => 'Plot 12, Small Industrial Estate, Sialkot',
                'company.phone' => '+92 52 0000000',
                'company.email' => 'info@demo.test',
                // Pack-aware: sample values for whatever identifiers the active country pack defines.
                'company.tax_ids' => self::samples(regional()->pack()->taxIdFields('company'), ['ntn' => '0000000-0']),
                'company.rex_number' => 'PKREXPK0000000000',
                'company.bank_details' => "Meezan Bank, Sialkot Branch\nAccount title: Demo Sports Industries (Pvt) Ltd\nIBAN: PK00 MEZN 0000 0000 0000 0000\nSWIFT: MEZNPKKA",
                'company.origin_statement' => 'The exporter of the products covered by this document (REX No {rex}) declares that, except where otherwise clearly indicated, these products are of {country} preferential origin according to the rules of origin of the Generalised System of Preferences of the European Union.',
            ]);
        }

        foreach ([
            'department' => ['Production', 'Stores', 'Accounts', 'Sales', 'Human Resources'],
            'designation' => ['Supervisor', 'Cutter', 'Stitcher', 'Packer', 'Accounts Officer', 'Store Keeper'],
            'item_category' => ['Leather', 'Fabric', 'Trims', 'Packaging', 'Ball Components', 'Gloves', 'Balls'],
        ] as $type => $names) {
            foreach ($names as $i => $name) {
                Lookup::query()->firstOrCreate(['type' => $type, 'name' => $name], ['sort_order' => $i * 10]);
            }
        }

        foreach (['Cutting' => 5, 'Packing' => 100] as $name => $order) {
            Stage::query()->firstOrCreate(['name' => $name], ['sort_order' => $order]);
        }
    }

    private function seedParties(): void
    {
        foreach ([
            'northfield' => ['Northfield Sports Inc', 'USD', 'United States', 'orders@northfield.demo.test', 'Net 30', 'FOB', 'Karachi', 'New York'],
            'rheinland' => ['Rheinland Sportartikel GmbH', 'EUR', 'Germany', 'einkauf@rheinland.demo.test', 'Net 45', 'CIF', 'Hamburg', 'Hamburg'],
            'albion' => ['Albion Fight Gear Ltd', 'GBP', 'United Kingdom', 'buying@albion.demo.test', 'Net 30', 'FOB', 'Karachi', 'Felixstowe'],
            'gulf' => ['Gulf Athletics Trading LLC', 'AED', 'United Arab Emirates', 'sales@gulf.demo.test', 'Advance', 'CFR', 'Jebel Ali', 'Jebel Ali'],
            'lahore' => ['Lahore Sports Mart', base_currency(), 'Pakistan', 'lahore@sportsmart.demo.test', 'Net 15', null, null, null],
        ] as $key => [$name, $currency, $country, $email, $terms, $incoterm, $place, $port]) {
            $this->customers[$key] = Customer::query()->create(['name' => $name, 'currency_code' => $currency, 'country' => $country, 'email' => $email, 'payment_terms' => $terms,
                'default_incoterm' => $incoterm, 'default_incoterm_place' => $place, 'default_port_of_discharge' => $port, 'is_active' => true]);
        }
        Customer::query()->create(['name' => 'Old Trading Co (inactive)', 'currency_code' => 'USD', 'country' => 'Canada', 'is_active' => false]);

        foreach ([
            'leather' => ['Sialkot Leather Traders', 'Imran Butt'],
            'trims' => ['Punjab Thread and Trims', 'Bilal Ahmed'],
            'balls' => ['Ball Components Co', 'Usman Ghani'],
            'utility' => ['City Power Services', 'Billing Desk'],
            'cargo' => ['Fast Cargo Transport', 'Dispatch Desk'],
        ] as $key => [$name, $contact]) {
            $this->vendors[$key] = Vendor::query()->create(['name' => $name, 'contact_person' => $contact, 'phone' => '+92 300 0000000', 'payment_terms' => 'Net 30', 'is_active' => true]);
        }

        // A contractor leading a stitching team (labour plus commission) and a maker (an outside workshop on its own rate).
        foreach ([
            'stitching' => ['Rafiq Stitching Unit', ['Stitching'], 'contractor'],
            'balls' => ['Yaqoob Ball Workshop', ['Ball Stitching'], 'maker'],
        ] as $key => [$name, $work, $kind]) {
            $this->contractors[$key] = Contractor::query()->create(['name' => $name, 'kind' => $kind, 'phone' => '+92 321 0000000', 'work_types' => $work, 'is_active' => true]);
        }

        $department = fn (string $name) => Lookup::query()->where('type', 'department')->where('name', $name)->value('id');
        $designation = fn (string $name) => Lookup::query()->where('type', 'designation')->where('name', $name)->value('id');

        foreach ([
            'supervisor' => ['Tariq Mehmood', Employee::TYPE_SALARY, '120000', 'Production', 'Supervisor'],
            'cutter' => ['Nadeem Akhtar', Employee::TYPE_SALARY, '65000', 'Production', 'Cutter'],
            'packer' => ['Shahid Iqbal', Employee::TYPE_SALARY, '50000', 'Production', 'Packer'],
            'storekeeper' => ['Waseem Abbas', Employee::TYPE_SALARY, '55000', 'Stores', 'Store Keeper'],
            'clerk' => ['Rizwan Saeed', Employee::TYPE_SALARY, '75000', 'Accounts', 'Accounts Officer'],
            'stitcher' => ['Karim Baksh', Employee::TYPE_WAGE, null, 'Production', 'Stitcher'],
            'stitcher2' => ['Javed Hussain', Employee::TYPE_WAGE, null, 'Production', 'Stitcher'],
            // Daily wage (P23): paid the daily rate for each day present.
            'helper' => ['Zahid Hussain', Employee::TYPE_DAILY, '1500', 'Production', 'Packer'],
        ] as $key => [$name, $type, $rate, $dept, $title]) {
            $this->employees[$key] = Employee::query()->create([
                'name' => $name, 'employee_type' => $type, 'join_date' => '2024-03-01',
                'department_id' => $department($dept), 'designation_id' => $designation($title), 'phone' => '+92 333 0000000', 'is_active' => true,
            ]);
            // Pay rates live in the pay history (P23), from the joining date.
            if (($basis = SalaryHistory::basisFor($type)) !== null) {
                app(SalaryHistory::class)->add($this->employees[$key], $basis, (string) $rate, Carbon::parse('2024-03-01'), 'Starting rate');
            }
        }
        // A yearly increment that took effect in July.
        app(SalaryHistory::class)->add($this->employees['cutter'], SalaryRevision::MONTHLY, '70000', Carbon::parse('2026-07-01'), 'Annual increment');
    }

    private function seedItems(): void
    {
        $category = fn (string $name) => Lookup::query()->where('type', 'item_category')->where('name', $name)->value('id');
        $unit = fn (string $symbol) => Unit::query()->where('symbol', $symbol)->value('id');

        foreach ([
            'leather' => ['RM-LEA', 'Cow Leather', 'kg', 'Leather', '1800', '100'],
            'lining' => ['RM-LIN', 'Lining Fabric', 'm', 'Fabric', '350', '150'],
            'thread' => ['RM-THR', 'Polyester Thread Cone', 'pcs', 'Trims', '220', '30'],
            'velcro' => ['RM-VEL', 'Velcro Strap', 'm', 'Trims', '60', '100'],
            'carton' => ['RM-CTN', 'Export Carton', 'pcs', 'Packaging', '120', '50'],
            'panel' => ['RM-PAN', 'Ball Panel', 'pcs', 'Ball Components', '18', '2000'],
            'bladder' => ['RM-BLD', 'Latex Bladder', 'pcs', 'Ball Components', '95', '100'],
        ] as $key => [$code, $name, $symbol, $cat, $cost, $min]) {
            $this->items[$key] = Item::query()->create([
                'code' => $code, 'name' => $name, 'type' => Item::RAW_MATERIAL, 'stock_unit_id' => $unit($symbol), 'category_id' => $category($cat),
                'default_purchase_cost' => $cost, 'min_stock' => $min, 'can_buy' => true, 'is_active' => true,
            ]);
            $this->variants[$key] = $this->items[$key]->variants()->firstOrFail();
        }

        foreach ([
            'boxing' => ['FG-BOX', 'Pro Boxing Glove', 'pair', 'Gloves', '30', '9506.91.00'],
            'keeper' => ['FG-GKP', 'Goalkeeper Glove', 'pair', 'Gloves', '24', '4203.21.00'],
            'football' => ['FG-FTB', 'Match Football', 'pcs', 'Balls', '15', '9506.62.00'],
        ] as $key => [$code, $name, $symbol, $cat, $price, $hs]) {
            $this->items[$key] = Item::query()->create([
                'code' => $code, 'name' => $name, 'type' => Item::FINISHED_GOOD, 'stock_unit_id' => $unit($symbol), 'category_id' => $category($cat),
                'hs_code' => $hs, 'default_selling_price' => $price, 'can_make' => true, 'can_sell' => true, 'can_buy' => false, 'is_active' => true,
            ]);
            $this->variants[$key] = $this->items[$key]->variants()->firstOrFail();
        }

        // Boxing gloves come in three weights, so the catalogue shows real variants.
        $weight = Attribute::query()->create(['name' => 'Weight']);
        $values = collect(['10oz', '12oz', '16oz'])->map(fn ($value) => $weight->values()->create(['value' => $value])->id)->all();
        app(VariantGenerator::class)->generate($this->items['boxing'], [$weight->id => $values]);
        foreach ($this->items['boxing']->variants()->get() as $variant) {
            $this->variants['boxing'.$variant->label] = $variant;
        }
        unset($this->variants['boxing']);

        $this->makeRouteAndBom('boxing', [['leather', '0.35', 'kg'], ['lining', '0.4', 'm'], ['thread', '0.02', 'pcs']], true);
        $this->makeRouteAndBom('keeper', [['leather', '0.15', 'kg'], ['velcro', '0.3', 'm'], ['thread', '0.01', 'pcs']], false);
    }

    /** @param list<array{string, string, string}> $components */
    private function makeRouteAndBom(string $item, array $components, bool $embossing): void
    {
        $route = ProductionRoute::query()->create(['item_id' => $this->items[$item]->id, 'name' => 'Standard', 'is_default' => true, 'is_active' => true]);

        foreach (array_values(array_filter(['Cutting', 'Stitching', $embossing ? 'Logo Embossing' : null, 'Packing'])) as $i => $name) {
            $route->stages()->create([
                'stage_id' => Stage::query()->where('name', $name)->value('id'),
                'sequence' => $i + 1,
                'is_optional' => $name === 'Logo Embossing',
                'wage_rate' => $name === 'Stitching' ? '45' : null,
                'contractor_rate' => $name === 'Stitching' ? '50' : null,
                'contractor_commission' => $name === 'Stitching' ? '5' : null,
                'maker_rate' => $name === 'Stitching' ? '52' : null,
            ]);
        }
        $this->routes[$item] = $route;

        $bom = app(BomService::class)->newVersion($this->items[$item]);
        foreach ($components as [$component, $quantity, $symbol]) {
            $bom->lines()->create(['component_item_id' => $this->items[$component]->id, 'quantity' => $quantity, 'unit_id' => Unit::query()->where('symbol', $symbol)->value('id'), 'wastage_percent' => 0]);
        }
        $this->asApprover(fn () => app(BomService::class)->approve($bom));
    }

    private function seedMoney(): void
    {
        $accounts = app(MoneyAccounts::class);
        $this->money['cash'] = MoneyAccount::cashBook();
        $this->money['pkr'] = $accounts->create(['name' => 'Meezan Bank '.base_currency(), 'type' => MoneyAccount::BANK, 'currency_code' => base_currency(), 'bank_name' => 'Meezan Bank', 'account_number' => '0000-0000001']);
        $this->money['usd'] = $accounts->create(['name' => 'Meezan Bank USD', 'type' => MoneyAccount::BANK, 'currency_code' => 'USD', 'bank_name' => 'Meezan Bank', 'account_number' => '0000-0000002']);
        $this->money['eur'] = $accounts->create(['name' => 'Meezan Bank EUR', 'type' => MoneyAccount::BANK, 'currency_code' => 'EUR', 'bank_name' => 'Meezan Bank', 'account_number' => '0000-0000003']);

        // Exchange rates (P8): foreign documents are recorded at the rate on their date (FX accounting is on).
        foreach (['USD' => ['279.10', '279.50'], 'EUR' => ['301.40', '302.10'], 'GBP' => ['354.80', '355.40'], 'AED' => ['75.90', '76.10']] as $currency => [$september, $november]) {
            app(ExchangeRates::class)->set($currency, Carbon::parse('2026-08-01'), $september);
            app(ExchangeRates::class)->set($currency, Carbon::parse('2026-11-01'), $november);
        }

        $moves = app(MoneyMovements::class);
        $moves->postVoucher($this->approve($moves->saveVoucher(null, ['voucher_date' => '2026-09-01', 'description' => 'Owner capital introduced'], [
            ['account' => 'money:'.$this->money['pkr']->id, 'debit' => '8000000'],
            ['account' => 'money:'.$this->money['cash']->id, 'debit' => '500000'],
            ['account' => 'gl:'.GlAccount::system('owner_capital')->id, 'credit' => '8500000'],
        ])));
    }

    private function seedPurchasing(): void
    {
        $orders = app(PurchaseOrders::class);

        // Fully received, billed with freight and paid; part returned to the vendor.
        $po = $this->purchaseOrder('leather', '2026-09-02', [['leather', '300', 'kg', '1800'], ['lining', '400', 'm', '350']]);
        $grn = $this->receiveGoods($po, '2026-09-08', [['300', '300', '0'], ['400', '400', '0']]);
        $bill = $this->bill($grn, 'SLT-4471', '2026-09-10', '0', '15000');
        $this->pay('vendor', $this->vendors['leather'], '2026-09-25', (string) $bill->total, 'pkr', [['allocatable' => $bill, 'amount' => (string) $bill->total]]);

        $line = $grn->lines()->orderBy('id')->firstOrFail();
        $return = PurchaseReturn::query()->create([
            'number' => $this->numbers->next('purchase_return', Carbon::parse('2026-09-15')), 'vendor_id' => $grn->vendor_id, 'goods_receipt_id' => $grn->id,
            'return_date' => '2026-09-15', 'reason' => 'Hides scratched', 'replacement_required' => false, 'total' => '18000',
        ]);
        $return->lines()->create([
            'goods_receipt_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'lot_id' => $line->lot_id, 'status' => 'available',
            'location_id' => Location::mainStore()->id, 'quantity' => '10', 'rate' => '1800', 'amount' => '18000',
        ]);
        $this->approve($return);
        app(PostPurchaseReturn::class)($return);

        // Received and billed with tax, part paid: leaves a payable.
        $po = $this->purchaseOrder('trims', '2026-09-03', [['thread', '200', 'pcs', '220'], ['velcro', '600', 'm', '60'], ['carton', '300', 'pcs', '120']]);
        $grn = $this->receiveGoods($po, '2026-09-09', [['200', '200', '0'], ['600', '600', '0'], ['300', '300', '0']]);
        $bill = $this->bill($grn, 'PTT-1092', '2026-09-12', '21240', '0');
        $this->pay('vendor', $this->vendors['trims'], '2026-10-05', '80000', 'pkr', [['allocatable' => $bill, 'amount' => '80000']]);

        // Partly received, some rejected and sent back, not billed yet.
        $po = $this->purchaseOrder('balls', '2026-09-20', [['panel', '12000', 'pcs', '18'], ['bladder', '400', 'pcs', '95']]);
        $reason = Lookup::query()->where('type', 'rejection_reason')->value('id');
        $grn = $this->receiveGoods($po, '2026-09-28', [
            ['10000', '9900', '100', ['rejected_action' => 'return', 'reject_reason_id' => $reason]],
            ['400', '400', '0'],
        ]);

        // Delivery charges for that receipt, added to the panels' and bladders' cost (payable to the transporter).
        $landed = app(LandedCosts::class);
        $landed->post($this->approve($landed->save(null, ['cost_date' => '2026-09-29', 'vendor_id' => $this->vendors['cargo']->id, 'method' => 'value', 'reference' => 'Bilty 7781'],
            [['charge_type' => 'freight', 'description' => 'Truck from Lahore', 'amount' => '18000'], ['charge_type' => 'loading', 'description' => 'Unloading', 'amount' => '2500']], [$grn->id])));

        // One sent and waiting, one draft, one cancelled.
        $sent = $this->purchaseOrder('leather', '2026-11-02', [['leather', '150', 'kg', '1850']]);
        $orders->markSent($sent);
        $this->purchaseOrder('trims', '2026-11-05', [['velcro', '500', 'm', '62']], approve: false);
        $orders->cancel($this->purchaseOrder('balls', '2026-10-12', [['bladder', '100', 'pcs', '99']]), 'Rate not agreed');
    }

    /** @param list<array{string, string, string, string}> $lines */
    private function purchaseOrder(string $vendor, string $date, array $lines, bool $approve = true): PurchaseOrder
    {
        $po = app(PurchaseOrders::class)->saveDraft(null, ['vendor_id' => $this->vendors[$vendor]->id, 'order_date' => $date], array_map(fn ($l) => [
            'item_variant_id' => $this->variants[$l[0]]->id, 'stage_id' => null, 'description' => '', 'quantity' => $l[1],
            'unit_id' => Unit::query()->where('symbol', $l[2])->value('id'), 'rate' => $l[3], 'expected_date' => null,
        ], $lines));

        return $approve ? $this->approve($po) : $po;
    }

    /** @param list<array<int, mixed>> $receipts received, accepted, rejected, extra columns; one per order line */
    private function receiveGoods(PurchaseOrder $po, string $date, array $receipts): GoodsReceipt
    {
        $grn = GoodsReceipt::query()->create(['number' => $this->numbers->next('goods_receipt', Carbon::parse($date)), 'purchase_order_id' => $po->id, 'vendor_id' => $po->vendor_id, 'receipt_date' => $date]);

        foreach ($po->lines()->orderBy('id')->get()->values() as $i => $line) {
            $grn->lines()->create(($receipts[$i][3] ?? []) + [
                'purchase_order_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'ordered_qty' => $line->quantity,
                'previously_accepted_qty' => $line->accepted_qty, 'received_qty' => $receipts[$i][0], 'accepted_qty' => $receipts[$i][1], 'rejected_qty' => $receipts[$i][2],
                'rate' => $line->rate, 'location_id' => Location::mainStore()->id,
            ]);
        }
        $this->approve($grn);

        return app(PostGoodsReceipt::class)($grn);
    }

    private function bill(GoodsReceipt $grn, string $vendorInvoice, string $date, string $tax, string $charges): VendorBill
    {
        $lines = $grn->lines()->orderBy('id')->get();
        $goods = $lines->reduce(fn (string $sum, $l) => Decimal::add($sum, Decimal::mul($l->accepted_qty, $l->rate)), '0');

        $bill = VendorBill::query()->create([
            'number' => $this->numbers->next('vendor_bill', Carbon::parse($date)), 'vendor_id' => $grn->vendor_id, 'vendor_invoice_number' => $vendorInvoice, 'bill_date' => $date,
            'goods_amount' => $goods, 'tax_amount' => $tax, 'charges_amount' => $charges, 'deductions_amount' => '0', 'total' => Decimal::add(Decimal::add($goods, $tax), $charges),
        ]);
        foreach ($lines as $line) {
            $bill->lines()->create(['goods_receipt_line_id' => $line->id, 'item_variant_id' => $line->item_variant_id, 'quantity' => $line->accepted_qty, 'rate' => $line->rate, 'amount' => Decimal::mul($line->accepted_qty, $line->rate)]);
        }
        $this->approve($bill);
        app(PostVendorBill::class)($bill);

        return $bill->fresh();
    }

    /** @param list<array{allocatable: mixed, amount: string}> $allocations */
    private function pay(string $kind, Vendor|Contractor|Employee $payee, string $date, string $amount, string $account, array $allocations = []): Payment
    {
        $payment = Payment::query()->create([
            'number' => $this->numbers->next('payment', Carbon::parse($date)), 'payment_date' => $date, 'payee_kind' => $kind,
            'payee_type' => $payee->getMorphClass(), 'payee_id' => $payee->id, 'money_account_id' => $this->money[$account]->id, 'amount' => $amount,
        ]);

        return app(PostPayment::class)($this->approve($payment), $allocations);
    }

    private function seedSalesOrders(): void
    {
        $this->orders['shipped'] = $this->salesOrder('northfield', '2026-09-18', [['boxing12oz', '200', '32'], ['football', '100', '15']], 'NF-PO-8812');
        $this->orders['partial'] = $this->salesOrder('rheinland', '2026-10-05', [['boxing12oz', '96', '29'], ['football', '148', '14']], 'RS-20417');
        $this->orders['packed'] = $this->salesOrder('albion', '2026-10-01', [['boxing16oz', '200', '30']], 'ALB-3321');
        $this->orders['domestic'] = $this->salesOrder('lahore', '2026-10-20', [['keeper', '150', '3200']], 'LSM-77', '18');
        $this->orders['inproduction'] = $this->salesOrder('northfield', '2026-11-01', [['boxing10oz', '150', '31']], 'NF-PO-9034');
        $this->salesOrder('gulf', '2026-11-04', [['football', '60', '58']], 'GA-118', approve: false);

        app(SalesOrders::class)->cancel($this->salesOrder('northfield', '2026-10-15', [['football', '40', '15']], 'NF-PO-8950'), 'Customer changed the specification');
    }

    /** @param list<array{string, string, string}> $lines */
    private function salesOrder(string $customer, string $date, array $lines, string $po, string $tax = '', bool $approve = true): SalesOrder
    {
        $order = app(SalesOrders::class)->save(null, ['customer_id' => $this->customers[$customer]->id, 'order_date' => $date, 'customer_po_number' => $po], array_map(fn ($l) => [
            'item_variant_id' => $this->variants[$l[0]]->id, 'description' => '', 'quantity' => $l[1], 'unit_price' => $l[2], 'tax_rate' => $tax, 'due_date' => null,
        ], $lines));

        return $approve ? $this->approve($order) : $order;
    }

    private function worker(string $employee): Worker
    {
        return Worker::from('employee', $this->employees[$employee]->id, null);
    }

    private function seedProduction(): void
    {
        $tx = app(PtcTransactions::class);
        $ptcs = app(Ptcs::class);

        // Individual piece rates: Javed stitches boxing gloves at Rs. 48 (route: 45);
        // the stitching contractor gets Rs. 52 plus Rs. 6 commission for any item (route: 50 + 5).
        $stitching = Stage::query()->where('name', 'Stitching')->value('id');
        WorkerRate::query()->create(['worker_type' => 'employee', 'employee_id' => $this->employees['stitcher2']->id, 'stage_id' => $stitching,
            'item_id' => $this->items['boxing']->id, 'rate' => '48', 'effective_from' => '2026-09-01', 'notes' => 'Senior stitcher']);
        WorkerRate::query()->create(['worker_type' => 'contractor', 'contractor_id' => $this->contractors['stitching']->id, 'stage_id' => $stitching,
            'rate' => '52', 'commission' => '6', 'effective_from' => '2026-09-01']);

        // Made for stock: finished, with a few pieces rejected at stitching.
        $ptc = $this->ptc('boxing12oz', 'boxing', '300', '2026-09-10');
        $this->issueMaterials($ptc, [['leather', '105'], ['lining', '120'], ['thread', '6']], '2026-09-10');
        $this->runAllStages($ptc, '300', '4', '2026-09-12');
        $tx->release($ptc->fresh(), '296', Carbon::parse('2026-09-16'));
        $ptcs->complete($ptc->fresh());

        // Made against an order: the release reserves the pieces to that order line.
        $ptc = $this->ptc('boxing16oz', 'boxing', '200', '2026-10-06', $this->orders['packed']);
        $this->issueMaterials($ptc, [['leather', '70'], ['lining', '80'], ['thread', '4']], '2026-10-06');
        $this->runAllStages($ptc, '200', '0', '2026-10-08', Worker::from('contractor', null, $this->contractors['stitching']->id));
        $tx->release($ptc->fresh(), '200', Carbon::parse('2026-10-14'));
        $ptcs->complete($ptc->fresh());

        foreach (WageWork::query()->where('status', 'pending')->get() as $work) {
            $this->asApprover(fn () => app(WageWorks::class)->approve($work));
        }

        // Still on the floor: stitching is half done and its wage work waits for review.
        $ptc = $this->ptc('boxing10oz', 'boxing', '150', '2026-11-03', $this->orders['inproduction']);
        $this->issueMaterials($ptc, [['leather', '52.5'], ['lining', '60'], ['thread', '3']], '2026-11-03');
        $stages = $ptc->stages()->get()->keyBy(fn ($s) => $s->stage->name);
        $day = Carbon::parse('2026-11-05');
        $tx->issueStage($ptc, $stages['Cutting'], '150', $this->worker('cutter'), $day);
        $tx->receiveStage($ptc, $stages['Cutting'], $this->worker('cutter'), '150', '0', $day);
        $tx->issueStage($ptc, $stages['Stitching'], '150', $this->worker('stitcher2'), $day);
        $tx->receiveStage($ptc, $stages['Stitching'], $this->worker('stitcher2'), '80', '0', Carbon::parse('2026-11-07'));

        // Approved and waiting to start, and a draft.
        $this->ptc('keeper', 'keeper', '150', '2026-11-06', $this->orders['domestic']);
        $this->ptc('keeper', 'keeper', '100', '2026-11-08', approve: false);

        // Footballs made outside by a contractor, part delivered back.
        $jobs = app(ContractorJobs::class);
        $draft = $jobs->save(null, ['contractor_id' => $this->contractors['balls']->id, 'job_date' => '2026-09-29'],
            [['item_variant_id' => $this->variants['football']->id, 'stage_id' => null, 'quantity' => '300', 'rate' => '85']],
            [['item_variant_id' => $this->variants['panel']->id, 'expected_qty' => '32'], ['item_variant_id' => $this->variants['bladder']->id, 'expected_qty' => '1']]);
        $job = $this->asApprover(fn () => $jobs->approve($draft));
        $jobs->issueMaterial($job, $this->variants['panel']->id, '9600', Carbon::parse('2026-09-30'));
        $jobs->issueMaterial($job, $this->variants['bladder']->id, '300', Carbon::parse('2026-09-30'));
        $jobs->receive($job->fresh(), $job->lines()->firstOrFail(), '250', '248', '2', Carbon::parse('2026-10-02'), rejectReason: 'Seams open');
        $this->pay('contractor', $this->contractors['balls'], '2026-10-12', '15000', 'cash');
    }

    private function ptc(string $variant, string $route, string $quantity, string $date, ?SalesOrder $order = null, bool $approve = true): Ptc
    {
        $ptc = app(Ptcs::class)->save(null, [
            'item_variant_id' => $this->variants[$variant]->id, 'planned_qty' => $quantity, 'route_id' => $this->routes[$route]->id, 'start_date' => $date,
            'sales_order_line_id' => $order?->lines()->orderBy('id')->value('id'), 'responsible_employee_id' => $this->employees['supervisor']->id,
        ]);

        return $approve ? $this->asApprover(fn () => app(Ptcs::class)->approve($ptc)) : $ptc;
    }

    /** @param list<array{string, string}> $materials */
    private function issueMaterials(Ptc $ptc, array $materials, string $date): void
    {
        foreach ($materials as [$material, $quantity]) {
            app(PtcTransactions::class)->issueMaterial($ptc, $ptc->stages()->orderBy('id')->firstOrFail(), $this->variants[$material]->id, $quantity, $this->worker('cutter'), Carbon::parse($date));
        }
    }

    /** $stitcher: who stitches (default the employee stitcher; a contractor for one order). */
    private function runAllStages(Ptc $ptc, string $quantity, string $rejected, string $date, ?Worker $stitcher = null): void
    {
        $stitcher ??= $this->worker('stitcher');
        $tx = app(PtcTransactions::class);
        $day = Carbon::parse($date);
        $stages = $ptc->stages()->get()->keyBy(fn ($s) => $s->stage->name);
        $good = Decimal::sub($quantity, $rejected, 4);

        $tx->issueStage($ptc, $stages['Cutting'], $quantity, $this->worker('cutter'), $day);
        $tx->receiveStage($ptc, $stages['Cutting'], $this->worker('cutter'), $quantity, '0', $day);
        $tx->issueStage($ptc, $stages['Stitching'], $quantity, $stitcher, $day);
        $tx->receiveStage($ptc, $stages['Stitching'], $stitcher, $good, $rejected, $day, $rejected !== '0' ? 'Stitching defect' : null);
        $tx->skipStage($ptc, $stages['Logo Embossing'], 'Plain model', $day);
        $tx->issueStage($ptc, $stages['Packing'], $good, $this->worker('packer'), $day);
        $tx->receiveStage($ptc, $stages['Packing'], $this->worker('packer'), $good, '0', $day);
    }

    private function seedDeliveries(): void
    {
        $receipts = app(Receipts::class);

        // Shipped in full, invoiced, paid in full less bank charges.
        $shipped = $this->orders['shipped']->lines()->orderBy('id')->get();
        $delivery = $this->dispatch('northfield', '2026-10-03', [[$shipped[0]->id, '200'], [$shipped[1]->id, '100']]);
        $invoice = $this->invoice('northfield', '2026-10-04', $delivery);
        $invoices = app(Invoices::class);
        $invoices->updateShipping($invoice, ['incoterm' => 'FOB', 'incoterm_place' => 'Karachi', 'port_of_loading' => 'Karachi', 'port_of_discharge' => 'New York',
            'final_destination' => 'New York, USA', 'vessel_flight' => 'MSC AURORA V.0427E', 'container_no' => 'MSCU 1234565', 'bl_awb_no' => 'MEDUKH000427',
            'bl_awb_date' => '2026-10-05',
            'export_fields' => self::samples(regional()->pack()->exportFields(), ['fi_number' => 'MEZN-EXP-2026-00118', 'gd_number' => 'KEXP-HC-0099812', 'gd_date' => '2026-10-03']),
            'shipping_marks' => "NORTHFIELD / NF-PO-8812\nNEW YORK\nC/NO. 1-2"]);
        $receipts->post($this->approve($receipts->save(null, ['receipt_date' => '2026-10-15', 'customer_id' => $this->customers['northfield']->id, 'amount' => (string) $invoice->total, 'money_account_id' => $this->money['usd']->id],
            [['gl_account_id' => GlAccount::system('bank_charges')->id, 'amount' => '50']],
            [['type' => $invoice->getMorphClass(), 'id' => $invoice->id, 'amount' => (string) $invoice->total]])));

        // Advance from the same customer, not yet set against an invoice.
        $receipts->post($this->approve($receipts->save(null, ['receipt_date' => '2026-11-03', 'customer_id' => $this->customers['northfield']->id, 'amount' => '1500', 'money_account_id' => $this->money['usd']->id], [], [])));

        // Part shipped and part paid, with a return and a credit note.
        $partial = $this->orders['partial']->lines()->orderBy('id')->get();
        $delivery = $this->dispatch('rheinland', '2026-10-18', [[$partial[0]->id, '96'], [$partial[1]->id, '100']]);
        $invoice = $this->invoice('rheinland', '2026-10-19', $delivery);
        $receipts->post($this->approve($receipts->save(null, ['receipt_date' => '2026-11-02', 'customer_id' => $this->customers['rheinland']->id, 'amount' => '2000', 'money_account_id' => $this->money['eur']->id], [],
            [['type' => $invoice->getMorphClass(), 'id' => $invoice->id, 'amount' => '2000']])));

        $returns = app(DeliveryReturns::class);
        $return = $returns->post($this->approve($returns->save(null, ['delivery_line_id' => $delivery->lines()->orderBy('id')->value('id'), 'quantity' => '6', 'reason' => 'Wrong weight packed', 'return_date' => '2026-10-28'])));
        $day = Carbon::parse('2026-10-30');
        $returns->restock($return->fresh(), '4', null, $day);
        $returns->reject($return->fresh(), '2', 'Stitching open', $day);

        $notes = app(CreditNotes::class);
        $notes->post($this->approve($notes->save(null, ['customer_id' => $this->customers['rheinland']->id, 'invoice_id' => $invoice->id, 'credit_date' => '2026-10-31', 'reason' => 'Returned pairs'], [['description' => '6 pairs returned', 'amount' => '174']])));

        // Packed and ready to dispatch.
        $packed = app(Deliveries::class)->allocate(app(Deliveries::class)->save(null, ['customer_id' => $this->customers['albion']->id, 'delivery_date' => '2026-11-08'],
            [['sales_order_line_id' => $this->orders['packed']->lines()->orderBy('id')->value('id'), 'quantity' => '200']]));
        $this->packInCartons($packed);
    }

    /** @param list<array{int, string}> $lines */
    private function dispatch(string $customer, string $date, array $lines): Delivery
    {
        $deliveries = app(Deliveries::class);
        $delivery = $deliveries->allocate($deliveries->save(null, ['customer_id' => $this->customers[$customer]->id, 'delivery_date' => $date],
            array_map(fn ($l) => ['sales_order_line_id' => $l[0], 'quantity' => $l[1]], $lines)));
        $this->packInCartons($delivery);

        return $deliveries->dispatch($delivery->fresh());
    }

    private function packInCartons(Delivery $delivery): void
    {
        foreach ($delivery->lines as $line) {
            app(Packing::class)->addCarton($delivery, ['carton_type' => 'Master', 'gross_weight' => '18', 'net_weight' => '16.5'], [$line->id => $line->quantity]);
        }
        app(Packing::class)->complete($delivery);
    }

    private function invoice(string $customer, string $date, Delivery $delivery): Invoice
    {
        $invoices = app(Invoices::class);

        return $invoices->post($this->approve($invoices->save(null, ['customer_id' => $this->customers[$customer]->id, 'invoice_date' => $date],
            $delivery->lines()->orderBy('id')->pluck('id')->map(fn ($id) => ['delivery_line_id' => $id])->all())));
    }

    private function seedFinance(): void
    {
        $moves = app(MoneyMovements::class);

        $moves->postConversion($this->approve($moves->saveConversion(null, ['conversion_date' => '2026-10-20', 'from_account_id' => $this->money['usd']->id, 'from_amount' => '5000', 'to_account_id' => $this->money['pkr']->id, 'pkr_received' => '1395000'])));
        $moves->postTransfer($this->approve($moves->saveTransfer(null, ['transfer_date' => '2026-10-01', 'from_account_id' => $this->money['pkr']->id, 'to_account_id' => $this->money['cash']->id, 'amount' => '300000'])));
        $this->approve($moves->saveTransfer(null, ['transfer_date' => '2026-11-07', 'from_account_id' => $this->money['pkr']->id, 'to_account_id' => $this->money['cash']->id, 'amount' => '100000']));

        $rent = GlAccount::system('rent')->id;
        foreach (['2026-09-05', '2026-10-05', '2026-11-05'] as $date) {
            $moves->postExpense($this->approve($moves->saveExpense(null, ['expense_date' => $date, 'expense_account_id' => $rent, 'money_account_id' => $this->money['pkr']->id, 'amount' => '150000'])));
        }

        // The electricity bill: a vendor bill with an expense line (no goods receipt).
        $power = VendorBill::query()->create([
            'number' => $this->numbers->next('vendor_bill', Carbon::parse('2026-10-10')), 'vendor_id' => $this->vendors['utility']->id, 'vendor_invoice_number' => 'LESCO-OCT-26',
            'bill_date' => '2026-10-10', 'goods_amount' => '48500', 'tax_amount' => '0', 'charges_amount' => '0', 'deductions_amount' => '0', 'total' => '48500',
        ]);
        $power->lines()->create(['gl_account_id' => GlAccount::system('utilities')->id, 'description' => 'Electricity, October', 'quantity' => '1', 'rate' => '48500', 'amount' => '48500']);
        $this->approve($power);
        $power = app(PostVendorBill::class)($power)->fresh();
        $this->pay('vendor', $this->vendors['utility'], '2026-10-22', '48500', 'cash', [['allocatable' => $power, 'amount' => '48500']]);
        $moves->saveExpense(null, ['expense_date' => '2026-11-09', 'expense_account_id' => GlAccount::system('other_expenses')->id, 'money_account_id' => $this->money['cash']->id, 'amount' => '7500']);

        // A fine taken through payroll.
        $stitcher = $this->employees['stitcher'];
        $moves->postVoucher($this->approve($moves->saveVoucher(null, ['voucher_date' => '2026-10-20', 'description' => 'Damaged leather panels'], [
            ['account' => 'gl:'.GlAccount::system('wages_payable')->id, 'party' => $stitcher->getMorphClass().':'.$stitcher->id, 'debit' => '1500', 'deduct_from_payroll' => true],
            ['account' => 'gl:'.GlAccount::system('damage_recoveries')->id, 'credit' => '1500'],
        ])));

        // Physical count found less leather than the books.
        $adjustment = StockAdjustment::query()->create([
            'number' => $this->numbers->next('stock_adjustment', Carbon::parse('2026-10-31')), 'adjustment_date' => '2026-10-31',
            'reason_id' => Lookup::query()->where('type', 'adjustment_reason')->value('id'), 'notes' => 'Month-end count',
        ]);
        $adjustment->lines()->create(['item_variant_id' => $this->variants['leather']->id, 'stage_id' => null, 'status' => 'available', 'location_id' => Location::mainStore()->id, 'lot_id' => null, 'quantity' => '-2', 'unit_cost' => null]);
        $this->approve($adjustment);
        app(PostStockAdjustment::class)($adjustment);
    }

    /**
     * Pay setup (allowance and deduction types, shifts, holidays) and the gratuity accrual,
     * before the October payroll so the posted run shows them.
     */
    private function seedPayrollSetup(): void
    {
        $components = app(PayComponents::class);
        $house = $components->saveComponent(null, ['name' => 'House rent', 'kind' => 'earning', 'calc' => 'percent', 'value' => '10', 'taxable' => true]);
        $conveyance = $components->saveComponent(null, ['name' => 'Conveyance', 'kind' => 'earning', 'calc' => 'fixed', 'value' => '3000', 'taxable' => false]);
        $canteen = $components->saveComponent(null, ['name' => 'Canteen', 'kind' => 'deduction', 'calc' => 'fixed', 'value' => '1000', 'taxable' => true]);
        $components->assign($this->employees['supervisor'], $house, Carbon::parse('2026-10-01'));
        $components->assign($this->employees['clerk'], $conveyance, Carbon::parse('2026-10-01'));
        $components->assign($this->employees['cutter'], $canteen, Carbon::parse('2026-11-01'));

        $night = Shift::query()->create(['name' => 'Night', 'start_time' => '22:00', 'end_time' => '06:00', 'late_grace_minutes' => 10, 'early_grace_minutes' => 10, 'overtime_after_minutes' => 30, 'is_active' => true]);
        Shift::query()->create(['name' => 'Morning', 'start_time' => '07:00', 'end_time' => '15:00', 'late_grace_minutes' => 5, 'early_grace_minutes' => 5, 'overtime_after_minutes' => 30, 'is_active' => true]);
        $this->employees['storekeeper']->forceFill(['shift_id' => $night->id])->save();
        DB::table('department_shifts')->insert(['department_id' => Lookup::query()->where('type', 'department')->where('name', 'Production')->value('id'),
            'shift_id' => Shift::query()->where('name', 'Morning')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['2026-11-09' => 'Iqbal Day', '2026-12-25' => 'Quaid-e-Azam Day'] as $date => $name) {
            Holiday::query()->create(['holiday_date' => $date, 'name' => $name]);
        }

        app(Settings::class)->setMany(['payroll.gratuity_enabled' => true, 'payroll.gratuity_accrual' => true]);
    }

    /**
     * Standardization features (docs/STANDARDIZATION.md): a receipt from other sources over
     * several lines, a reversed voucher, and October's cash counted and closed.
     */
    private function seedStandards(): void
    {
        $moves = app(MoneyMovements::class);
        $moves->postVoucher($this->approve($moves->saveVoucher(null, ['voucher_date' => '2026-11-14', 'description' => 'Scrap leather sold and a damage claim recovered'], [
            ['account' => 'money:'.$this->money['cash']->id, 'debit' => '12500'],
            ['account' => 'gl:'.GlAccount::system('sales_rejected')->id, 'credit' => '12000', 'memo' => 'Scrap leather offcuts'],
            ['account' => 'gl:'.GlAccount::system('damage_recoveries')->id, 'credit' => '500', 'memo' => 'Transport damage claim'],
        ])));

        $mistake = $moves->postVoucher($this->approve($moves->saveVoucher(null, ['voucher_date' => '2026-11-15', 'description' => 'Utilities booked to rent by mistake'], [
            ['account' => 'gl:'.GlAccount::system('utilities')->id, 'debit' => '2000'], ['account' => 'gl:'.GlAccount::system('rent')->id, 'credit' => '2000'],
        ])));
        app(Reversals::class)->reverse($mistake, Carbon::parse('2026-11-16'), 'Booked twice');

        // October's cash count: counted by the accountant, closed by the manager.
        $closings = app(CashClosings::class);
        $count = $closings->count($this->money['cash'], Carbon::parse('2026-10-01'), Decimal::sub(app(Ledgers::class)->moneyBalance($this->money['cash'], Carbon::parse('2026-10-31')), '250'), 'One note short');
        $this->asApprover(fn () => $closings->close($count));
    }

    /**
     * The screens the earlier sections left empty: tax codes, a payroll policy, a leave adjustment,
     * a rejection decision, a material process, a depreciating asset, a currency revaluation, a bank
     * statement matched to the books, a label template, a note, and a draft opening batch.
     */
    private function seedRemainingScreens(): void
    {
        // Taxes (Finance › Taxes): the country pack's codes, groups and rules, ready to use.
        app(TaxSetup::class)->loadPackDefaults();

        // A payroll policy for the piece-rate workers (Payroll › Policies).
        app(PayrollPolicies::class)->save(null, ['name' => 'Piece-rate stitchers', 'is_active' => true, 'overtime_multiplier' => '1.5', 'deduct_late_hours' => false],
            [$this->employees['stitcher']->id, $this->employees['stitcher2']->id]);

        // Two extra days of annual leave for the clerk (Payroll › Leave › Adjustments).
        $leave = app(Leave::class);
        $leave->adjust($this->employees['clerk'], LeaveType::query()->where('code', 'AL')->firstOrFail(), $leave->yearOf(Carbon::parse('2026-11-01')), '2', 'Long service award');

        // A decision on a rejection from the delivery return: scrapped (Production › Rejections).
        $rejection = Rejection::query()->where('status', 'open')->oldest('id')->first();
        if ($rejection !== null) {
            $rejections = app(Rejections::class);
            $rejections->post($this->approve($rejections->decide($rejection, ['decision' => 'scrap', 'quantity' => '1', 'reason' => 'Stitching beyond repair', 'decision_date' => '2026-11-20'])));
        }

        // Material processing (Production › Material Processing): leather cut into panels by the cutter.
        $process = app(PostMaterialProcess::class);
        $cut = $process->save(null, ['process_date' => '2026-11-12', 'process_name' => 'Cut leather into football panels', 'worker_type' => 'employee',
            'employee_id' => $this->employees['cutter']->id, 'labor_cost' => '1200', 'recoverable_value' => '0'],
            [['item_variant_id' => $this->variants['leather']->id, 'quantity' => '4']],
            [['item_variant_id' => $this->variants['panel']->id, 'expected_qty' => '130', 'quantity' => '126']],
            [['quantity' => '0.2', 'loss_type' => 'wastage', 'reason' => 'Edges and offcuts']]);
        $process($this->approve($cut));

        // A cutting table bought in July, with August to November depreciation posted (Finance › Assets).
        Asset::query()->create(['code' => $this->numbers->next('asset'), 'name' => 'Leather cutting table', 'category' => 'Furniture and fittings',
            'purchase_date' => '2026-07-15', 'value' => '180000', 'salvage_value' => '0', 'useful_life_months' => 60, 'depreciation_start' => '2026-08-01',
            'location' => 'Cutting hall', 'status' => 'in_use']);
        foreach (['2026-08-01', '2026-09-01', '2026-10-01', '2026-11-01'] as $month) {
            app(Depreciation::class)->run(Carbon::parse($month));
        }

        // October's foreign balances revalued at the month-end rate (Finance › Month-end).
        app(FxRevaluation::class)->run(Carbon::parse('2026-10-31'));

        // The bank's October statement, imported and matched to the books where amounts agree; the bank
        // charge is in the statement only, waiting to be booked (Finance › Bank Reconciliation).
        $bank = $this->money['pkr'];
        $recs = app(BankReconciliations::class);
        $recs->saveMapping($bank, ['date' => 'Date', 'description' => 'Narration', 'reference' => 'Ref', 'debit' => 'Withdrawal', 'credit' => 'Deposit', 'balance' => 'Balance'], 'Y-m-d');
        $file = tempnam(sys_get_temp_dir(), 'demo-stm').'.csv';
        $out = fopen($file, 'w');
        fputcsv($out, ['Date', 'Narration', 'Ref', 'Withdrawal', 'Deposit', 'Balance']);
        foreach ($recs->openBookLines($bank)->filter(fn ($l) => $l->line_date->format('Y-m') === '2026-10')->take(6) as $line) {
            fputcsv($out, [$line->line_date->toDateString(), $line->memo ?? 'Transaction', '', Decimal::isZero((string) $line->credit) ? '' : (string) $line->credit, Decimal::isZero((string) $line->debit) ? '' : (string) $line->debit, '']);
        }
        fputcsv($out, ['2026-10-31', 'Bank charges October', 'CHG', '850.00', '', '']);
        fclose($out);
        $recs->import($bank, $file, 'meezan-october-2026.csv');
        @unlink($file);
        $recs->autoMatch($bank);

        // A shelf label for item variants (Settings › Labels).
        DB::table('label_templates')->insert(['name' => 'Shelf label 50 × 25', 'entity' => 'variant', 'layout' => 'roll', 'width_mm' => '50', 'height_mm' => '25',
            'per_row' => 3, 'barcode' => 'code128', 'fields' => json_encode(['sku', 'name', 'barcode']), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        // A note on the first sales order (the notes panel on every document).
        $order = SalesOrder::query()->oldest('id')->first();
        $order?->notes()->create(['body' => 'Buyer asked for the shipping marks to show the PO number on every carton.', 'user_id' => auth()->id()]);

        // A draft opening batch, validated but not posted (Opening › Opening Balances), to show the go-live import.
        $file = tempnam(sys_get_temp_dir(), 'demo-opening').'.csv';
        $out = fopen($file, 'w');
        fputcsv($out, ['customer_code', 'side', 'amount', 'reference', 'currency']);
        fputcsv($out, [$this->customers['lahore']->code, 'debit', '125000.00', 'Open invoices brought forward', $this->customers['lahore']->currency_code]);
        fclose($out);
        app(Openings::class)->import('customer_balances', $file, 'customer-balances-example.csv', '2026-06-30', 'Example only: not posted');
        @unlink($file);
    }

    private function seedPayroll(): void
    {
        $loans = app(LoansAndAdvances::class);
        $payrolls = app(Payrolls::class);
        $october = Carbon::parse('2026-10-01');
        $november = Carbon::parse('2026-11-01');
        $bank = $this->money['pkr']->id;

        // Leave (P26): common types, and an approved annual leave in November.
        foreach ([['AL', 'Annual leave', true, '14', '14', true], ['CL', 'Casual leave', true, '10', null, false], ['SL', 'Sick leave', true, '8', null, false], ['UL', 'Unpaid leave', false, '0', null, false]] as [$code, $name, $paid, $days, $carry, $encash]) {
            LeaveType::query()->create(['code' => $code, 'name' => $name, 'is_paid' => $paid, 'yearly_days' => $days, 'carry_forward_max' => $carry, 'encashable' => $encash]);
        }
        $this->approve(app(Leave::class)->save(null, ['employee_id' => $this->employees['clerk']->id, 'leave_type_id' => LeaveType::query()->where('code', 'AL')->value('id'),
            'from_date' => '2026-11-16', 'to_date' => '2026-11-18', 'days' => '3', 'reason' => 'Family wedding']));

        $loans->postLoan($this->approve($loans->saveLoan(null, ['employee_id' => $this->employees['cutter']->id, 'loan_date' => '2026-09-20', 'amount' => '100000', 'money_account_id' => $bank, 'installment' => '10000', 'start_month' => '2026-10-01'])));
        $loans->postAdvance($this->approve($loans->saveAdvance(null, ['employee_id' => $this->employees['packer']->id, 'advance_date' => '2026-10-12', 'amount' => '15000', 'salary_month' => '2026-10-01', 'money_account_id' => $bank])));

        app(Attendance::class)->saveMonth($october, [
            $this->employees['supervisor']->id => ['working_days' => '26', 'overtime_hours' => '6'],
            $this->employees['cutter']->id => ['working_days' => '26', 'unpaid_leaves' => '1', 'late_hours' => '3'],
            $this->employees['packer']->id => ['working_days' => '26', 'paid_leaves' => '2'],
            $this->employees['storekeeper']->id => ['working_days' => '26'],
            $this->employees['clerk']->id => ['working_days' => '26', 'overtime_hours' => '4'],
            $this->employees['helper']->id => ['working_days' => '26', 'days_present' => '22'],
        ]);

        // October is posted and paid, except the last employee so an unpaid balance shows.
        $run = $payrolls->post($this->approve($payrolls->create($october, null, null)));
        $lines = $run->lines()->orderBy('id')->get()->filter(fn (PayrollLine $l) => Decimal::compare($l->net_payable, '0') > 0)->values();
        foreach ($lines->slice(0, max($lines->count() - 1, 0)) as $line) {
            $this->pay('employee', Employee::query()->findOrFail($line->employee_id), '2026-11-02', (string) $line->net_payable, 'pkr', [['allocatable' => $line, 'amount' => (string) $line->net_payable]]);
        }

        // November is an open draft, with attendance entered and wage work waiting.
        app(WageWorks::class)->recordManual($this->employees['stitcher2'], Carbon::parse('2026-11-06'), 'Repair of returned gloves', '20', '30');
        app(Attendance::class)->saveMonth($november, [$this->employees['cutter']->id => ['working_days' => '26', 'late_hours' => '2'],
            $this->employees['helper']->id => ['working_days' => '25', 'days_present' => '20']]);
        $payrolls->create($november, null, null);
    }

    /**
     * One example of every feature added after the first demo company, so each
     * screen has something to show: quotations, exchange rates, dimensions,
     * fixed assets, a debit note, a post-dated cheque, payroll tax tables,
     * provident fund, bank file layout, approval limits, requisitions, quality
     * inspection, a budget, custom fields, a print template, an attendance
     * device and a draft final settlement. All through the modules' services.
     */
    private function seedExtras(): void
    {
        $date = fn (string $d) => Carbon::parse($d);

        // Quotations (P12): one sent to a buyer, one still a draft.
        $quotes = app(Quotations::class);
        $quotes->send($quotes->save(null, ['customer_id' => $this->customers['northfield']->id, 'quote_date' => '2026-11-10', 'valid_until' => '2026-12-31', 'terms' => 'FOB Karachi, 30 days'],
            [['item_variant_id' => $this->variants['football']->id, 'quantity' => '2000', 'unit_price' => '7.20'], ['item_variant_id' => $this->variants['keeper']->id, 'quantity' => '500', 'unit_price' => '9.50']]));
        $quotes->save(null, ['customer_id' => $this->customers['gulf']->id, 'quote_date' => '2026-11-20', 'valid_until' => '2027-01-15'],
            [['item_variant_id' => $this->variants['football']->id, 'quantity' => '1000', 'unit_price' => '7.00']]);

        // Cost centres (P11).
        $dimension = Dimension::query()->create(['slot' => 1, 'name' => 'Department', 'is_active' => true]);
        foreach (['PROD' => 'Production', 'ADMIN' => 'Administration', 'SALES' => 'Sales and export'] as $code => $name) {
            DimensionValue::query()->create(['dimension_id' => $dimension->id, 'code' => $code, 'name' => $name, 'is_active' => true]);
        }
        app(Dimensions::class)->flush();

        // A machine on the asset register, depreciating from December 2026: run Depreciation (Assets > Run depreciation)
        // for 2026-12 to see the journal. No month is posted here, so the seeded books stay as the reports expect.
        Asset::query()->create(['code' => $this->numbers->next('asset'), 'name' => 'Juki stitching machine (6 heads)', 'category' => 'Machinery',
            'purchase_date' => '2026-11-25', 'value' => '450000', 'salvage_value' => '30000', 'useful_life_months' => 60, 'depreciation_start' => '2026-12-01',
            'location' => 'Stitching hall', 'status' => 'in_use']);

        // A debit note to a vendor for short supply on a posted bill (P10).
        $bill = VendorBill::query()->where('vendor_id', $this->vendors['trims']->id)->whereNotNull('posted_at')->firstOrFail();
        $notes = app(DebitNotes::class);
        $notes->post($this->approve($notes->save(null, ['vendor_id' => $this->vendors['trims']->id, 'vendor_bill_id' => $bill->id, 'note_date' => '2026-10-15',
            'reason' => 'Short supply: 20 thread cones'], [['description' => '20 thread cones not delivered', 'amount' => '4400']])));

        // A post-dated cheque from a local customer, kept in hand until it can be deposited (P25).
        $receipts = app(Receipts::class);
        $receipts->post($this->approve($receipts->save(null, ['receipt_date' => '2026-11-25', 'customer_id' => $this->customers['lahore']->id, 'amount' => '250000',
            'money_account_id' => $this->money['pkr']->id, 'reference' => 'Advance for December order', 'cheque_no' => '00451278', 'cheque_bank' => 'HBL Main Branch',
            'cheque_date' => '2026-12-28', 'cheque_in_hand' => true], [], [])));

        // Payroll income tax slabs and EOBI (P24): loaded from the country pack; the switches stay off until HR turns them on.
        app(Statutory::class)->loadCountryDefaults();

        // Provident fund members (X1); the fund itself is switched on in Taxes & Contributions.
        app(ProvidentFund::class)->setMembers([$this->employees['supervisor']->id => 'PF-001', $this->employees['clerk']->id => 'PF-002'], $date('2026-07-01'));

        // Bank details and a salary transfer file layout (X2).
        foreach (['supervisor' => '0101234567', 'cutter' => '0101234568', 'clerk' => '0101234569', 'storekeeper' => '0101234570'] as $key => $account) {
            $this->employees[$key]->update(['bank_name' => 'Meezan Bank', 'bank_branch' => 'Sialkot Cantt', 'bank_account_title' => $this->employees[$key]->name,
                'iban' => self::iban('MEZN', '00'.$account.'0001'), 'bank_account_number' => $account]);
        }
        BankFileTemplate::query()->create(['name' => 'Meezan bulk salary (CSV)', 'bank_match' => 'Meezan', 'format' => 'csv', 'delimiter' => ',',
            'include_header' => true, 'date_format' => 'd/m/Y', 'amount_decimals' => 2, 'decimal_mark' => '.', 'narration' => 'Salary {month}', 'is_active' => true,
            'columns' => [['field' => 'serial', 'header' => 'Sr'], ['field' => 'account_title', 'header' => 'Beneficiary'], ['field' => 'iban', 'header' => 'IBAN'],
                ['field' => 'amount', 'header' => 'Amount'], ['field' => 'payment_date', 'header' => 'Value date'], ['field' => 'narration', 'header' => 'Narration']]]);

        // Approval limit (X3): purchase orders above 1,000,000 also need a director.
        ApprovalLevel::query()->create(['document_type' => 'purchase_order', 'min_amount' => '1000000', 'permission' => 'high_value_documents.approve', 'label' => 'Director approval']);

        // Purchase requisitions (X4): one approved and ordered, one waiting for approval.
        $requisitions = app(PurchaseRequisitions::class);
        $pcs = Unit::query()->where('symbol', 'pcs')->value('id');
        $dept = Lookup::query()->where('type', 'department')->where('name', 'Production')->value('id');
        $req = $this->approve($requisitions->saveDraft(null, ['requisition_date' => '2026-11-12', 'required_date' => '2026-11-25', 'department_id' => $dept, 'reason' => 'Bladders for the December football order'],
            [['item_variant_id' => $this->variants['bladder']->id, 'quantity' => '300', 'unit_id' => $pcs, 'estimated_rate' => '95', 'preferred_vendor_id' => $this->vendors['balls']->id]]));
        $requisitions->convert([['line_id' => $req->lines()->firstOrFail()->id, 'vendor_id' => $this->vendors['balls']->id, 'quantity' => '300', 'rate' => '96']], '2026-11-13');
        $requisitions->saveDraft(null, ['requisition_date' => '2026-11-26', 'department_id' => $dept, 'reason' => 'Stitching thread running low'],
            [['item_variant_id' => $this->variants['thread']->id, 'quantity' => '120', 'unit_id' => $pcs, 'estimated_rate' => '220', 'preferred_vendor_id' => $this->vendors['trims']->id]]);

        // Quality inspection on receipt (X5): thread is inspected; one receipt inspected (part rejected, sent back), one waiting.
        $this->items['thread']->update(['inspection_required' => true]);
        $inspections = app(QualityInspections::class);
        $this->receiveGoods($this->purchaseOrder('trims', '2026-11-14', [['thread', '100', 'pcs', '220']]), '2026-11-18', [['100', '100', '0']]);
        $inspection = QualityInspection::query()->latest('id')->firstOrFail();
        $inspections->record($inspection, ['inspected_on' => '2026-11-19', 'sample_size' => '20', 'accepted_qty' => '92', 'rejected_qty' => '8',
            'rejection_reasons' => [Lookup::query()->where('type', 'rejection_reason')->value('id')], 'remarks' => 'Colour off on 8 cones', 'return' => true]);
        $this->receiveGoods($this->purchaseOrder('trims', '2026-11-24', [['thread', '60', 'pcs', '220']]), '2026-11-28', [['60', '60', '0']]);

        // Budget for the fiscal year (X6), by month.
        $budgets = app(Budgets::class);
        $budget = $budgets->create('FY-DEMO', 'Original budget', $date('2026-11-01'));
        $months = fn (string $amount) => array_fill_keys(BudgetLine::MONTHS, $amount);
        $budgets->saveLine($budget, GlAccount::system('rent')->id, null, null, $months('150000'));
        $budgets->saveLine($budget, GlAccount::system('utilities')->id, null, null, $months('45000'));
        $budgets->saveLine($budget, GlAccount::system('other_expenses')->id, null, null, $months('10000'));

        // Custom fields (Y1) on customers and items, with values.
        $region = CustomField::query()->create(['entity' => 'customer', 'key' => 'sales_region', 'label' => 'Sales region', 'type' => 'choice',
            'options' => ['North America', 'Europe', 'UK', 'Middle East', 'Domestic'], 'show_in_list' => true, 'sort_order' => 10, 'is_active' => true]);
        CustomField::query()->create(['entity' => 'item', 'key' => 'leather_grade', 'label' => 'Leather grade', 'type' => 'choice',
            'options' => ['A', 'B', 'C'], 'sort_order' => 10, 'is_active' => true]);
        $fields = app(CustomFields::class);
        $fields->forget();
        foreach (['northfield' => 'North America', 'rheinland' => 'Europe', 'albion' => 'UK', 'gulf' => 'Middle East', 'lahore' => 'Domestic'] as $key => $value) {
            $fields->save($this->customers[$key], [$region->key => $value]);
        }
        $fields->save($this->items['leather'], ['leather_grade' => 'A']);

        // A print template (Y2) for invoices; the standard layout stays the default.
        app(PrintTemplates::class)->save(null, 'invoice', 'Compact export invoice', [
            'paper' => 'a4', 'logo' => 'right', 'header_text' => 'Exporters of sports goods since 1998', 'fields' => ['date', 'due_date', 'currency', 'incoterm', 'port_of_loading', 'port_of_discharge'],
            'columns' => ['sku', 'description', 'hs_code', 'quantity', 'price', 'amount'], 'terms' => 'Payment by TT within 30 days of the bill of lading date.',
            'signatures' => ['Prepared by', 'For the company']], false);

        // An attendance device (Y4) with a week of punches; user 9 is not mapped yet.
        $device = AttendanceDevice::query()->create(['name' => 'Main gate (ZKTeco)', 'driver' => 'zkteco_log', 'is_active' => true]);
        $log = '';
        foreach (['2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05', '2026-11-06'] as $i => $day) {
            $log .= "     1\t{$day} 08:5".$i.":00\t1\t0\t1\t0\n     1\t{$day} 17:".(40 + $i).":00\t1\t1\t1\t0\n";
            $log .= "     2\t{$day} 09:".(5 * $i).":00\t1\t0\t1\t0\n".($i === 3 ? '' : "     2\t{$day} 17:02:00\t1\t1\t1\t0\n");
            $log .= "     9\t{$day} 08:59:00\t1\t0\t1\t0\n";
        }
        $file = tempnam(sys_get_temp_dir(), 'demo-attlog');
        file_put_contents($file, $log);
        $devices = app(AttendanceDevices::class);
        $devices->import($device, $file, 'attlog.dat');
        @unlink($file);
        foreach (['1' => 'supervisor', '2' => 'cutter'] as $user => $employee) {
            $devices->map($device->users()->where('device_user_id', $user)->firstOrFail(), $this->employees[$employee]->id);
        }

        // A draft final settlement for an employee leaving at the end of November (P26).
        app(Settlements::class)->save(null, ['employee_id' => $this->employees['storekeeper']->id, 'exit_date' => '2026-11-30',
            'exit_reason' => 'resignation', 'notes' => 'Moving to Lahore']);
    }

    /** A valid Pakistani IBAN for demo data (check digits by ISO 7064 mod 97). */
    private static function iban(string $bank, string $account): string
    {
        $bban = $bank.str_pad($account, 16, '0', STR_PAD_LEFT);
        $digits = preg_replace_callback('/[A-Z]/', fn ($m) => (string) (ord($m[0]) - 55), $bban.'PK00');
        $mod = 0;
        foreach (str_split((string) $digits) as $d) {
            $mod = ($mod * 10 + (int) $d) % 97;
        }

        return 'PK'.str_pad((string) (98 - $mod), 2, '0', STR_PAD_LEFT).$bban;
    }

    /**
     * Demo values for a country pack's fields: the given sample where the pack
     * has that field, else a recognisable placeholder (fields with format rules
     * are left empty rather than given an invalid value).
     *
     * @param  list<PackField>  $fields
     * @param  array<string, string>  $preferred
     * @return array<string, string>|null
     */
    private static function samples(array $fields, array $preferred): ?array
    {
        $out = [];
        foreach ($fields as $field) {
            if (isset($preferred[$field->key])) {
                $out[$field->key] = $preferred[$field->key];
            } elseif ($field->rules === []) {
                $out[$field->key] = $field->type === 'date' ? '2026-10-03' : 'DEMO-'.strtoupper($field->key).'-001';
            }
        }

        return $out === [] ? null : $out;
    }
}
