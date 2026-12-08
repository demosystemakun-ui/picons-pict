<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_requests', 'is_final_ops_approved')) {
                $table->boolean('is_final_ops_approved')->default(false)->after('is_coo_approved');
            }
            if (!Schema::hasColumn('procurement_requests', 'is_final_fem_approved')) {
                $table->boolean('is_final_fem_approved')->default(false)->after('is_final_ops_approved');
            }
            if (!Schema::hasColumn('procurement_requests', 'is_final_coo_approved')) {
                $table->boolean('is_final_coo_approved')->default(false)->after('is_final_fem_approved');
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            $table->dropColumn([
                'is_final_ops_approved',
                'is_final_fem_approved',
                'is_final_coo_approved',
            ]);
        });
    }
};