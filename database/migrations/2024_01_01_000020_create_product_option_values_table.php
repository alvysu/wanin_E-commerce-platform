<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立商品規格值表（子規格，如：紅色、XL）
     */
    public function up(): void
    {
        Schema::create('product_option_values', function (Blueprint $table) {
            $table->id();
            
            // 關聯欄位
            $table->unsignedBigInteger('product_option_id')->comment('商品規格ID');
            
            // 規格值基本資訊
            $table->string('value', 64)->comment('規格值（內部使用，如：red, xl）');
            $table->string('display_value', 128)->comment('顯示值（如：紅色、XL）');
            
            // 可選：規格值的額外資訊
            $table->string('color_code', 7)->nullable()->comment('顏色代碼（如：#FF0000，僅顏色規格使用）');
            $table->string('image_url')->nullable()->comment('規格值圖片URL（如：顏色樣本圖）');
            
            // 排序與狀態
            $table->unsignedTinyInteger('sort_order')->default(0)->comment('排序順序');
            $table->boolean('is_active')->default(true)->comment('是否啟用');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 外鍵約束
            $table->foreign('product_option_id')->references('id')->on('product_options')->onDelete('cascade');
            
            // 索引
            $table->index('product_option_id', 'idx_product_option_values_option_id');
            $table->index(['product_option_id', 'is_active'], 'idx_product_option_values_option_active');
            $table->index('sort_order', 'idx_product_option_values_sort_order');
            
            // 唯一約束：同一規格不能有重複的規格值
            $table->unique(['product_option_id', 'value'], 'uk_product_option_values_option_value');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_option_values');
    }
};


