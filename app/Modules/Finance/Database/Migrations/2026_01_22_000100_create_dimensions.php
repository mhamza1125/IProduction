<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Up to two analytic dimensions (e.g. Department, Product line), each with its values.
        Schema::create('dimensions', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('slot')->unique(); // 1 or 2
            $table->string('name', 60);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('dimension_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dimension_id')->constrained();
            $table->string('code', 30);
            $table->string('name', 100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['dimension_id', 'code']);
        });

        foreach (['journal_lines', 'journal_voucher_lines'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->foreignId('dimension1_id')->nullable()->constrained('dimension_values');
                $table->foreignId('dimension2_id')->nullable()->constrained('dimension_values');
            });
        }
        Schema::table('journal_lines', function (Blueprint $table) {
            $table->index(['dimension1_id', 'line_date']);
            $table->index(['dimension2_id', 'line_date']);
        });
        // Which accounts need a value of each dimension on every line.
        Schema::table('gl_accounts', function (Blueprint $table) {
            $table->boolean('requires_dimension1')->default(false);
            $table->boolean('requires_dimension2')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('gl_accounts', fn (Blueprint $t) => $t->dropColumn(['requires_dimension1', 'requires_dimension2']));
        foreach (['journal_lines', 'journal_voucher_lines'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropConstrainedForeignId('dimension1_id');
                $table->dropConstrainedForeignId('dimension2_id');
            });
        }
        Schema::dropIfExists('dimension_values');
        Schema::dropIfExists('dimensions');
    }
};
