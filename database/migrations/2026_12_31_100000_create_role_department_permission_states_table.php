<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('role_department_permission_states')) {
            Schema::create('role_department_permission_states', function (Blueprint $table) {
                $table->id();
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->timestamp('seeded_at');

                $table->unique(['role_id', 'department_id'], 'role_dept_perm_states_unique');
            });
        }

        $pairs = DB::table('role_department_permissions')
            ->select('role_id', 'department_id')
            ->distinct()
            ->get();

        if ($pairs->isNotEmpty()) {
            $existing = DB::table('role_department_permission_states')
                ->get(['role_id', 'department_id'])
                ->mapWithKeys(fn ($row) => [$row->role_id.':'.$row->department_id => true])
                ->all();

            $now = now();
            $rows = $pairs
                ->reject(fn ($p) => isset($existing[$p->role_id.':'.$p->department_id]))
                ->map(fn ($p) => [
                    'role_id' => $p->role_id,
                    'department_id' => $p->department_id,
                    'seeded_at' => $now,
                ])
                ->values()
                ->all();

            if ($rows !== []) {
                DB::table('role_department_permission_states')->insert($rows);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('role_department_permission_states');
    }
};
