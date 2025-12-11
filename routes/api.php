<?php

use App\Http\Controllers\TestController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductOptionController;
use App\Http\Controllers\ProductOptionValueController;
use App\Http\Controllers\ProductSkuController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Middleware\CustomSanctumAuth;
use Illuminate\Support\Facades\Route;

Route::get('/test', [TestController::class, 'test']);

Route::post('/payment/webhook', [PaymentWebhookController::class, 'handle'])
    ->name('api.payment.webhook');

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
| Product Routes（商品路由 - 公開瀏覽）
|--------------------------------------------------------------------------
| 這些路由用於一般用戶瀏覽商品，不包含管理功能
*/

// 公開路由 - 商品瀏覽
Route::get('/products', [ProductController::class, 'index'])
    ->name('api.products.index');

Route::get('/products/{id}', [ProductController::class, 'show'])
    ->name('api.products.show');

/*
|--------------------------------------------------------------------------
| Seller Product Routes（賣家商品路由 - 完整 CRUD）
|--------------------------------------------------------------------------
| 這些路由專門提供賣家的商品管理功能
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

/*
|--------------------------------------------------------------------------
| Product Option Routes（商品規格路由）
|--------------------------------------------------------------------------
| 商品規格管理功能，需要認證且僅商品擁有者可以操作
*/

Route::middleware(CustomSanctumAuth::class)->group(function () {
    // 建立商品規格
    Route::post('/products/{product}/options', [ProductOptionController::class, 'store'])
        ->name('api.products.options.store');
    
    // 更新商品規格
    Route::put('/products/options/{option}', [ProductOptionController::class, 'update'])
        ->name('api.products.options.update');
    
    // 刪除商品規格
    Route::delete('/products/options/{option}', [ProductOptionController::class, 'destroy'])
        ->name('api.products.options.destroy');
});

/*
|--------------------------------------------------------------------------
| Product Option Value Routes（商品規格值路由）
|--------------------------------------------------------------------------
| 商品規格值管理功能，需要認證且僅商品擁有者可以操作
*/

Route::middleware(CustomSanctumAuth::class)->group(function () {
    // 建立規格值
    Route::post('/products/options/{option}/values', [ProductOptionValueController::class, 'store'])
        ->name('api.products.options.values.store');
    
    // 更新規格值
    Route::put('/products/options/values/{value}', [ProductOptionValueController::class, 'update'])
        ->name('api.products.options.values.update');
    
    // 刪除規格值
    Route::delete('/products/options/values/{value}', [ProductOptionValueController::class, 'destroy'])
        ->name('api.products.options.values.destroy');
});

/*
|--------------------------------------------------------------------------
| Product SKU Routes（商品 SKU 路由）
|--------------------------------------------------------------------------
| 商品 SKU 管理功能，需要認證且僅商品擁有者可以操作
*/

Route::middleware(CustomSanctumAuth::class)->group(function () {
    // 建立 SKU
    Route::post('/products/{product}/skus', [ProductSkuController::class, 'store'])
        ->name('api.products.skus.store');
    
    // 取得單一 SKU 詳情
    Route::get('/products/skus/{sku}', [ProductSkuController::class, 'show'])
        ->name('api.products.skus.show');
    
    // 更新 SKU
    Route::put('/products/skus/{sku}', [ProductSkuController::class, 'update'])
        ->name('api.products.skus.update');
});

/*
|--------------------------------------------------------------------------
| Cart Routes（購物車路由）
|--------------------------------------------------------------------------
| 購物車功能使用 Cookie 管理，支援匿名購物車
| Cookie 名稱：cart_sid，過期時間：7天
*/

// 購物車公開路由（支援匿名購物車）
Route::prefix('cart')->group(function () {
    // 查看購物車
    Route::get('/', [CartController::class, 'index'])
        ->name('api.cart.index');

    // 匿名加入商品到購物車（使用 cookie sid）
    Route::post('/items', [CartController::class, 'store'])
        ->name('api.cart.items.store.public');
    
    // 更新購物車商品數量
    Route::patch('/items/{id}', [CartController::class, 'update'])
        ->name('api.cart.items.update');
    
    // 從購物車移除商品
    Route::delete('/items/{id}', [CartController::class, 'destroy'])
        ->name('api.cart.items.destroy');
    
    // 清空購物車
    Route::delete('/', [CartController::class, 'clear'])
        ->name('api.cart.clear');
});

// 需要認證的購物車路由
Route::middleware(CustomSanctumAuth::class)->prefix('cart')->group(function () {
    // 已登入加入商品到購物車（使用 user_id 購物車）
    Route::post('/user/items', [CartController::class, 'store'])
        ->name('api.cart.user.items.store');
    // 查看使用者購物車
    Route::get('/user', [CartController::class, 'userCart'])
        ->name('api.cart.user');
    
    // 合併匿名購物車到使用者購物車
    Route::post('/merge', [CartController::class, 'merge'])
        ->name('api.cart.merge');
});

/*
|--------------------------------------------------------------------------
| Order Routes（訂單路由）
|--------------------------------------------------------------------------
| 訂單功能需要認證，支援買家和賣家查看
*/

Route::middleware(CustomSanctumAuth::class)->prefix('orders')->group(function () {
    // 建立訂單（從購物車）
    Route::post('/', [OrderController::class, 'store'])
        ->name('api.orders.store');
    
    // 取得訂單列表（買家看自己的，賣家看賣給自己的）
    Route::get('/', [OrderController::class, 'index'])
        ->name('api.orders.index');
    
    // 訂單統計（需放在動態參數前，避免被 {id} 攔截）
    Route::get('/stats', [OrderController::class, 'stats'])
        ->name('api.orders.stats');

    // 取得單一訂單詳情
    Route::get('/{id}', [OrderController::class, 'show'])
        ->whereNumber('id')
        ->name('api.orders.show');
    
    // 訂單狀態查詢
    Route::get('/{id}/status', [OrderController::class, 'status'])
        ->whereNumber('id')
        ->name('api.orders.status');
    
    // 訂單狀態歷史
    Route::get('/{id}/transitions', [OrderController::class, 'transitions'])
        ->whereNumber('id')
        ->name('api.orders.transitions');
    
    // 訂單狀態轉換
    Route::post('/{id}/pay', [OrderController::class, 'pay'])
        ->whereNumber('id')
        ->name('api.orders.pay');
    
    Route::post('/{id}/ship', [OrderController::class, 'ship'])
        ->whereNumber('id')
        ->name('api.orders.ship');
    
    Route::post('/{id}/complete', [OrderController::class, 'complete'])
        ->whereNumber('id')
        ->name('api.orders.complete');
    
    Route::post('/{id}/cancel', [OrderController::class, 'cancel'])
        ->whereNumber('id')
        ->name('api.orders.cancel');
    
    Route::post('/{id}/refund', [OrderController::class, 'refund'])
        ->whereNumber('id')
        ->name('api.orders.refund');
});

/*
|--------------------------------------------------------------------------
| Payment Routes（支付路由）
|--------------------------------------------------------------------------
| 支付功能需要認證，用於處理第三方金流整合
*/

Route::middleware(CustomSanctumAuth::class)->prefix('payments')->group(function () {
    // 為訂單建立支付
    Route::post('/orders/{orderId}', [PaymentController::class, 'createPayment'])
        ->whereNumber('orderId')
        ->name('api.payments.create');
    
    // 查詢支付狀態
    Route::get('/{paymentId}', [PaymentController::class, 'getPaymentStatus'])
        ->whereNumber('paymentId')
        ->name('api.payments.status');
    
    // 查詢訂單的所有支付記錄
    Route::get('/orders/{orderId}/all', [PaymentController::class, 'getOrderPayments'])
        ->whereNumber('orderId')
        ->name('api.payments.order.all');
    
    // 查詢金流訂單列表（管理員功能）
    Route::get('/gateway/query', [PaymentController::class, 'queryGatewayOrders'])
        ->name('api.payments.gateway.query');
});

/*
|--------------------------------------------------------------------------
| Image Routes（圖片路由）
|--------------------------------------------------------------------------
| 圖片上傳、管理功能
*/

Route::middleware(CustomSanctumAuth::class)->prefix('images')->group(function () {
    // 上傳多張圖片
    Route::post('/upload', [\App\Http\Controllers\ImageController::class, 'upload'])
        ->name('api.images.upload');
    
    // 取得圖片列表
    Route::get('/', [\App\Http\Controllers\ImageController::class, 'index'])
        ->name('api.images.index');
    
    // 取得單一圖片資訊
    Route::get('/{id}', [\App\Http\Controllers\ImageController::class, 'show'])
        ->whereNumber('id')
        ->name('api.images.show');
    
    // 更新圖片排序
    Route::patch('/sort', [\App\Http\Controllers\ImageController::class, 'updateSortOrder'])
        ->name('api.images.sort');
    
    // 設定主圖
    Route::patch('/{id}/primary', [\App\Http\Controllers\ImageController::class, 'setPrimary'])
        ->whereNumber('id')
        ->name('api.images.primary');
    
    // 刪除圖片
    Route::delete('/{id}', [\App\Http\Controllers\ImageController::class, 'destroy'])
        ->whereNumber('id')
        ->name('api.images.destroy');
});

/*
|--------------------------------------------------------------------------
| Search Routes（搜尋路由）
|--------------------------------------------------------------------------
| 多條件搜尋功能
*/

Route::prefix('search')->group(function () {
    // 多條件搜尋
    Route::get('/', [\App\Http\Controllers\SearchController::class, 'search'])
        ->name('api.search');
    
    // 清除搜尋快取（需要認證）
    Route::middleware(CustomSanctumAuth::class)->delete('/cache', [\App\Http\Controllers\SearchController::class, 'clearCache'])
        ->name('api.search.clear-cache');
});

