<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 修改 created_at 欄位，添加預設值
        // 注意：MySQL 需要先刪除再重新添加欄位才能修改預設值
        if (Schema::hasColumn('stock_movements', 'created_at')) {
            // 對於 MySQL，我們需要修改欄位定義
            DB::statement('ALTER TABLE `stock_movements` MODIFY COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 恢復為沒有預設值（如果需要）
        if (Schema::hasColumn('stock_movements', 'created_at')) {
            DB::statement('ALTER TABLE `stock_movements` MODIFY COLUMN `created_at` TIMESTAMP NULL');
        }
    }
};

