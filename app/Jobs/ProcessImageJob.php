<?php

namespace App\Jobs;

use App\Models\Image;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class ProcessImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public Image $image
    ) {
        // 設定 Queue 名稱
        $this->onQueue('images');
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $compressedPath = null;
        $thumbnailPath = null;
        
        try {
            // 重新載入圖片記錄（確保取得最新狀態）
            $this->image->refresh();
            
            // 檢查圖片是否已被刪除
            if ($this->image->trashed()) {
                Log::warning("圖片已被刪除，跳過處理: Image ID {$this->image->id}");
                return;
            }
            
            // 更新處理狀態
            $this->image->processing_status = 'processing';
            $this->image->save();

            $imageManager = new ImageManager(new Driver());
            $originalPath = Storage::disk('public')->path($this->image->original_path);

            if (!file_exists($originalPath)) {
                throw new \Exception("原始圖片檔案不存在: {$originalPath}");
            }

            // 讀取原始圖片
            $image = $imageManager->read($originalPath);

            // 處理壓縮圖片
            $compressedPath = $this->processCompressedImage($image, $imageManager);
            
            // 處理縮圖
            $thumbnailPath = $this->processThumbnail($image, $imageManager);

            // 更新圖片記錄
            $this->image->compressed_path = $compressedPath;
            $this->image->thumbnail_path = $thumbnailPath;
            $this->image->processing_status = 'completed';
            $this->image->save();

            Log::info("圖片處理完成: Image ID {$this->image->id}");
        } catch (\Exception $e) {
            Log::error("圖片處理失敗: Image ID {$this->image->id}, Error: {$e->getMessage()}");
            
            // 清理已建立的檔案
            if ($compressedPath && Storage::disk('public')->exists($compressedPath)) {
                Storage::disk('public')->delete($compressedPath);
            }
            if ($thumbnailPath && Storage::disk('public')->exists($thumbnailPath)) {
                Storage::disk('public')->delete($thumbnailPath);
            }
            
            $this->image->processing_status = 'failed';
            $this->image->save();

            throw $e;
        }
    }

    /**
     * 處理壓縮圖片
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image
     * @param ImageManager $imageManager
     * @return string
     */
    protected function processCompressedImage($image, ImageManager $imageManager): string
    {
        // 如果圖片寬度超過 1920px，則縮放
        $maxWidth = 1920;
        if ($image->width() > $maxWidth) {
            $image->scaleDown($maxWidth);
        }

        // 壓縮品質設定
        $directory = dirname($this->image->original_path);
        $fileName = pathinfo($this->image->original_path, PATHINFO_FILENAME);
        $extension = strtolower(pathinfo($this->image->original_path, PATHINFO_EXTENSION));
        $compressedFileName = "{$fileName}_compressed.{$extension}";
        $compressedPath = "{$directory}/{$compressedFileName}";
        $fullPath = Storage::disk('public')->path($compressedPath);

        // 確保目錄存在
        Storage::disk('public')->makeDirectory($directory);

        // 根據原始格式儲存壓縮圖片
        switch ($extension) {
            case 'png':
                $image->toPng(6)->save($fullPath);
                break;
            case 'gif':
                // GIF 保持原始格式
                // 注意：Intervention Image 的 GD driver 可能不支援動畫 GIF
                // 如果原始 GIF 是動畫，可能會轉為靜態圖片
                // 如果需要保留動畫，建議使用 Imagick driver 或直接複製原始檔案
                try {
                    $image->toGif()->save($fullPath);
                } catch (\Exception $e) {
                    // 如果轉換失敗，嘗試直接複製原始檔案（保留動畫）
                    $originalPath = Storage::disk('public')->path($this->image->original_path);
                    if (file_exists($originalPath) && strtolower(pathinfo($originalPath, PATHINFO_EXTENSION)) === 'gif') {
                        copy($originalPath, $fullPath);
                    } else {
                        throw $e;
                    }
                }
                break;
            case 'webp':
                // WebP 保持原始格式（保留透明度）
                $image->toWebp(85)->save($fullPath);
                break;
            default:
                // JPEG 或其他格式轉為 JPEG
                $image->toJpeg(85)->save($fullPath);
                break;
        }

        return $compressedPath;
    }

    /**
     * 處理縮圖
     *
     * @param \Intervention\Image\Interfaces\ImageInterface $image
     * @param ImageManager $imageManager
     * @return string
     */
    protected function processThumbnail($image, ImageManager $imageManager): string
    {
        // 讀取原始圖片（因為可能已經被壓縮處理修改）
        $originalPath = Storage::disk('public')->path($this->image->original_path);
        $thumbnailImage = $imageManager->read($originalPath);

        // 縮圖尺寸：300x300，使用 cover 模式（裁剪並保持比例）
        $thumbnailImage->cover(300, 300);

        // 儲存縮圖
        $directory = dirname($this->image->original_path);
        $fileName = pathinfo($this->image->original_path, PATHINFO_FILENAME);
        $extension = strtolower(pathinfo($this->image->original_path, PATHINFO_EXTENSION));
        $thumbnailFileName = "{$fileName}_thumb.{$extension}";
        $thumbnailPath = "{$directory}/{$thumbnailFileName}";
        $fullPath = Storage::disk('public')->path($thumbnailPath);

        // 確保目錄存在
        Storage::disk('public')->makeDirectory($directory);

        // 根據原始格式儲存縮圖（GIF 動畫在縮圖時會丟失，所以轉為靜態圖片）
        switch ($extension) {
            case 'png':
                $thumbnailImage->toPng(6)->save($fullPath);
                break;
            case 'gif':
                // GIF 縮圖轉為 JPEG（動畫在縮圖時會丟失）
                $thumbnailImage->toJpeg(85)->save($fullPath);
                break;
            case 'webp':
                // WebP 保持格式
                $thumbnailImage->toWebp(85)->save($fullPath);
                break;
            default:
                // JPEG 或其他格式轉為 JPEG
                $thumbnailImage->toJpeg(85)->save($fullPath);
                break;
        }

        return $thumbnailPath;
    }
}

