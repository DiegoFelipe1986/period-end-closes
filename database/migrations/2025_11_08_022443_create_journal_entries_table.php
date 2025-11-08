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
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->foreignId('accounting_period_id')->constrained()->cascadeOnDelete();
            $table->string('entry_number', 50)->nullable()->unique();
            $table->string('source_type', 100);
            $table->string('source_id', 100)->nullable();
            $table->string('source_reference', 150)->nullable();
            $table->string('status', 20)->default('posted')->index();
            $table->boolean('is_reversal')->default(false);
            $table->unsignedBigInteger('reversed_entry_id')->nullable();
            $table->string('correlation_id', 100)->nullable()->index();
            $table->string('idempotency_key', 100)->unique();
            $table->timestamp('posted_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->foreign('reversed_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
