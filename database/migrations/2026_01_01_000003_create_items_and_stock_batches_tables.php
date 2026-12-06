<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('stock_no', 60)->nullable()->index();
            $table->string('description');
            $table->string('category', 40)->default('medical_supply')->index();
            $table->string('unit', 40)->default('PIECE');
            $table->string('location', 100)->nullable();
            $table->unsignedInteger('reorder_point')->default(20);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['description', 'category']);
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('dr_number', 80)->index();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->date('delivery_date')->index();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('delivery_id')->nullable()->constrained('deliveries')->nullOnDelete();
            $table->string('batch_number', 100)->index();
            $table->date('expiry_date')->nullable()->index();
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->unsignedInteger('quantity_received')->default(0);
            $table->unsignedInteger('quantity_remaining')->default(0);
            $table->date('received_date')->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['item_id', 'expiry_date', 'quantity_remaining'], 'batches_fefo_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_batches');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('items');
    }
};
