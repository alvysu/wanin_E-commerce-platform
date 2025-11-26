<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立 SKU 與規格值的中間表（多對多關聯）
     * 一個 SKU 可以對應多個規格值（如：紅色+XL）
     */
    public function up(): void
    {
        Schema::create('product_sku_option_values', function (Blueprint $table) {
            $table->id();
            
            // 關聯欄位
            $table->unsignedBigInteger('product_sku_id')->comment('商品SKU ID');
            $table->unsignedBigInteger('product_option_value_id')->comment('商品規格值ID');
            
            $table->timestamps();
            
            // 外鍵約束
            $table->foreign('product_sku_id')->references('id')->on('product_skus')->onDelete('cascade');
            $table->foreign('product_option_value_id')->references('id')->on('product_option_values')->onDelete('cascade');
            
            // 索引
            $table->index('product_sku_id', 'idx_sku_option_values_sku_id');
            $table->index('product_option_value_id', 'idx_sku_option_values_option_value_id');
            
            // 唯一約束：同一 SKU 不能有重複的規格值組合
            $table->unique(['product_sku_id', 'product_option_value_id'], 'uk_sku_option_values_sku_option');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_sku_option_values');
    }
};


