<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');

            // Dados básicos
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2);
            $table->enum('type', ['sale', 'rent'])->default('sale');
            $table->enum('property_type', ['house', 'apartment', 'land', 'commercial', 'farm'])->default('house');
            $table->enum('status', ['active', 'inactive', 'sold', 'rented'])->default('active');

            // Localização
            $table->string('address');
            $table->string('neighborhood');
            $table->string('city')->default('Icó');
            $table->string('state')->default('CE');
            $table->string('zip_code')->nullable();

            // Características
            $table->integer('bedrooms')->default(0);
            $table->integer('bathrooms')->default(0);
            $table->integer('parking_spaces')->default(0);
            $table->decimal('area', 10, 2)->nullable();
            $table->decimal('built_area', 10, 2)->nullable();

            // MCMV (Minha Casa Minha Vida)
            $table->boolean('is_mcmv')->default(false);
            $table->decimal('mcmv_income_min', 10, 2)->nullable();
            $table->decimal('mcmv_income_max', 10, 2)->nullable();
            $table->decimal('mcmv_down_payment', 10, 2)->nullable();
            $table->decimal('mcmv_installment', 10, 2)->nullable();
            $table->integer('mcmv_installments')->nullable();
            $table->decimal('mcmv_interest_rate', 5, 2)->nullable();

            // Imagens
            $table->json('images')->nullable();
            $table->string('featured_image')->nullable();

            // Extras
            $table->json('amenities')->nullable();
            $table->integer('views')->default(0);

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
