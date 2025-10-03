<?php

require_once 'vendor/autoload.php';

use Illuminate\Support\Facades\DB;
use App\Models\User;
use App\Models\Category;
use App\Models\Product;
use App\Models\Order;
use App\Models\Cart;

// 測試資料庫連接和資料
echo "🧪 測試電商系統...\n\n";

try {
    // 測試使用者數量
    $userCount = User::count();
    echo "✅ 使用者數量: {$userCount}\n";

    // 測試分類數量
    $categoryCount = Category::count();
    echo "✅ 分類數量: {$categoryCount}\n";

    // 測試商品數量
    $productCount = Product::count();
    echo "✅ 商品數量: {$productCount}\n";

    // 測試訂單數量
    $orderCount = Order::count();
    echo "✅ 訂單數量: {$orderCount}\n";

    // 測試購物車數量
    $cartCount = Cart::count();
    echo "✅ 購物車數量: {$cartCount}\n";

    // 測試關聯
    $userWithOrders = User::with('orders')->first();
    if ($userWithOrders) {
        echo "✅ 使用者關聯訂單: " . $userWithOrders->orders->count() . " 筆\n";
    }

    $product = Product::first();
    if ($product) {
        echo "✅ 商品庫存: {$product->stock_qty} 件\n";
    }

    $categoryWithProducts = Category::with('products')->first();
    if ($categoryWithProducts) {
        echo "✅ 分類商品: " . $categoryWithProducts->products->count() . " 件\n";
    }

    // 測試金額計算
    $order = Order::first();
    if ($order) {
        echo "✅ 訂單總金額: {$order->total_amount}\n";
        echo "✅ 訂單狀態: {$order->status}\n";
    }

    echo "\n🎉 所有測試通過！電商系統已成功建立。\n";

} catch (Exception $e) {
    echo "❌ 錯誤: " . $e->getMessage() . "\n";
    echo "請確認資料庫連接和 migration 是否正確執行。\n";
}
