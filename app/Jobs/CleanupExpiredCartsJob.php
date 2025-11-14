<?php

namespace App\Jobs;

use App\Models\Cart;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CleanupExpiredCartsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $expiredCarts = Cart::where('expires_at', '<', now())->get();
        $count = $expiredCarts->count();

        foreach ($expiredCarts as $cart) {
            $cart->items()->delete();
            $cart->delete();
        }

        Log::info('Queued cleanup of expired carts completed', [
            'cleaned_carts' => $count,
        ]);
    }
}

