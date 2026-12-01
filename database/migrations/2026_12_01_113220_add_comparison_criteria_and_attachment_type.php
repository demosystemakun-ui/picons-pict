<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('procurement_vendors')) {
            Schema::table('procurement_vendors', function (Blueprint $table) {
                if (!Schema::hasColumn('procurement_vendors', 'rating_star')) {
                    $table->decimal('rating_star', 3, 2)->default(0)->after('estimated_delivery');
                }
                if (!Schema::hasColumn('procurement_vendors', 'sold_count')) {
                    $table->unsignedBigInteger('sold_count')->default(0)->after('rating_star');
                }
                if (!Schema::hasColumn('procurement_vendors', 'review_count')) {
                    $table->unsignedBigInteger('review_count')->default(0)->after('sold_count');
                }
                if (!Schema::hasColumn('procurement_vendors', 'saw_score')) {
                    $table->decimal('saw_score', 6, 4)->nullable()->after('review_count');
                }
            });
        }

        if (Schema::hasTable('procurement_comparison_attachments')) {
            Schema::table('procurement_comparison_attachments', function (Blueprint $table) {
                if (!Schema::hasColumn('procurement_comparison_attachments', 'attachment_type')) {
                    $table->string('attachment_type', 20)->default('invoice')->after('mode');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('procurement_vendors')) {
            Schema::table('procurement_vendors', function (Blueprint $table) {
                foreach (['rating_star', 'sold_count', 'review_count', 'saw_score'] as $col) {
                    if (Schema::hasColumn('procurement_vendors', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('procurement_comparison_attachments')) {
            Schema::table('procurement_comparison_attachments', function (Blueprint $table) {
                if (Schema::hasColumn('procurement_comparison_attachments', 'attachment_type')) {
                    $table->dropColumn('attachment_type');
                }
            });
        }
    }
};