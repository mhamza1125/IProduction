<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * X2: the employee's bank branch, and salary transfer file layouts per bank
 * (data, not code: column order, headers, date and amount format).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('bank_branch', 100)->nullable()->after('bank_name');
        });
        Schema::create('bank_file_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('bank_match', 100)->nullable(); // employees whose bank name contains this (empty = any bank)
            $table->string('format', 5)->default('csv'); // csv | xlsx
            $table->string('delimiter', 5)->default(',');
            $table->boolean('include_header')->default(true);
            $table->string('date_format', 20)->default('d/m/Y');
            $table->unsignedTinyInteger('amount_decimals')->default(2);
            $table->string('decimal_mark', 1)->default('.');
            $table->string('narration', 140)->nullable(); // {month} and {run} are replaced
            $table->json('columns'); // [{field, header, value?}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_file_templates');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('bank_branch'));
    }
};
