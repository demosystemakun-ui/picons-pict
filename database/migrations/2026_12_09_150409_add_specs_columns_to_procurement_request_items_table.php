<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_request_items', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_request_items', 'brand')) {
                $table->string('brand')->nullable()->after('item_name');
            }
            if (!Schema::hasColumn('procurement_request_items', 'type')) {
                $table->string('type')->nullable()->after('brand');
            }
            if (!Schema::hasColumn('procurement_request_items', 'model')) {
                $table->string('model')->nullable()->after('type');
            }
            if (!Schema::hasColumn('procurement_request_items', 'capacity')) {
                $table->string('capacity')->nullable()->after('model');
            }
            if (!Schema::hasColumn('procurement_request_items', 'specs')) {
                $table->text('specs')->nullable()->after('capacity');
            }
            if (!Schema::hasColumn('procurement_request_items', 'consumable_request_item_id')) {
                $table->unsignedBigInteger('consumable_request_item_id')->nullable()->after('procurement_request_id');
            }
            if (!Schema::hasColumn('procurement_request_items', 'department_id')) {
                $table->unsignedBigInteger('department_id')->nullable()->after('consumable_request_item_id');
            }
            
            // Pastikan tipe datanya TEXT agar tidak terpotong
            if (Schema::hasColumn('procurement_request_items', 'item_requirement_note')) {
                $table->text('item_requirement_note')->nullable()->change();
            }
        });
    }

    public function down(): void
    {
        Schema::table('procurement_request_items', function (Blueprint $table) {
            $table->dropColumn(['brand', 'type', 'model', 'capacity', 'specs', 'consumable_request_item_id', 'department_id']);
        });
    }
};