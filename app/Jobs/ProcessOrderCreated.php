<?php

namespace App\Jobs;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessOrderCreated implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param array<int> $orderIds
     */
    public function __construct(
        private readonly array $orderIds,
        private readonly ?int $initiatorId
    ) {
    }

    public function handle(): void
    {
        $orders = Order::with(['items.product.seller'])
            ->whereIn('id', $this->orderIds)
            ->get();

        foreach ($orders as $order) {
            Log::info('Queued order created processing', [
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status,
                'total_amount' => $order->total_amount,
                'initiator_id' => $this->initiatorId,
                'items_count' => $order->items->count(),
            ]);
        }
    }
}

