<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasIndex('notifications', 'idx_notifications_read_at')) {
                $table->index(['read_at'], 'idx_notifications_read_at');
            }
            if (! Schema::hasIndex('notifications', 'idx_notifications_notifiable_read_created')) {
                $table->index(['notifiable_type', 'notifiable_id', 'read_at', 'created_at'], 'idx_notifications_notifiable_read_created');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }

        Schema::table('notifications', function (Blueprint $table) {
            if (Schema::hasIndex('notifications', 'idx_notifications_read_at')) {
                $table->dropIndex('idx_notifications_read_at');
            }
            if (Schema::hasIndex('notifications', 'idx_notifications_notifiable_read_created')) {
                $table->dropIndex('idx_notifications_notifiable_read_created');
            }
        });
    }
};
