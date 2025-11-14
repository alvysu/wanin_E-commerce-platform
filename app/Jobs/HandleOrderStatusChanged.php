<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class HandleOrderStatusChanged implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        private readonly int $orderId,
        private readonly string $fromStatus,
        private readonly string $toStatus,
        private readonly int $initiatorId,
        private readonly string $reason
    ) {
    }

    public function handle(): void
    {
        $order = Order::with(['items.product.seller'])->find($this->orderId);

        if (!$order) {
            Log::warning('Queued order status change processing skipped - order missing', [
                'order_id' => $this->orderId,
                'from_status' => $this->fromStatus,
                'to_status' => $this->toStatus,
                'initiator_id' => $this->initiatorId,
            ]);

            return;
        }

        Log::info('Queued order status change processing', [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'from_status' => $this->fromStatus,
            'to_status' => $this->toStatus,
            'initiator_id' => $this->initiatorId,
            'reason' => $this->reason,
            'items_count' => $order->items->count(),
        ]);
    }
}

