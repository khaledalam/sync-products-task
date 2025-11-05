<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->unique();
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2);
            $table->string('image_path')->nullable();
            $table->string('image_url')->nullable();
            $table->decimal('rating_rate', 4, 2)->nullable();
            $table->unsignedInteger('rating_count')->nullable();
            $table->timestamps();
            $table->index('title');
            $table->index('price');
        });

        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'product_id']);
        });

        Schema::create('sync_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source')->default('fakestore');
            $table->unsignedInteger('fetched')->default(0);
            $table->unsignedInteger('created')->default(0);
            $table->unsignedInteger('updated')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('batch_id')->nullable();
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['source', 'status']);
        });

        Schema::create('product_job_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_log_id')->constrained('sync_logs')->cascadeOnDelete();
            $table->string('external_id');
            $table->string('status');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->unique(['sync_log_id', 'external_id']);
            $table->index(['sync_log_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_job_logs');
        Schema::dropIfExists('sync_logs');
        Schema::dropIfExists('category_product');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
