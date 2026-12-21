<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_consumable_summaries', function (Blueprint $table) {
            $table->id();
            $table->string('pr_no');
            $table->date('pr_date');
            $table->string('division');
            $table->string('pic');
            $table->string('vendor_name')->nullable();
            $table->date('procurement_date');
            $table->date('order_date');
            $table->date('delivery_date')->nullable(); // Null = Pending
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('manual_consumable_summary_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('manual_consumable_summary_id')
                  ->constrained('manual_consumable_summaries')
                  ->cascadeOnDelete();
            $table->string('item_name');
            $table->decimal('qty', 10, 2)->default(1);
            $table->string('unit', 50)->default('Pcs');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_consumable_summary_items');
        Schema::dropIfExists('manual_consumable_summaries');
    }
};
