<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['customers', 'vendors'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                // registered | unregistered | exempt (NULL = not set: the "any" tax rule applies)
                $t->string('tax_status', 15)->nullable()->after('tax_ids');
            });
        }
    }

    public function down(): void
    {
        foreach (['customers', 'vendors'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn('tax_status'));
        }
    }
};
