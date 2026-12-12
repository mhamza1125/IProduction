<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Label layouts (P14): size, what is printed and which barcode.
        Schema::create('label_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('entity', 20);              // variant | lot | location | ptc
            $table->string('layout', 10)->default('roll'); // roll: one label per page | sheet: A4 grid
            $table->decimal('width_mm', 6, 1);
            $table->decimal('height_mm', 6, 1);
            $table->unsignedTinyInteger('per_row')->default(3); // sheet layout
            $table->string('barcode', 10)->default('code128'); // code128 | qr
            $table->json('fields');                    // which texts to print, in order
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_templates');
    }
};
