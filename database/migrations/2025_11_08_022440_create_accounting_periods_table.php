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
        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('period_code', 20)->unique();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('closure_type', 20)->default('monthly');
            $table->string('status', 20)->default('open')->index();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('aggregated_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('correlation_id', 100)->nullable()->index();
            $table->unsignedInteger('retry_count')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('accounting_periods');
    }
};
