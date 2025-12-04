<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 添加促銷相關欄位到 product_skus 表
     */
    public function up(): void
    {
        Schema::table('product_skus', function (Blueprint $table) {
            // 促銷價格欄位
            $table->decimal('promotional_price', 12, 2)->nullable()->after('cost_price')->comment('促銷價格');
            $table->timestamp('promotion_start_at')->nullable()->after('promotional_price')->comment('促銷開始時間');
            $table->timestamp('promotion_end_at')->nullable()->after('promotion_start_at')->comment('促銷結束時間');
            
            // 庫存預警相關欄位
            $table->timestamp('last_stock_warning_at')->nullable()->after('reserved_qty')->comment('最後一次庫存預警時間');
            
            // 索引
            $table->index(['promotion_start_at', 'promotion_end_at'], 'idx_product_skus_promotion_dates');
            $table->index('last_stock_warning_at', 'idx_product_skus_last_stock_warning');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('product_skus', function (Blueprint $table) {
            $table->dropIndex('idx_product_skus_promotion_dates');
            $table->dropIndex('idx_product_skus_last_stock_warning');
            $table->dropColumn([
                'promotional_price',
                'promotion_start_at',
                'promotion_end_at',
                'last_stock_warning_at',
            ]);
        });
    }
};


