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
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('description');
            $table->enum('type', ['house', 'apartment', 'land', 'commercial', 'farm', 'inn', 'hotel'])->index();
            $table->enum('transaction_type', ['sale', 'rent', 'both'])->index();
            $table->decimal('price', 12, 2);
            $table->decimal('rent_price', 12, 2)->nullable();
            $table->decimal('area', 10, 2);
            $table->unsignedSmallInteger('bedrooms')->default(0);
            $table->unsignedSmallInteger('bathrooms')->default(0);
            $table->unsignedSmallInteger('parking_spaces')->default(0);
            $table->string('street', 150);
            $table->string('number', 20)->nullable();
            $table->string('neighborhood', 100)->index();
            $table->string('city', 100)->default('Icó');
            $table->string('state', 2)->default('CE');
            $table->string('zip_code', 9);
            $table->json('features')->nullable();
            $table->enum('status', ['available', 'reserved', 'sold', 'rented'])->default('available');
            $table->boolean('is_active')->default(true);
            $table->enum('moderation_status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->text('moderation_reason')->nullable();
            $table->timestamp('moderated_at')->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('featured_at')->nullable();
            $table->boolean('accepts_financing')->default(false)->index();
            $table->enum('mcmv_track', ['1', '2', '3'])->nullable();
            $table->decimal('mcmv_down_payment', 12, 2)->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();

            $table->index(['moderation_status', 'is_active', 'status']);
            $table->index('created_at');
            $table->index(['is_featured', 'featured_at']);
        });

        Schema::create('property_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('property_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('thumbnail_path')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('property_images');
        Schema::dropIfExists('properties');
    }
};
