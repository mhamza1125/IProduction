<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            // In the customer's currency; NULL = no limit.
            $table->decimal('credit_limit', 18, 2)->nullable()->after('payment_terms');
            // Days from the invoice date to the due date; NULL = no default due date.
            $table->unsignedSmallInteger('payment_days')->nullable()->after('credit_limit');
        });
    }

    public function down(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['credit_limit', 'payment_days']));
    }
};
