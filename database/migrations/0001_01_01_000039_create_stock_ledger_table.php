<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_ledger', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('warehouse_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('stock_id')->nullable()->comment('Dòng tồn kho bị ảnh hưởng');
            $table->unsignedBigInteger('lot_id')->nullable();
            $table->unsignedBigInteger('serial_id')->nullable();
            $table->unsignedBigInteger('location_id')->comment('Vị trí phát sinh giao dịch');
            $table->tinyInteger('transaction_type')->comment('1=Receipt, 2=Issue, 3=Adjust (LedgerTransactionType)');
            $table->unsignedBigInteger('reference_id')->comment('ID phiếu gốc');
            $table->string('reference_type', 50)->comment('stock_receipt / stock_issue / stock_adjustment');
            $table->string('reference_code', 50)->comment('Mã phiếu gốc');
            $table->tinyInteger('direction')->comment('1=In, 2=Out (LedgerDirection)');
            $table->decimal('quantity', 18, 3)->comment('Số lượng thay đổi, luôn dương');
            $table->decimal('balance_after', 18, 3)->comment('Tồn sau giao dịch (theo dòng stock bị ảnh hưởng)');
            $table->dateTime('transaction_date');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->foreign('warehouse_id')->references('id')->on('warehouses')->onDelete('no action');
            $table->foreign('product_id')->references('id')->on('products')->onDelete('no action');
            $table->foreign('stock_id')->references('id')->on('stocks')->onDelete('set null');
            $table->foreign('lot_id')->references('id')->on('lots')->onDelete('set null');
            $table->foreign('serial_id')->references('id')->on('serials')->onDelete('set null');
            $table->foreign('location_id')->references('id')->on('locations')->onDelete('no action');
            $table->foreign('created_by')->references('id')->on('accounts')->onDelete('no action');

            $table->index(['warehouse_id', 'product_id']);
            $table->index(['reference_type', 'reference_id']);
            $table->index('transaction_date');
            $table->index('transaction_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_ledger');
    }
};
