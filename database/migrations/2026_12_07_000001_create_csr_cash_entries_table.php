<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('csr_cash_entries', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->string('cl2comb', 30);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->string('item_description');
            $table->string('supplier_name')->nullable();
            $table->string('chrgcode', 10)->nullable();
            $table->unsignedInteger('cash_qty')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['entry_date', 'cl2comb', 'unit_price'], 'csr_cash_entries_unique_item_price_date');
            $table->index(['entry_date', 'chrgcode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('csr_cash_entries');
    }
};
