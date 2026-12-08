<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            // Tambah kolom boolean untuk approval final
            $table->boolean('is_accounting_approved')->default(false)->after('is_coo_approved');
            $table->boolean('is_cfo_approved')->default(false)->after('is_accounting_approved');
            $table->boolean('is_ceo_approved')->default(false)->after('is_cfo_approved');
        });
    }

    public function down(): void
    {
        Schema::table('procurement_requests', function (Blueprint $table) {
            $table->dropColumn(['is_accounting_approved', 'is_cfo_approved', 'is_ceo_approved']);
        });
    }
};