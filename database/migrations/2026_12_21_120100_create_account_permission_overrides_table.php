<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_permission_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->string('effect', 10)->comment('allow | deny');
            $table->string('reason', 500)->nullable();
            // Không đặt FK: tránh SQL Server báo nhiều đường cascade tới accounts.
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['account_id', 'permission_id'], 'account_permission_overrides_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('account_permission_overrides');
    }
};
