<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom fields (Y1). Definitions per entity; values in one row per record
 * and field with a typed, indexed column per kind of value, so a filter is an
 * index seek on (field, value) rather than a scan of text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('custom_fields', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 40);
            $table->string('key', 40);
            $table->string('label', 100);
            $table->string('type', 20);
            $table->json('options')->nullable()->comment('Choices for single and multiple choice');
            $table->boolean('is_required')->default(false);
            $table->string('default_value', 255)->nullable();
            $table->string('help', 255)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('show_in_list')->default(false);
            $table->string('permission', 60)->nullable()->comment('Sensitive-data permission needed to see or set it');
            $table->timestamps();
            $table->unique(['entity', 'key']);
        });

        Schema::create('custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('custom_field_id')->constrained()->cascadeOnDelete();
            $table->string('entity_type', 100);
            $table->unsignedBigInteger('entity_id');
            $table->string('value_string', 191)->nullable()->comment('text and single choice; multiple choice as |a|b|');
            $table->text('value_text')->nullable()->comment('long text');
            $table->decimal('value_number', 22, 6)->nullable()->comment('number, decimal and yes/no (1/0)');
            $table->date('value_date')->nullable();
            $table->timestamps();
            $table->unique(['custom_field_id', 'entity_type', 'entity_id'], 'cfv_field_entity');
            $table->index(['entity_type', 'entity_id']);
            $table->index(['custom_field_id', 'value_string'], 'cfv_string');
            $table->index(['custom_field_id', 'value_number'], 'cfv_number');
            $table->index(['custom_field_id', 'value_date'], 'cfv_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('custom_field_values');
        Schema::dropIfExists('custom_fields');
    }
};
