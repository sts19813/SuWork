<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airbnb_financial_events', function (Blueprint $table): void {
            $table->foreignId('expense_id')->nullable()->after('charge_payment_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('airbnb_financial_events', function (Blueprint $table): void {
            $table->dropForeign(['expense_id']);
            $table->dropColumn('expense_id');
        });
    }
};
