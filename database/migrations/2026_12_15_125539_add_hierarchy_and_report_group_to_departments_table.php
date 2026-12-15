<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            if (!Schema::hasColumn('departments', 'parent_id')) {
                $table->foreignId('parent_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('departments')
                    ->nullOnDelete();
            }

            if (!Schema::hasColumn('departments', 'report_group')) {
                $table->string('report_group', 50)->nullable()->after('cost_center')->index();
            }

            if (!Schema::hasColumn('departments', 'type')) {
                $table->string('type', 20)->default('division')->after('report_group');
            }

            if (!Schema::hasColumn('departments', 'is_admin_only')) {
                $table->boolean('is_admin_only')->default(false)->after('type');
            }
        });

        // ============================================================
        // BACKFILL DATA EXISTING
        // ============================================================
        $departments = DB::table('departments')->get();

        // Cari induk Operations berdasarkan code OPS
        $ops = $departments->first(function ($dept) {
            return strtoupper(trim((string) $dept->code)) === 'OPS';
        });

        if ($ops) {
            // Set Operations sebagai root/induk
            DB::table('departments')
                ->where('id', $ops->id)
                ->update([
                    'parent_id'     => null,
                    'report_group'  => 'OPS',
                    'type'          => 'parent',
                    'is_admin_only' => false,
                    'updated_at'    => now(),
                ]);

            // Semua departemen lain di bawah Operations
            DB::table('departments')
                ->where('id', '!=', $ops->id)
                ->update([
                    'parent_id'  => $ops->id,
                    'updated_at' => now(),
                ]);
        }

        // Mapping report_group, type, dan is_admin_only per kode departemen
        $mapping = [
            'DOM'  => ['report_group' => 'DOMESTIC', 'type' => 'division', 'is_admin_only' => false],
            'EXP'  => ['report_group' => 'EXIM',     'type' => 'division', 'is_admin_only' => false],
            'INT'  => ['report_group' => 'EXIM',     'type' => 'division', 'is_admin_only' => false],
            'OFC'  => ['report_group' => 'OFFICE',   'type' => 'admin',    'is_admin_only' => true],
            'FEM'  => ['report_group' => 'FEM',      'type' => 'division', 'is_admin_only' => false],
            'HRGA' => ['report_group' => 'HRGA',     'type' => 'division', 'is_admin_only' => false],
            'HSE'  => ['report_group' => 'HSE',      'type' => 'division', 'is_admin_only' => false],
            'PFSO' => ['report_group' => 'PFSO',     'type' => 'division', 'is_admin_only' => false],
            'SHP'  => ['report_group' => 'SHIPPING', 'type' => 'division', 'is_admin_only' => false],
            'IT'   => ['report_group' => 'IT',       'type' => 'division', 'is_admin_only' => false],
        ];

        foreach ($departments as $dept) {
            $code = strtoupper(trim((string) $dept->code));

            if ($code === 'OPS') {
                continue;
            }

            if (isset($mapping[$code])) {
                DB::table('departments')
                    ->where('id', $dept->id)
                    ->update(array_merge($mapping[$code], [
                        'parent_id'  => $ops?->id,
                        'updated_at' => now(),
                    ]));
            }
        }
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            if (Schema::hasColumn('departments', 'parent_id')) {
                $table->dropConstrainedForeignId('parent_id');
            }

            $columns = array_filter(
                ['report_group', 'type', 'is_admin_only'],
                fn ($col) => Schema::hasColumn('departments', $col)
            );

            if (!empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};