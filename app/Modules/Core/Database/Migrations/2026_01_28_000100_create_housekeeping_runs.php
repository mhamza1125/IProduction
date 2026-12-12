<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Housekeeping history (P17): one row per rule per run.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('housekeeping_runs', function (Blueprint $table) {
            $table->id();
            $table->string('rule', 50);
            $table->unsignedInteger('removed')->default(0);
            $table->string('error', 500)->nullable();
            $table->string('trigger', 20)->default('schedule');
            $table->unsignedInteger('duration_ms')->default(0);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['rule', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('housekeeping_runs');
    }
};
