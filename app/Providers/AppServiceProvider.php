<?php

namespace App\Providers;

use App\Models\Product;
use App\Policies\ProductPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // 註冊 Policy
        // 告訴 Laravel：之後只要檢查 Product 的權限，就去問 ProductPolicy。
        // 放在 AppServiceProvider::boot()，專門做「啟動時的設定」。
        Gate::policy(Product::class, ProductPolicy::class);
    }
}
