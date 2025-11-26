<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立退款記錄表
     */
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            
            // 關聯欄位
            $table->unsignedBigInteger('payment_id')->comment('對應的支付交易ID');
            $table->unsignedBigInteger('order_id')->comment('訂單ID（方便查詢）');
            
            // 退款基本資訊
            $table->decimal('amount', 12, 2)->comment('退款金額');
            $table->string('status', 32)->default('pending')->comment('退款狀態：pending, processing, approved, rejected, completed, failed');
            $table->text('reason')->nullable()->comment('退款原因');
            
            // 金流相關
            $table->string('refund_transaction_id', 128)->nullable()->unique()->comment('金流退款交易序號（唯一）');
            $table->string('gateway_refund_id', 128)->nullable()->comment('金流商退款ID');
            $table->json('callback_data')->nullable()->comment('金流回調原始資料（JSON）');
            
            // 審核相關
            $table->unsignedBigInteger('approved_by')->nullable()->comment('審核人ID');
            $table->timestamp('approved_at')->nullable()->comment('審核時間');
            $table->text('rejection_reason')->nullable()->comment('拒絕原因（如果被拒絕）');
            
            // 重試機制
            $table->unsignedTinyInteger('retry_count')->default(0)->comment('重試次數');
            $table->unsignedTinyInteger('max_retries')->default(3)->comment('最大重試次數');
            $table->timestamp('last_retry_at')->nullable()->comment('最後重試時間');
            
            // 時間戳記
            $table->timestamp('completed_at')->nullable()->comment('退款完成時間');
            $table->timestamp('failed_at')->nullable()->comment('退款失敗時間');
            
            // 額外資訊
            $table->json('metadata')->nullable()->comment('額外資訊（JSON）');
            
            $table->timestamps();
            $table->softDeletes();
            
            // 外鍵約束
            $table->foreign('payment_id')->references('id')->on('payments')->onDelete('restrict');
            $table->foreign('order_id')->references('id')->on('orders')->onDelete('restrict');
            $table->foreign('approved_by')->references('id')->on('users')->onDelete('set null');
            
            // 索引
            $table->index('payment_id', 'idx_refunds_payment_id');
            $table->index('order_id', 'idx_refunds_order_id');
            $table->index('status', 'idx_refunds_status');
            $table->index(['status', 'retry_count'], 'idx_refunds_status_retry');
            $table->index('created_at', 'idx_refunds_created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};


