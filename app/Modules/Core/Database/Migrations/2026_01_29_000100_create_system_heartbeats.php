<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Last run of the scheduler, queue worker, backup and backup verification (P18).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_heartbeats', function (Blueprint $table) {
            $table->string('key', 50)->primary();
            $table->timestamp('beat_at');
            $table->string('status', 20)->default('ok');
            $table->string('detail', 1000)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_heartbeats');
    }
};
