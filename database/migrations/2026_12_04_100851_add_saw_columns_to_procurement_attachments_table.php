<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('procurement_comparison_attachments')) {
            return;
        }

        Schema::table('procurement_comparison_attachments', function (Blueprint $table) {
            if (!Schema::hasColumn('procurement_comparison_attachments', 'saw_item_id')) {
                $table->unsignedBigInteger('saw_item_id')->nullable()->after('attachment_type')->index();
            }
            if (!Schema::hasColumn('procurement_comparison_attachments', 'is_saw_selected')) {
                $table->boolean('is_saw_selected')->default(false)->after('saw_item_id');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('procurement_comparison_attachments')) {
            return;
        }

        Schema::table('procurement_comparison_attachments', function (Blueprint $table) {
            if (Schema::hasColumn('procurement_comparison_attachments', 'saw_item_id')) {
                $table->dropIndex(['saw_item_id']);
                $table->dropColumn('saw_item_id');
            }
            if (Schema::hasColumn('procurement_comparison_attachments', 'is_saw_selected')) {
                $table->dropColumn('is_saw_selected');
            }
        });
    }
};