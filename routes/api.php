<?php

use App\Http\Controllers\AuthController;
use App\Http\Middleware\CustomSanctumAuth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| 這裡註冊應用程式的 API 路由。
| 這些路由會自動加上 /api 前綴。
|
*/

// 公開路由 - 不需要認證
Route::prefix('auth')->group(function () {
    // 使用者登入
    Route::post('/login', [AuthController::class, 'login'])
        ->name('api.auth.login');
    
    // 使用者註冊
    Route::post('/register', [AuthController::class, 'register'])
        ->name('api.auth.register');
});

// 需要認證的路由 - 直接使用 middleware 類別
Route::middleware(CustomSanctumAuth::class)->prefix('auth')->group(function () {
    // 獲取當前用戶資訊
    Route::get('/me', [AuthController::class, 'me'])
        ->name('api.auth.me');
    
    // 使用者登出
    Route::post('/logout', [AuthController::class, 'logout'])
        ->name('api.auth.logout');
});

