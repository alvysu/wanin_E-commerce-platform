<?php

namespace App\Services;

use App\Jobs\ProcessImageJob;
use App\Models\Image;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class ImageService
{
    protected ImageManager $imageManager;

    public function __construct()
    {
        $this->imageManager = new ImageManager(new Driver());
    }

    /**
     * 上傳多張圖片
     *
     * @param array $files
     * @param Model $imageable
     * @param array $altTexts
     * @param int|null $primaryIndex
     * @return array
     */
    public function uploadImages(array $files, Model $imageable, array $altTexts = [], ?int $primaryIndex = null): array
    {
        DB::beginTransaction();

        $uploadedImages = [];
        $uploadedPaths = []; // 追蹤已上傳的檔案路徑，用於失敗時清理

        try {
            $maxSortOrder = Image::where('imageable_type', get_class($imageable))
                ->where('imageable_id', $imageable->id)
                ->max('sort_order') ?? -1;

            foreach ($files as $index => $file) {
                $image = $this->uploadSingleImage($file, $imageable, $maxSortOrder + $index + 1);
                $uploadedPaths[] = $image->original_path; // 記錄已上傳的檔案路徑
                
                // 設定替代文字
                if (isset($altTexts[$index])) {
                    $image->alt_text = $altTexts[$index];
                    $image->save();
                }

                // 設定主圖
                if ($primaryIndex !== null && $index === $primaryIndex) {
                    // 取消其他主圖標記
                    Image::where('imageable_type', get_class($imageable))
                        ->where('imageable_id', $imageable->id)
                        ->where('id', '!=', $image->id)
                        ->update(['is_primary' => false]);
                    
                    $image->is_primary = true;
                    $image->save();
                }

                // 將圖片處理任務加入 Queue
                ProcessImageJob::dispatch($image);

                $uploadedImages[] = $image;
            }

            DB::commit();

            return $uploadedImages;
        } catch (\Exception $e) {
            DB::rollBack();
            
            // 清理已上傳的檔案（因為資料庫已回滾，記錄不存在）
            foreach ($uploadedPaths as $path) {
                if ($path && Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            }
            
            throw $e;
        }
    }

    /**
     * 上傳單張圖片
     *
     * @param UploadedFile $file
     * @param Model $imageable
     * @param int $sortOrder
     * @return Image
     */
    protected function uploadSingleImage(UploadedFile $file, Model $imageable, int $sortOrder): Image
    {
        $storedPath = null;
        
        try {
            // 生成檔案名稱
            $fileName = $this->generateFileName($file);
            $directory = $this->getImageDirectory($imageable);
            $path = $directory . '/' . $fileName;

            // 儲存原始圖片
            $storedPath = $file->storeAs($directory, $fileName, 'public');

            // 取得圖片資訊
            $imageInfo = $this->getImageInfo($file);

            // 建立圖片記錄
            $image = Image::create([
                'imageable_type' => get_class($imageable),
                'imageable_id' => $imageable->id,
                'original_path' => $storedPath,
                'width' => $imageInfo['width'],
                'height' => $imageInfo['height'],
                'file_size' => $imageInfo['file_size'],
                'mime_type' => $imageInfo['mime_type'],
                'sort_order' => $sortOrder,
                'processing_status' => 'pending',
            ]);

            return $image;
        } catch (\Exception $e) {
            // 如果建立記錄失敗，清理已儲存的檔案
            if ($storedPath && Storage::disk('public')->exists($storedPath)) {
                Storage::disk('public')->delete($storedPath);
            }
            throw $e;
        }
    }

    /**
     * 生成檔案名稱
     *
     * @param UploadedFile $file
     * @return string
     */
    protected function generateFileName(UploadedFile $file): string
    {
        // 從 MIME 類型推斷擴展名（更安全，避免偽造擴展名）
        $mimeType = $file->getMimeType();
        $extension = match ($mimeType) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
            default => $file->getClientOriginalExtension(), // 回退到原始擴展名
        };
        
        // 驗證擴展名是否在允許列表中
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (!in_array(strtolower($extension), $allowedExtensions, true)) {
            // 如果不在允許列表中，使用 jpg 作為預設值
            $extension = 'jpg';
        }
        
        $timestamp = now()->format('YmdHis');
        $random = str()->random(8);
        
        return "{$timestamp}_{$random}.{$extension}";
    }

    /**
     * 取得圖片儲存目錄
     *
     * @param Model $imageable
     * @return string
     */
    protected function getImageDirectory(Model $imageable): string
    {
        $type = class_basename($imageable);
        $id = $imageable->id;
        
        return "images/{$type}/{$id}";
    }

    /**
     * 取得圖片資訊
     *
     * @param UploadedFile $file
     * @return array
     */
    protected function getImageInfo(UploadedFile $file): array
    {
        $image = $this->imageManager->read($file->getRealPath());
        
        return [
            'width' => $image->width(),
            'height' => $image->height(),
            'file_size' => $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ];
    }

    /**
     * 更新圖片排序
     *
     * @param array $imageIds
     * @return void
     */
    public function updateSortOrder(array $imageIds): void
    {
        DB::transaction(function () use ($imageIds) {
            // 移除重複的 ID 並重新索引
            $uniqueImageIds = array_values(array_unique($imageIds));
            
            foreach ($uniqueImageIds as $index => $imageId) {
                Image::where('id', $imageId)->update(['sort_order' => $index + 1]);
            }
        });
    }

    /**
     * 設定主圖
     *
     * @param Image $image
     * @return void
     */
    public function setPrimary(Image $image): void
    {
        DB::transaction(function () use ($image) {
            // 取消同一個 imageable 的其他主圖標記
            Image::where('imageable_type', $image->imageable_type)
                ->where('imageable_id', $image->imageable_id)
                ->where('id', '!=', $image->id)
                ->update(['is_primary' => false]);
            
            // 設定新的主圖
            $image->is_primary = true;
            $image->save();
        });
    }

    /**
     * 刪除圖片
     *
     * @param Image $image
     * @return void
     */
    public function deleteImage(Image $image): void
    {
        DB::transaction(function () use ($image) {
            // 刪除檔案
            if ($image->original_path && Storage::disk('public')->exists($image->original_path)) {
                Storage::disk('public')->delete($image->original_path);
            }
            if ($image->compressed_path && Storage::disk('public')->exists($image->compressed_path)) {
                Storage::disk('public')->delete($image->compressed_path);
            }
            if ($image->thumbnail_path && Storage::disk('public')->exists($image->thumbnail_path)) {
                Storage::disk('public')->delete($image->thumbnail_path);
            }

            // 刪除記錄
            $image->delete();
        });
    }

    /**
     * 取得圖片列表
     *
     * @param Model $imageable
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getImages(Model $imageable)
    {
        return Image::where('imageable_type', get_class($imageable))
            ->where('imageable_id', $imageable->id)
            ->orderBy('sort_order')
            ->get();
    }
}

