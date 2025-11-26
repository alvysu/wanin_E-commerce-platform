<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 優化 payments 表的退款相關欄位
     * - 保留 refund_amount：作為匯總欄位，方便快速查詢
     * - 移除 refund_transaction_id 和 refund_reason：詳細資訊已記錄在 refunds 表
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // 移除不需要的欄位（詳細退款資訊已記錄在 refunds 表）
            $table->dropColumn([
                'refund_transaction_id',
                'refund_reason',
            ]);
            
            // 更新 refund_amount 的註解，說明這是匯總欄位
            // 注意：Laravel 不支援直接修改欄位註解，這裡只是說明
            // 實際使用時，refund_amount 應該通過 refunds 表計算後同步更新
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // 還原欄位
            $table->string('refund_transaction_id', 128)
                ->nullable()
                ->after('refund_amount')
                ->comment('退款交易序號');
            
            $table->text('refund_reason')
                ->nullable()
                ->after('refund_transaction_id')
                ->comment('退款原因');
        });
    }
};


