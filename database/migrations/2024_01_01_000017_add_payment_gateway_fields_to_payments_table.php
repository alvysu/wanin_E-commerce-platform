<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 擴充 payments 表，加入金流串接所需欄位
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // 支付方式（credit_card、bank_transfer、third_party、apple_pay、google_pay 等）
            $table->string('payment_method', 32)
                ->nullable()
                ->after('status')
                ->comment('支付方式：credit_card, bank_transfer, third_party, apple_pay, google_pay');
            
            // 金流商（spgateway、ecpay、newebpay、stripe、paypal 等）
            $table->string('payment_gateway', 32)
                ->nullable()
                ->after('payment_method')
                ->comment('金流商：spgateway, ecpay, newebpay, stripe, paypal');
            
            // 金流交易序號（唯一，由金流商產生）
            $table->string('transaction_id', 128)
                ->nullable()
                ->unique()
                ->after('payment_gateway')
                ->comment('金流交易序號（唯一）');
            
            // 金流商訂單號（由系統產生，傳給金流商）
            $table->string('gateway_order_no', 64)
                ->nullable()
                ->unique()
                ->after('transaction_id')
                ->comment('金流商訂單號（唯一）');
            
            // 支付頁面 URL（用於導向用戶到支付頁面）
            $table->text('payment_url')
                ->nullable()
                ->after('gateway_order_no')
                ->comment('支付頁面 URL');
            
            // 回調原始資料（JSON 格式，儲存金流商回傳的完整資料）
            $table->json('callback_data')
                ->nullable()
                ->after('payment_url')
                ->comment('回調原始資料（JSON）');
            
            // 退款金額（累計退款金額）
            $table->decimal('refund_amount', 12, 2)
                ->default(0.00)
                ->after('callback_data')
                ->comment('退款金額（累計）');
            
            // 退款交易序號（最後一次退款的交易序號）
            $table->string('refund_transaction_id', 128)
                ->nullable()
                ->after('refund_amount')
                ->comment('退款交易序號');
            
            // 退款原因（最後一次退款的原因）
            $table->text('refund_reason')
                ->nullable()
                ->after('refund_transaction_id')
                ->comment('退款原因');
            
            // 支付時間（實際完成支付的時間）
            $table->timestamp('paid_at')
                ->nullable()
                ->after('refund_reason')
                ->comment('支付完成時間');
            
            // 支付過期時間（超過此時間未支付則失效）
            $table->timestamp('expired_at')
                ->nullable()
                ->after('paid_at')
                ->comment('支付過期時間');
            
            // 額外資訊（JSON 格式，儲存其他自訂資料）
            $table->json('metadata')
                ->nullable()
                ->after('expired_at')
                ->comment('額外資訊（JSON）');
            
            // 新增索引以提升查詢效能
            $table->index('payment_method', 'idx_payments_payment_method');
            $table->index('payment_gateway', 'idx_payments_payment_gateway');
            $table->index('status', 'idx_payments_status');
            $table->index(['status', 'payment_gateway'], 'idx_payments_status_gateway');
            $table->index('expired_at', 'idx_payments_expired_at');
            $table->index('paid_at', 'idx_payments_paid_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // 移除索引
            $table->dropIndex('idx_payments_payment_method');
            $table->dropIndex('idx_payments_payment_gateway');
            $table->dropIndex('idx_payments_status');
            $table->dropIndex('idx_payments_status_gateway');
            $table->dropIndex('idx_payments_expired_at');
            $table->dropIndex('idx_payments_paid_at');
            
            // 移除欄位（注意：unique 索引會自動移除）
            $table->dropColumn([
                'payment_method',
                'payment_gateway',
                'transaction_id',
                'gateway_order_no',
                'payment_url',
                'callback_data',
                'refund_amount',
                'refund_transaction_id',
                'refund_reason',
                'paid_at',
                'expired_at',
                'metadata',
            ]);
        });
    }
};

