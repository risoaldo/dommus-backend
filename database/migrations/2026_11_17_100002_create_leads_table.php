<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('advertiser_id')->constrained('users')->cascadeOnDelete();
            $table->string('source', 30)->default('property_page');
            $table->string('name', 120);
            $table->string('phone', 11);
            $table->boolean('is_mcmv')->default(false);
            $table->decimal('monthly_income', 12, 2)->nullable();
            $table->enum('income_type', ['formal', 'informal', 'retired', 'mixed'])->nullable();
            $table->enum('has_fgts', ['yes', 'no', 'unsure'])->nullable();
            $table->enum('owns_property', ['yes', 'no', 'unsure'])->nullable();
            $table->decimal('down_payment', 12, 2)->nullable();
            $table->enum('timeframe', ['now', '6_months', '1_year', 'researching'])->nullable();
            $table->string('message', 500)->nullable();
            $table->enum('simulated_track', ['1', '2', '3', '4'])->nullable();
            $table->decimal('simulated_installment', 12, 2)->nullable();
            $table->text('consent_text');
            $table->string('consent_version', 20);
            $table->timestamp('consented_at');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->enum('status', ['new', 'contacted', 'negotiating', 'closed', 'discarded'])->default('new');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['advertiser_id', 'created_at']);
            $table->index(['property_id', 'phone', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
