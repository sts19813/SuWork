<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('airbnb_expense_links', function (Blueprint $table) {
            $table->uuid('external_expense_id')->primary();
            $table->foreignId('expense_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('revision');
            $table->string('fingerprint', 64);
            $table->json('origin_snapshot');
            $table->json('file_manifest');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('airbnb_expense_links');
    }
};
