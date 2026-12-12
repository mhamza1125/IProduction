<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Company NTN / STRN / CNIC become the country pack's company identifiers (one JSON setting). */
    public function up(): void
    {
        $old = DB::table('settings')->whereIn('key', ['company.ntn', 'company.strn', 'company.cnic'])->pluck('value', 'key');
        $ids = [];
        foreach (['company.ntn' => 'ntn', 'company.strn' => 'strn', 'company.cnic' => 'cnic'] as $key => $field) {
            $value = isset($old[$key]) ? json_decode((string) $old[$key], true) : null;
            if (is_string($value) && trim($value) !== '') {
                $ids[$field] = trim($value);
            }
        }
        if ($ids !== []) {
            DB::table('settings')->updateOrInsert(['key' => 'company.tax_ids'], ['value' => json_encode($ids), 'updated_at' => now(), 'created_at' => now()]);
        }
        DB::table('settings')->whereIn('key', ['company.ntn', 'company.strn', 'company.cnic'])->delete();
        Cache::forget('core.settings');
    }

    public function down(): void
    {
        $ids = json_decode((string) DB::table('settings')->where('key', 'company.tax_ids')->value('value'), true) ?: [];
        foreach (['ntn', 'strn', 'cnic'] as $field) {
            if (isset($ids[$field])) {
                DB::table('settings')->updateOrInsert(['key' => "company.{$field}"], ['value' => json_encode($ids[$field]), 'updated_at' => now(), 'created_at' => now()]);
            }
        }
        DB::table('settings')->where('key', 'company.tax_ids')->delete();
        Cache::forget('core.settings');
    }
};
