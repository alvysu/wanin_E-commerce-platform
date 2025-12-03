<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * 添加銀行帳號欄位到退款表
     */
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->string('bank_name', 100)->nullable()->after('reason')->comment('銀行名稱');
            $table->string('bank_code', 20)->nullable()->after('bank_name')->comment('銀行代碼');
            $table->string('account_number', 50)->nullable()->after('bank_code')->comment('帳號');
            $table->string('account_name', 100)->nullable()->after('account_number')->comment('戶名');
            $table->string('branch_name', 100)->nullable()->after('account_name')->comment('分行名稱');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropColumn([
                'bank_name',
                'bank_code',
                'account_number',
                'account_name',
                'branch_name',
            ]);
        });
    }
};

