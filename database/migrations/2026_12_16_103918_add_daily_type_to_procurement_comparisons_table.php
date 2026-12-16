<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
      Schema::table('procurement_comparisons', function (Blueprint $table) {
    $table->string('daily_type', 20)->nullable()->after('budget_type');
});
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('procurement_comparisons', function (Blueprint $table) {
            //
        });
    }
};
