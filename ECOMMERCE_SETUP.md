# 🛒 電商後端系統設定指南

## 📋 系統概述

本系統包含完整的電商後端功能，包括：
- 使用者管理
- 商品分類與庫存管理
- 購物車系統
- 訂單處理與狀態追蹤
- 付款記錄
- 庫存移動追蹤

## 🗄️ 資料表結構

### 核心資料表
- `users` - 使用者
- `categories` - 商品分類（支援階層結構）
- `products` - 商品（軟刪除，包含庫存資訊）
- `stock_movements` - 庫存移動記錄

### 購物車系統
- `carts` - 購物車（支援匿名購物車）
- `cart_items` - 購物車項目

### 訂單系統
- `orders` - 訂單
- `order_items` - 訂單項目
- `order_status_transitions` - 訂單狀態轉移記錄
- `payments` - 付款記錄

## 🚀 安裝與設定

### 1. 環境需求
- PHP ≥ 8.2
- Laravel ≥ 10
- MySQL/PostgreSQL

### 2. 執行 Migration
```bash
# 進入 Docker 容器
pm exec -it php_838 sh

# 切換到專案目錄
cd laravel_project2

# 執行 migration
php artisan migrate:fresh --seed
```

### 3. 驗證安裝
```bash
# 執行測試腳本
php test_ecommerce.php
```

## 📊 種子資料

系統會自動建立以下測試資料：
- **50 個使用者**
- **8 個根分類 + 16-24 個子分類**
- **300 個商品**（每個都有庫存記錄）
- **購物車**（40% 使用者 + 100 個匿名購物車）
- **訂單**（60% 使用者，每人 1-3 張訂單）

## 🔧 主要功能

### 庫存管理
- 自動追蹤庫存變動
- 支援進貨、出貨、調整、釋放等操作
- 訂單付款時自動扣庫存
- 訂單取消/退款時自動還庫存

### 訂單狀態管理
- PENDING → PAID → SHIPPED → COMPLETED
- 支援取消和退款流程
- 完整的狀態轉移記錄

### 金額計算
- 使用 `bcmath` 函式確保精確計算
- 簡化的價格結構，只有一個總金額欄位
- 自動計算訂單總金額

## 🎯 使用範例

### 查詢使用者訂單
```php
$user = User::with('orders.items.product')->find(1);
foreach ($user->orders as $order) {
    echo "訂單 #{$order->order_no}: {$order->total_amount}\n";
}
```

### 檢查商品庫存
```php
$product = Product::find(1);
echo "庫存數量: {$product->stock_qty}\n";
```

### 建立新訂單
```php
$order = Order::create([
    'user_id' => 1,
    'status' => 'PENDING',
    'total_amount' => 100.00,
]);
```

## ⚠️ 注意事項

1. **庫存操作**：所有庫存變動都應該透過 `DB::transaction()` 包裝
2. **金額計算**：使用 `bcadd()`, `bcmul()` 等函式避免浮點誤差
3. **軟刪除**：只有 `Category` 和 `Product` 使用軟刪除
4. **外鍵約束**：確保資料完整性，刪除時會檢查關聯

## 🔍 故障排除

### 常見問題
1. **Migration 失敗**：檢查資料庫連接和 PHP 版本
2. **Seeder 錯誤**：確認所有 Model 和 Factory 都正確載入
3. **關聯錯誤**：檢查 Model 中的關聯定義

### 重新開始
```bash
php artisan migrate:fresh --seed
```

## 📈 效能優化

- 所有外鍵都有索引
- 複合索引用於常用查詢
- 使用 `lockForUpdate()` 避免併發問題
- 大量資料操作使用批次處理

---

🎉 **系統已準備就緒！** 您現在可以開始開發電商功能了。
