<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('property_financing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->onDelete('cascade');
            $table->boolean('accepts_mcmv')->default(false);
            $table->enum('mcmv_category', ['faixa1', 'faixa2', 'faixa3'])->nullable();
            $table->decimal('max_financing_value', 12, 2)->nullable();
            $table->decimal('min_down_payment', 12, 2)->nullable();
            $table->integer('max_installments')->nullable();
            $table->text('financing_notes')->nullable();
            $table->timestamps();

            $table->unique('property_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_financing');
    }
};
