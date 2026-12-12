<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Country-specific export document fields (Pakistan: FI number, GD number
     * and date) move into one JSON column defined by the country pack (P1).
     */
    private const COLUMNS = ['fi_number', 'gd_number', 'gd_date'];

    public function up(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->json('export_fields')->nullable()->after('bl_awb_date'));
        foreach (DB::table('invoices')->get(['id', ...self::COLUMNS]) as $row) {
            $values = array_filter(['fi_number' => $row->fi_number, 'gd_number' => $row->gd_number, 'gd_date' => $row->gd_date], fn ($v) => $v !== null && $v !== '');
            if ($values !== []) {
                DB::table('invoices')->where('id', $row->id)->update(['export_fields' => json_encode($values)]);
            }
        }
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn(self::COLUMNS));
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('fi_number', 60)->nullable();
            $t->string('gd_number', 60)->nullable();
            $t->date('gd_date')->nullable();
        });
        foreach (DB::table('invoices')->whereNotNull('export_fields')->get(['id', 'export_fields']) as $row) {
            DB::table('invoices')->where('id', $row->id)->update(array_intersect_key(json_decode((string) $row->export_fields, true) ?: [], array_flip(self::COLUMNS)));
        }
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('export_fields'));
    }
};
