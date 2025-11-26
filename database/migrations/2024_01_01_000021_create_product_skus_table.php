<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立商品 SKU 表（規格組合、庫存、價格）
     */
    public function up(): void
    {
        Schema::create('product_skus', function (Blueprint $table) {
            $table->id();
            
            // 關聯欄位
            $table->unsignedBigInteger('product_id')->comment('商品ID');
            
            // SKU 基本資訊
            $table->string('sku_code', 64)->unique()->comment('SKU編碼（唯一）');
            $table->string('barcode', 128)->nullable()->unique()->comment('條碼（可選，唯一）');
            
            // 價格資訊（可覆蓋商品預設價格）
            $table->decimal('price', 12, 2)->nullable()->comment('SKU價格（如果為NULL則使用商品預設價格）');
            $table->decimal('cost_price', 12, 2)->nullable()->comment('成本價格（可選）');
            
            // 庫存資訊
            $table->unsignedInteger('stock_qty')->default(0)->comment('庫存數量');
            $table->unsignedInteger('safety_stock')->default(0)->comment('安全庫存');
            $table->unsignedInteger('reserved_qty')->default(0)->comment('預留數量（已下單但未付款）');
            
            // 狀態
            $table->boolean('is_active')->default(true)->comment('是否啟用');
            $table->boolean('is_default')->default(false)->comment('是否為預設SKU（商品無規格時使用）');
            
            // 額外資訊
            $table->string('image_url')->nullable()->comment('SKU圖片URL（可選）');
            $table->json('metadata')->nullable()->comment('額外資訊（JSON）');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 外鍵約束
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            
            // 索引
            $table->index('product_id', 'idx_product_skus_product_id');
            $table->index(['product_id', 'is_active'], 'idx_product_skus_product_active');
            $table->index('sku_code', 'idx_product_skus_sku_code');
            $table->index('stock_qty', 'idx_product_skus_stock_qty');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_skus');
    }
};


