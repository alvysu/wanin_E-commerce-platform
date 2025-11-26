# 第三方支付系統整合說明

本文檔說明如何使用已整合的第三方支付系統。

## 環境配置

在 `.env` 檔案中添加以下配置：

```env
# 支付網關配置
PAYMENT_MERCHANT_ID=1
PAYMENT_API_URL=http://neil.xincity.xyz:9999
PAYMENT_HASH_KEY=2b4c051dda8f865c
PAYMENT_HASH_IV=f9c3af537db0d470
PAYMENT_RETURN_URL=${APP_URL}/api/payment/webhook
PAYMENT_TIMEOUT=30
```

## 系統架構

### 1. 核心檔案

- **PaymentService** (`app/Services/PaymentService.php`)
  - 處理支付訂單建立
  - 調用第三方支付 API
  - 查詢支付狀態
  - 同步支付狀態
  - 處理支付通知

- **CheckMacService** (`app/Services/CheckMacService.php`)
  - 產生和驗證 check_mac_value
  - 使用 SHA256 加密

- **PaymentController** (`app/Http/Controllers/PaymentController.php`)
  - 提供支付相關的 REST API 端點

- **PaymentWebhookController** (`app/Http/Controllers/PaymentWebhookController.php`)
  - 接收第三方支付的回調通知
  - 驗證並更新支付狀態

- **Payment Model** (`app/Models/Payment.php`)
  - 支付記錄的資料模型

## API 端點說明

### 1. 建立支付訂單

**POST** `/api/payments/orders/{orderId}`

建立一個新的支付訂單並取得支付頁面 URL。

#### 請求範例

```bash
curl -X POST http://localhost:8000/api/payments/orders/1 \
  -H "Authorization: Bearer YOUR_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "payment_method": "credit_card",
    "trade_desc": "購買商品",
    "lang": "zh"
  }'
```

#### 回應範例

```json
{
  "success": true,
  "message": "支付訂單建立成功",
  "data": {
    "payment_id": 1,
    "payment_url": "http://neil.xincity.xyz:9999/...",
    "gateway_order_no": "PAY20231020115959123456",
    "amount": "10000.00",
    "expired_at": "2023-10-20T12:29:59.000000Z"
  }
}
```

### 2. 查詢支付狀態

**GET** `/api/payments/{paymentId}`

查詢支付記錄的狀態。

#### 請求範例

```bash
curl -X GET http://localhost:8000/api/payments/1 \
  -H "Authorization: Bearer YOUR_TOKEN"
```

#### 回應範例

```json
{
  "success": true,
  "data": {
    "payment_id": 1,
    "order_id": 1,
    "order_no": "01HFXXXXXXXXXX",
    "gateway_order_no": "PAY20231020115959123456",
    "amount": "10000.00",
    "status": "paid",
    "payment_method": "credit_card",
    "payment_gateway": "custom_gateway",
    "payment_url": "http://neil.xincity.xyz:9999/...",
    "paid_at": "2023-10-20T12:00:00.000000Z",
    "expired_at": "2023-10-20T12:29:59.000000Z",
    "created_at": "2023-10-20T11:59:59.000000Z"
  }
}
```

### 3. 同步支付狀態

**POST** `/api/payments/{paymentId}/sync`

從第三方支付商主動查詢並同步支付狀態。

#### 請求範例

```bash
curl -X POST http://localhost:8000/api/payments/1/sync \
  -H "Authorization: Bearer YOUR_TOKEN"
```

#### 回應範例

```json
{
  "success": true,
  "message": "支付狀態已同步",
  "data": {
    "payment_id": 1,
    "status": "paid",
    "paid_at": "2023-10-20T12:00:00.000000Z"
  }
}
```

### 4. 查詢訂單的所有支付記錄

**GET** `/api/payments/orders/{orderId}/all`

查詢某個訂單的所有支付記錄（包含失敗的）。

#### 請求範例

```bash
curl -X GET http://localhost:8000/api/payments/orders/1/all \
  -H "Authorization: Bearer YOUR_TOKEN"
```

#### 回應範例

```json
{
  "success": true,
  "data": {
    "order_id": 1,
    "order_no": "01HFXXXXXXXXXX",
    "total_amount": "10000.00",
    "order_status": "paid",
    "payments": [
      {
        "payment_id": 1,
        "gateway_order_no": "PAY20231020115959123456",
        "amount": "10000.00",
        "status": "paid",
        "payment_method": "credit_card",
        "payment_url": "http://...",
        "paid_at": "2023-10-20T12:00:00.000000Z",
        "expired_at": "2023-10-20T12:29:59.000000Z",
        "created_at": "2023-10-20T11:59:59.000000Z"
      }
    ]
  }
}
```

### 5. 支付結果通知（Webhook）

**POST** `/api/payment/webhook`

此端點由第三方支付商調用，用於通知支付結果。

#### 請求範例（由金流商發送）

```json
{
  "merchant_id": 1,
  "merchant_trade_no": "PAY20231020115959123456",
  "rtn_code": 1,
  "rtn_msg": "交易成功",
  "amount": 10000,
  "payment_date": "2023/10/20 11:59:59",
  "trade_date": "2023/10/20 11:59:59",
  "check_mac_value": "6CC73080A3CF1EA1A844F1EEF96A873FA4D1DD485BDA6517696A4D8EF0EAC94E"
}
```

#### 回應範例

```json
{
  "received": true
}
```

### 6. 查詢金流訂單列表（管理員）

**GET** `/api/payments/gateway/query`

管理員查詢第三方支付商的訂單列表。

#### 請求範例

```bash
curl -X GET "http://localhost:8000/api/payments/gateway/query?begin_at=2023/10/01%2000:00:00&end_at=2023/10/31%2023:59:59&limit=10" \
  -H "Authorization: Bearer ADMIN_TOKEN"
```

#### 回應範例

```json
{
  "success": true,
  "data": {
    "count": 1,
    "list": [
      {
        "id": 1,
        "merchant_id": 1,
        "merchant_trade_no": "PAY20231020115959123456",
        "merchant_trade_date": "2023-10-20 11:59:59",
        "payment_type": "aio",
        "amount": 10000,
        "trade_status": 200,
        "trade_desc": "購買商品 1",
        "item_name": "product 1",
        "return_url": "http://localhost:8000/api/payment/webhook",
        "choose_payment": "Credit",
        "created_at": "2023-10-20T09:03:12.000000Z",
        "updated_at": "2023-10-20T09:03:36.000000Z"
      }
    ]
  }
}
```

## 支付流程

### 使用者端流程

1. **建立訂單**
   ```bash
   POST /api/orders
   ```

2. **建立支付**
   ```bash
   POST /api/payments/orders/{orderId}
   ```

3. **導向支付頁面**
   - 前端將使用者導向回應中的 `payment_url`

4. **使用者完成支付**
   - 在第三方支付頁面完成付款

5. **接收支付通知**
   - 第三方支付商自動調用 webhook
   - 系統自動更新訂單狀態為 `paid`

6. **查詢支付結果**（可選）
   ```bash
   GET /api/payments/{paymentId}
   ```

### 系統端流程圖

```
[建立訂單] → [建立支付] → [調用金流 API] → [取得支付 URL]
     ↓
[使用者付款] → [金流商回調] → [驗證 CheckMac] → [更新支付狀態]
     ↓
[更新訂單狀態] → [扣除庫存]
```

## 支付狀態說明

- **pending**: 待付款
- **paid**: 已付款
- **failed**: 付款失敗

## 訂單狀態轉換

支付成功後，訂單狀態會自動從 `pending` 轉換為 `paid`，並扣除庫存。

## CheckMac 驗證機制

系統使用 SHA256 加密產生 CheckMac 值：

1. 將參數按照 key 排序（不包含 check_mac_value）
2. 組成 `key1=value1&key2=value2` 格式
3. 前後加上 `hash_key` 和 `hash_iv`
4. 進行 URL encode
5. 轉小寫
6. 使用 SHA256 加密
7. 轉大寫

## 錯誤處理

所有 API 端點都會返回標準格式的錯誤訊息：

```json
{
  "success": false,
  "message": "錯誤訊息"
}
```

常見錯誤：

- `404`: 訂單或支付記錄不存在
- `403`: 無權限操作
- `422`: 參數驗證失敗
- `500`: 系統錯誤

## 測試建議

### 在 Docker 容器中執行命令

```bash
# 進入 PHP 容器
pm exec -it php_838 sh

# 進入專案目錄
cd laravel_project2

# 執行資料庫遷移（如果尚未執行）
php artisan migrate

# 清除快取
php artisan cache:clear
php artisan config:clear
php artisan route:clear
```

### 使用 Postman 測試

1. 匯入 API Collection（可以使用 Postman 建立）
2. 設定環境變數：`base_url`, `token`
3. 依序測試各個端點

### 注意事項

1. **環境變數**: 確保 `.env` 中的支付網關配置正確
2. **Webhook URL**: 確保 `PAYMENT_RETURN_URL` 可以從外部訪問
3. **權限驗證**: 確保使用正確的認證 Token
4. **支付過期**: 支付訂單預設 30 分鐘過期
5. **CheckMac 驗證**: 確保 hash_key 和 hash_iv 與金流商一致

## 安全建議

1. **HTTPS**: 生產環境必須使用 HTTPS
2. **CheckMac 驗證**: 所有 webhook 請求都會驗證 CheckMac
3. **金額驗證**: 系統會驗證回調的金額與訂單金額是否一致
4. **冪等性**: 重複的支付通知不會重複扣庫存
5. **日誌記錄**: 所有支付操作都有完整的日誌記錄

## 擴展功能

未來可以擴展的功能：

1. 支援多種支付方式（ATM、超商繳費等）
2. 支援分期付款
3. 支援退款功能
4. 支援定期定額扣款
5. 支援多幣別

## 相關檔案

- `app/Services/PaymentService.php` - 支付服務
- `app/Services/CheckMacService.php` - CheckMac 服務
- `app/Http/Controllers/PaymentController.php` - 支付控制器
- `app/Http/Controllers/PaymentWebhookController.php` - Webhook 控制器
- `app/Models/Payment.php` - 支付模型
- `config/services.php` - 服務配置
- `routes/api.php` - API 路由

## 問題排查

### 1. 支付訂單建立失敗

- 檢查網路連接
- 檢查 API URL 是否正確
- 檢查日誌：`storage/logs/laravel.log`

### 2. Webhook 未收到通知

- 檢查 return_url 是否可從外部訪問
- 檢查防火牆設定
- 查看日誌確認是否有收到請求

### 3. CheckMac 驗證失敗

- 確認 hash_key 和 hash_iv 與金流商一致
- 檢查參數是否完整
- 查看日誌中的詳細錯誤訊息

## 聯絡資訊

如有任何問題，請查看日誌或聯繫開發團隊。

