<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $opsId = DB::table('departments')
            ->whereRaw('UPPER(TRIM(code)) = ?', ['OPS'])
            ->value('id');

        // ============================================================
        // 1. PROCUREMENT REQUESTS
        // ============================================================
        if (Schema::hasTable('procurement_requests')) {
            Schema::table('procurement_requests', function (Blueprint $table) {
                if (!Schema::hasColumn('procurement_requests', 'operation_department_id')) {
                    $table->foreignId('operation_department_id')
                        ->nullable()
                        ->after('department_id')
                        ->constrained('departments')
                        ->nullOnDelete();
                }

                if (!Schema::hasColumn('procurement_requests', 'requester_department_id')) {
                    $table->foreignId('requester_department_id')
                        ->nullable()
                        ->after('operation_department_id')
                        ->constrained('departments')
                        ->nullOnDelete();
                }
            });

            if ($opsId) {
                DB::table('procurement_requests')
                    ->whereNull('operation_department_id')
                    ->update(['operation_department_id' => $opsId]);
            }

            if (Schema::hasColumn('procurement_requests', 'department_id')) {
                DB::table('procurement_requests')
                    ->whereNull('requester_department_id')
                    ->update(['requester_department_id' => DB::raw('department_id')]);
            }
        }

        // ============================================================
        // 2. INVENTORY STOCKS
        // ============================================================
        if (Schema::hasTable('inventory_stocks')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                if (!Schema::hasColumn('inventory_stocks', 'operation_department_id')) {
                    $table->foreignId('operation_department_id')
                        ->nullable()
                        ->after('department_id')
                        ->constrained('departments')
                        ->nullOnDelete();
                }
            });

            if ($opsId) {
                DB::table('inventory_stocks')
                    ->whereNull('operation_department_id')
                    ->update(['operation_department_id' => $opsId]);
            }
        }

        // ============================================================
        // 3. PROCUREMENT REQUEST ITEMS (opsional jika punya department_id)
        // ============================================================
        if (Schema::hasTable('procurement_request_items')
            && Schema::hasColumn('procurement_request_items', 'department_id')) {
            Schema::table('procurement_request_items', function (Blueprint $table) {
                if (!Schema::hasColumn('procurement_request_items', 'operation_department_id')) {
                    $table->foreignId('operation_department_id')
                        ->nullable()
                        ->after('department_id')
                        ->constrained('departments')
                        ->nullOnDelete();
                }
            });

            if ($opsId) {
                DB::table('procurement_request_items')
                    ->whereNull('operation_department_id')
                    ->update(['operation_department_id' => $opsId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('procurement_request_items')
            && Schema::hasColumn('procurement_request_items', 'operation_department_id')) {
            Schema::table('procurement_request_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('operation_department_id');
            });
        }

        if (Schema::hasTable('inventory_stocks')
            && Schema::hasColumn('inventory_stocks', 'operation_department_id')) {
            Schema::table('inventory_stocks', function (Blueprint $table) {
                $table->dropConstrainedForeignId('operation_department_id');
            });
        }

        if (Schema::hasTable('procurement_requests')) {
            Schema::table('procurement_requests', function (Blueprint $table) {
                if (Schema::hasColumn('procurement_requests', 'requester_department_id')) {
                    $table->dropConstrainedForeignId('requester_department_id');
                }
                if (Schema::hasColumn('procurement_requests', 'operation_department_id')) {
                    $table->dropConstrainedForeignId('operation_department_id');
                }
            });
        }
    }
};