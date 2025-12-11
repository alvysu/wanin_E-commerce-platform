<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->morphs('imageable'); // imageable_type, imageable_id (多態關聯)
            $table->string('original_path', 500); // 原始圖片路徑
            $table->string('compressed_path', 500)->nullable(); // 壓縮後圖片路徑
            $table->string('thumbnail_path', 500)->nullable(); // 縮圖路徑
            $table->unsignedInteger('width')->nullable(); // 寬度
            $table->unsignedInteger('height')->nullable(); // 高度
            $table->unsignedBigInteger('file_size')->nullable(); // 檔案大小（bytes）
            $table->string('mime_type', 100)->nullable(); // MIME類型
            $table->unsignedInteger('sort_order')->default(0); // 排序
            $table->string('alt_text', 255)->nullable(); // 替代文字
            $table->boolean('is_primary')->default(false); // 是否為主圖
            $table->string('processing_status', 20)->default('pending'); // 處理狀態: pending, processing, completed, failed
            $table->timestamps();
            $table->softDeletes();

            // 索引（morphs 已自帶 imageable_type + imageable_id index，這裡不用再建一次）
            $table->index('sort_order');
            $table->index('is_primary');
            $table->index('processing_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};

