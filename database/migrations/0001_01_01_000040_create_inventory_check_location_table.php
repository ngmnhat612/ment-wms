<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_check_location', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inventory_check_id');
            $table->unsignedBigInteger('location_id')->comment('Vị trí người dùng chọn khi tạo phiếu (Theo khu vực)');
            $table->timestamps();

            $table->unique(['inventory_check_id', 'location_id'], 'uq_inventory_check_location');

            $table->foreign('inventory_check_id')
                  ->references('id')->on('inventory_check')
                  ->onDelete('cascade');

            $table->foreign('location_id')
                  ->references('id')->on('locations')
                  ->onDelete('no action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_check_location');
    }
};
