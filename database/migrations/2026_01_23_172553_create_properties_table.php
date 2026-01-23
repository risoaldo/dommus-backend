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
            $table->string('title');
            $table->text('description');
            $table->enum('type', ['house', 'apartment', 'land', 'commercial', 'farm', 'inn', 'hotel']);
            $table->enum('transaction_type', ['sale', 'rent', 'both'])->default('sale');
            $table->decimal('price', 12, 2);
            $table->decimal('rent_price', 12, 2)->nullable();
            $table->decimal('area', 10, 2);
            $table->integer('bedrooms')->default(0);
            $table->integer('bathrooms')->default(0);
            $table->integer('parking_spaces')->default(0);
            $table->string('street');
            $table->string('number')->nullable();
            $table->string('neighborhood');
            $table->string('city')->default('Icó');
            $table->string('state')->default('CE');
            $table->string('zip_code', 9);
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->json('features')->nullable();
            $table->enum('status', ['available', 'reserved', 'sold', 'rented'])->default('available');
            $table->boolean('is_featured')->default(false);
            $table->boolean('accepts_financing')->default(false);
            $table->integer('views')->default(0);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['type', 'transaction_type', 'status']);
            $table->index(['city', 'neighborhood']);
            $table->index('price');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('properties');
    }
};
