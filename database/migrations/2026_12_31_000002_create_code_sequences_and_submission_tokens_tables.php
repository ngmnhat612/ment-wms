<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('code_sequences', function (Blueprint $table) {
            $table->string('scope_key', 120)->primary();
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('submission_tokens', function (Blueprint $table) {
            $table->string('token', 64)->primary();
            $table->unsignedBigInteger('account_id')->nullable()->index();
            $table->timestamp('consumed_at')->nullable()->index();
            $table->timestamp('expires_at')->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_tokens');
        Schema::dropIfExists('code_sequences');
    }
};
