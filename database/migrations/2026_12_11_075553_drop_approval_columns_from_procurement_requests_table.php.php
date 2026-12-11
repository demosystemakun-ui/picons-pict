<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            $columns = [
                'is_pic_approved',
                'is_ops_approved',
                'is_fem_approved',
                'is_coo_approved',
                'is_final_ops_approved',
                'is_final_fem_approved',
                'is_final_coo_approved',
                'is_accounting_approved',
                'is_cfo_approved',
                'is_ceo_approved',
            ];

            $existing = array_values(array_filter(
                $columns,
                fn (string $column) => Schema::hasColumn('procurement_requests', $column)
            ));

            if ($existing !== []) {
                $table->dropColumn($existing);
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            $table->boolean('is_pic_approved')->nullable();
            $table->boolean('is_ops_approved')->nullable();
            $table->boolean('is_fem_approved')->nullable();
            $table->boolean('is_coo_approved')->nullable();
            $table->boolean('is_final_ops_approved')->nullable();
            $table->boolean('is_final_fem_approved')->nullable();
            $table->boolean('is_final_coo_approved')->nullable();
            $table->boolean('is_accounting_approved')->nullable();
            $table->boolean('is_cfo_approved')->nullable();
            $table->boolean('is_ceo_approved')->nullable();
        });
    }
};