<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('procurement_comparisons', 'daily_type')) {
            Schema::table('procurement_comparisons', function (Blueprint $table) {
                $table->string('daily_type', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('procurement_comparisons', 'daily_type')) {
            Schema::table('procurement_comparisons', function (Blueprint $table) {
                $table->dropColumn('daily_type');
            });
        }
    }
};