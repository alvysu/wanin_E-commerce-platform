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
        if (Schema::hasColumn('order_status_transitions', 'created_at')) {
            DB::statement('ALTER TABLE `order_status_transitions` MODIFY COLUMN `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // 恢復為沒有預設值（如果需要）
        if (Schema::hasColumn('order_status_transitions', 'created_at')) {
            DB::statement('ALTER TABLE `order_status_transitions` MODIFY COLUMN `created_at` TIMESTAMP NULL');
        }
    }
};

