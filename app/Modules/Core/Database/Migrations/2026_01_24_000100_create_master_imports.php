<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Log of master-data imports (P13): who imported which file and what it did.
        Schema::create('master_imports', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->string('file_name', 255);
            $table->string('file_hash', 64);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_imports');
    }
};
