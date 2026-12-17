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
       Schema::create('inventory_allocations', function (Blueprint $table) {
    $table->id();
    $table->unsignedBigInteger('goods_receipt_item_id')->nullable(); // sesuaikan FK jika tabel goods_receipt_items sudah ada
    $table->enum('target_inventory_type', ['office', 'exim', 'domestic']);
    $table->foreignId('target_division_id')->nullable()->constrained('departments')->nullOnDelete();
    $table->unsignedInteger('quantity_allocated');
    $table->foreignId('allocated_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('allocated_at')->nullable();
    $table->text('notes')->nullable();
    $table->timestamps();
});

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
