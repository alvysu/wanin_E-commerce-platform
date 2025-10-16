<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ProductController;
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

/*
|--------------------------------------------------------------------------
| Category Routes（分類路由）
|--------------------------------------------------------------------------
*/

// 公開路由
Route::get('/categories', [CategoryController::class, 'index'])
    ->name('api.categories.index');

Route::get('/categories/tree', [CategoryController::class, 'tree'])
    ->name('api.categories.tree');

// 需要認證的路由（僅 admin）
Route::middleware(CustomSanctumAuth::class)->group(function () {
    Route::post('/categories', [CategoryController::class, 'store'])
        ->name('api.categories.store');
    
    Route::patch('/categories/{id}', [CategoryController::class, 'update'])
        ->name('api.categories.update');
    
    Route::delete('/categories/{id}', [CategoryController::class, 'destroy'])
        ->name('api.categories.destroy');
});

/*
|--------------------------------------------------------------------------
| Product Routes（商品路由）
|--------------------------------------------------------------------------
*/

// 公開路由
Route::get('/products', [ProductController::class, 'index'])
    ->name('api.products.index');

Route::get('/products/{id}', [ProductController::class, 'show'])
    ->name('api.products.show');

// 需要認證的路由（seller 權限由 Policy 控制）
Route::middleware(CustomSanctumAuth::class)->group(function () {
    Route::post('/products', [ProductController::class, 'store'])
        ->name('api.products.store');
    
    Route::patch('/products/{id}', [ProductController::class, 'update'])
        ->name('api.products.update');
    
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])
        ->name('api.products.destroy');
});

/*
|--------------------------------------------------------------------------
| Seller Product Routes（賣家商品路由 - 語義化）
|--------------------------------------------------------------------------
| 這些路由提供更語義化的 URL，但底層使用相同的 ProductController
*/

Route::middleware(CustomSanctumAuth::class)->prefix('seller')->group(function () {
    Route::get('/products', [ProductController::class, 'index'])
        ->name('api.seller.products.index');
    
    Route::get('/products/{id}', [ProductController::class, 'show'])
        ->name('api.seller.products.show');
    
    Route::post('/products', [ProductController::class, 'store'])
        ->name('api.seller.products.store');
    
    Route::patch('/products/{id}', [ProductController::class, 'update'])
        ->name('api.seller.products.update');
    
    Route::delete('/products/{id}', [ProductController::class, 'destroy'])
        ->name('api.seller.products.destroy');
});

