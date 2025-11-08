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
        Schema::create('period_aggregates', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('accounting_period_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->string('dimension_hash', 64)->default('root');
            $table->decimal('opening_balance', 18, 4)->default(0);
            $table->decimal('debit_total', 18, 4)->default(0);
            $table->decimal('credit_total', 18, 4)->default(0);
            $table->decimal('closing_balance', 18, 4)->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('calculated_at')->nullable();
            $table->json('dimensions')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['accounting_period_id', 'account_id', 'dimension_hash'], 'period_aggregates_period_account_dimension_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('period_aggregates');
    }
};
