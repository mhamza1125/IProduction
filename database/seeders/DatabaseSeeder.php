<?php

namespace Database\Seeders;

use App\Modules\Core\Database\Seeders\CoreSeeder;
use App\Modules\Core\Services\Settings;
use App\Modules\Finance\Database\Seeders\ChartOfAccountsSeeder;
use App\Modules\Finance\Database\Seeders\FinanceSeeder;
use App\Modules\Finance\Models\Journal;
use App\Modules\Inventory\Database\Seeders\InventorySeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the data every deployment needs. Each module adds its own seeder here.
     * Safe to run again on an existing database.
     */
    public function run(): void
    {
        $this->call([
            CoreSeeder::class,
            ChartOfAccountsSeeder::class,
            FinanceSeeder::class,
            InventorySeeder::class,
        ]);

        // A new company records foreign documents at their rate (IAS 21). An installation that has
        // posted already keeps its choice; Finance Setup › Exchange rates switches it either way.
        $settings = app(Settings::class);
        if ($settings->get('finance.fx_accounting') === null && ! Journal::query()->exists()) {
            $settings->set('finance.fx_accounting', true);
        }
    }
}
