<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 建立 payment_logs 表，用於記錄支付過程中的所有操作和狀態變化
     * 包括：API 請求/回應、狀態變更、Webhook 通知、錯誤記錄等
     */
    public function up(): void
    {
        Schema::create('payment_logs', function (Blueprint $table) {
            $table->id();
            
            // 關聯到 payments 表
            $table->unsignedBigInteger('payment_id');
            
            // 操作類型（create, api_request, api_response, status_change, webhook, sync, error 等）
            $table->string('action', 32)
                ->index()
                ->comment('操作類型：create, api_request, api_response, status_change, webhook, sync, error');
            
            // 操作狀態（success, failed, pending）
            $table->string('status', 16)
                ->nullable()
                ->index()
                ->comment('操作狀態：success, failed, pending');
            
            // 狀態變更時記錄舊狀態和新狀態
            $table->string('old_status', 16)->nullable()->comment('舊狀態');
            $table->string('new_status', 16)->nullable()->comment('新狀態');
            
            // 請求/回應資料（JSON 格式）
            $table->json('request_data')->nullable()->comment('請求資料（JSON）');
            $table->json('response_data')->nullable()->comment('回應資料（JSON）');
            
            // 錯誤資訊
            $table->text('error_message')->nullable()->comment('錯誤訊息');
            $table->text('error_trace')->nullable()->comment('錯誤堆疊');
            
            // 額外資訊（JSON 格式）
            $table->json('metadata')->nullable()->comment('額外資訊（JSON）');
            
            // 操作來源（system, webhook, api, admin 等）
            $table->string('source', 32)
                ->default('system')
                ->index()
                ->comment('操作來源：system, webhook, api, admin');
            
            // IP 位址（用於追蹤）
            $table->string('ip_address', 45)->nullable()->comment('IP 位址');
            
            // 用戶代理（User Agent）
            $table->text('user_agent')->nullable()->comment('User Agent');
            
            $table->timestamps();
            
            // 外鍵約束
            $table->foreign('payment_id')
                ->references('id')
                ->on('payments')
                ->onDelete('cascade');
            
            // 索引優化
            $table->index(['payment_id', 'action'], 'idx_payment_logs_payment_action');
            $table->index(['payment_id', 'created_at'], 'idx_payment_logs_payment_created');
            $table->index(['action', 'status'], 'idx_payment_logs_action_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payment_logs');
    }
};

