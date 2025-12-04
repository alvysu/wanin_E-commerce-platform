<?php

namespace App\Jobs;

use App\Services\StockWarningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CheckStockWarningsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * 預警間隔時間（小時）
     */
    public int $warningIntervalHours;

    /**
     * 要檢查的 SKU ID 列表（可選，如果為 null 則檢查所有低庫存 SKU）
     */
    public ?array $skuIds;

    /**
     * Create a new job instance.
     */
    public function __construct(?array $skuIds = null, int $warningIntervalHours = 24)
    {
        $this->skuIds = $skuIds;
        $this->warningIntervalHours = $warningIntervalHours;
    }

    /**
     * Execute the job.
     */
    public function handle(StockWarningService $stockWarningService): void
    {
        try {
            $warnedSkus = $stockWarningService->checkAndHandleWarnings($this->skuIds, $this->warningIntervalHours);
            
            Log::info('庫存預警檢查完成', [
                'warned_skus_count' => count($warnedSkus),
                'warning_interval_hours' => $this->warningIntervalHours,
                'checked_sku_ids' => $this->skuIds,
            ]);
        } catch (\Exception $e) {
            Log::error('庫存預警檢查失敗', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            throw $e;
        }
    }
}

