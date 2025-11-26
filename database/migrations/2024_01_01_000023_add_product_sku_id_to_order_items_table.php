<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 在 order_items 表中新增 product_sku_id 欄位
     * 用於記錄訂單項目對應的具體 SKU
     */
    public function up(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_sku_id')
                ->nullable()
                ->after('product_id')
                ->comment('商品SKU ID（如果商品有規格則記錄具體SKU）');
            
            // 外鍵約束
            $table->foreign('product_sku_id')
                ->references('id')
                ->on('product_skus')
                ->onDelete('set null');
            
            // 索引
            $table->index('product_sku_id', 'idx_order_items_product_sku_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropForeign(['product_sku_id']);
            $table->dropIndex('idx_order_items_product_sku_id');
            $table->dropColumn('product_sku_id');
        });
    }
};


