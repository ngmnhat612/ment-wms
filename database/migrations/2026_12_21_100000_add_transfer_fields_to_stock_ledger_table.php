<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::table('stock_ledger', function (Blueprint $table) {
            $table->dropIndex(['reference_type', 'reference_id']);
        });

        Schema::table('stock_ledger', function (Blueprint $table) {

            $table->unsignedBigInteger('reference_id')->nullable()->comment('ID phiếu gốc')->change();
            $table->string('note', 500)->nullable();
            $table->uuid('transfer_group')->nullable();

            $table->index(['reference_type', 'reference_id']);
            $table->index(['product_id', 'transaction_date']);
            $table->index('location_id');
            $table->index('created_by');
            $table->index('transfer_group');
        });
    }

    public function down(): void
    {

        Schema::table('stock_ledger', function (Blueprint $table) {
            $table->dropIndex(['product_id', 'transaction_date']);
            $table->dropIndex(['location_id']);
            $table->dropIndex(['created_by']);
            $table->dropIndex(['transfer_group']);
            $table->dropColumn(['note', 'transfer_group']);
        });
    }
};
