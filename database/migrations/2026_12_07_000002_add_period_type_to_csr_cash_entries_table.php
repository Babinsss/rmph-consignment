<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('csr_cash_entries', function (Blueprint $table) {
            $table->string('period_type', 10)->default('day')->after('id');
            $table->dropUnique('csr_cash_entries_unique_item_price_date');
            $table->unique(
                ['period_type', 'entry_date', 'cl2comb', 'unit_price'],
                'csr_cash_entries_unique_period_item_price_date'
            );
        });
    }

    public function down(): void
    {
        Schema::table('csr_cash_entries', function (Blueprint $table) {
            $table->dropUnique('csr_cash_entries_unique_period_item_price_date');
            $table->dropColumn('period_type');
            $table->unique(['entry_date', 'cl2comb', 'unit_price'], 'csr_cash_entries_unique_item_price_date');
        });
    }
};
