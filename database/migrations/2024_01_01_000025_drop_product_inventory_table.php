<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 移除 product_inventory 表
     * 統一使用 product_skus 表管理庫存
     */
    public function up(): void
    {
        Schema::dropIfExists('product_inventory');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('product_inventory', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id')->unique();
            $table->unsignedInteger('stock_qty')->default(0);
            $table->unsignedInteger('safety_stock')->default(0);
            $table->timestamp('updated_at');
            
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
        });
    }
};

