<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 在 cart_items 表中新增 product_sku_id 欄位
     * 用於記錄購物車項目對應的具體 SKU
     */
    public function up(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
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
            $table->index('product_sku_id', 'idx_cart_items_product_sku_id');
            
            // 修改唯一約束：允許同一商品的不同 SKU 在同一購物車中
            $table->dropUnique(['cart_id', 'product_id']);
            $table->unique(['cart_id', 'product_id', 'product_sku_id'], 'uk_cart_items_cart_product_sku');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cart_items', function (Blueprint $table) {
            // 恢復原來的唯一約束
            $table->dropUnique('uk_cart_items_cart_product_sku');
            $table->unique(['cart_id', 'product_id']);
            
            // 移除外鍵和索引
            $table->dropForeign(['product_sku_id']);
            $table->dropIndex('idx_cart_items_product_sku_id');
            $table->dropColumn('product_sku_id');
        });
    }
};

