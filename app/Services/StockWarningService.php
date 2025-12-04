<?php

namespace App\Services;

use App\Models\ProductSku;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Collection;

class StockWarningService
{
    /**
     * 檢查並處理庫存預警
     * 
     * @param ProductSku|Collection|array|null $skus 要檢查的 SKU，如果為 null 則檢查所有低庫存 SKU
     * @param int|null $warningIntervalHours 預警間隔時間（小時）
     * @return array 返回預警的 SKU 列表
     */
    public function checkAndHandleWarnings($skus = null, ?int $warningIntervalHours = 24): array
    {
        $warnedSkus = [];

        if ($skus === null) {
            // 檢查所有低於安全庫存的 SKU
            $skus = ProductSku::whereColumn('stock_qty', '<=', 'safety_stock')
                ->where('is_active', true)
                ->with('product:id,name')
                ->get();
        } elseif (is_array($skus)) {
            $skus = ProductSku::whereIn('id', $skus)
                ->with('product:id,name')
                ->get();
        } elseif ($skus instanceof ProductSku) {
            // 確保 product 關聯已載入
            if (!$skus->relationLoaded('product')) {
                $skus->load('product:id,name');
            }
            $skus = collect([$skus]);
        }

        foreach ($skus as $sku) {
            if ($sku->needsStockWarning($warningIntervalHours)) {
                $this->sendWarning($sku);
                $sku->markStockWarningSent();
                $warnedSkus[] = $sku;
            }
        }

        return $warnedSkus;
    }

    /**
     * 發送庫存預警通知
     * 
     * @param ProductSku $sku
     */
    protected function sendWarning(ProductSku $sku): void
    {
        $product = $sku->product;
        $message = sprintf(
            '庫存預警：商品 "%s" (SKU: %s) 庫存不足。當前庫存：%d，安全庫存：%d，可用庫存：%d',
            $product->name ?? '未知商品',
            $sku->sku_code,
            $sku->stock_qty,
            $sku->safety_stock,
            $sku->available_stock
        );

        // 記錄到日誌
        Log::warning('庫存預警', [
            'sku_id' => $sku->id,
            'sku_code' => $sku->sku_code,
            'product_id' => $sku->product_id,
            'product_name' => $product->name ?? null,
            'stock_qty' => $sku->stock_qty,
            'safety_stock' => $sku->safety_stock,
            'available_stock' => $sku->available_stock,
            'reserved_qty' => $sku->reserved_qty,
        ]);

        // 這裡可以擴展其他通知方式，例如：
        // - 發送郵件通知
        // - 發送簡訊通知
        // - 推送到管理後台
        // - 發送到 Slack/Discord 等即時通訊工具
    }

    /**
     * 獲取所有需要預警的 SKU
     * 
     * @param int|null $warningIntervalHours 預警間隔時間（小時）
     * @return Collection
     */
    public function getSkusNeedingWarning(?int $warningIntervalHours = 24): Collection
    {
        $query = ProductSku::whereColumn('stock_qty', '<=', 'safety_stock')
            ->where('is_active', true)
            ->with('product:id,name');

        // 如果設置了預警間隔，過濾掉在間隔時間內已預警的 SKU
        if ($warningIntervalHours !== null) {
            $query->where(function ($q) use ($warningIntervalHours) {
                $q->whereNull('last_stock_warning_at')
                    ->orWhereRaw('TIMESTAMPDIFF(HOUR, last_stock_warning_at, NOW()) >= ?', [$warningIntervalHours]);
            });
        }

        return $query->get()->filter(function ($sku) use ($warningIntervalHours) {
            return $sku->needsStockWarning($warningIntervalHours);
        });
    }
}

