<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立商品規格表（主規格，如：顏色、尺寸）
     */
    public function up(): void
    {
        Schema::create('product_options', function (Blueprint $table) {
            $table->id();
            
            // 關聯欄位
            $table->unsignedBigInteger('product_id')->comment('商品ID');
            
            // 規格基本資訊
            $table->string('name', 64)->comment('規格名稱（內部使用，如：color, size）');
            $table->string('display_name', 128)->comment('顯示名稱（如：顏色、尺寸）');
            
            // 排序與狀態
            $table->unsignedTinyInteger('sort_order')->default(0)->comment('排序順序');
            $table->boolean('is_active')->default(true)->comment('是否啟用');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 外鍵約束
            $table->foreign('product_id')->references('id')->on('products')->onDelete('cascade');
            
            // 索引
            $table->index('product_id', 'idx_product_options_product_id');
            $table->index(['product_id', 'is_active'], 'idx_product_options_product_active');
            $table->index('sort_order', 'idx_product_options_sort_order');
            
            // 唯一約束：同一商品不能有重複的規格名稱
            $table->unique(['product_id', 'name'], 'uk_product_options_product_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_options');
    }
};


