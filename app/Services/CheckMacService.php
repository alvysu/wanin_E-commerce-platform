<?php

namespace App\Services;

class CheckMacService
{
    /**
     * Generate check mac value based on payment gateway specification.
     * 
     * 金流商 CheckMac 計算規範：
     * 1. 參數依照 Key 由 A-Z 排序
     * 2. 組成 key1=value1&key2=value2 格式
     * 3. 前面加上 hash_key，後面加上 hash_iv
     * 4. 使用 urlencode() 進行 URL encode，並依轉換表替換特定字元
     * 5. 轉小寫 (strtolower)
     * 6. SHA256 加密
     * 7. 轉大寫
     */
    public static function generateCheckMacValue(array $params): string
    {
        $hashKey = (string) config('services.payment_gateway.hash_key', '');
        $hashIv = (string) config('services.payment_gateway.hash_iv', '');

        // 1. 移除 check_mac_value
        unset($params['check_mac_value']);

        // 2. 參數排序（A-Z）
        ksort($params);

        // 3. 組成字串 key1=value1&key2=value2
        $encodedParams = collect($params)
            ->map(function ($value, $key) {
                return $key . '=' . (string) $value;
            })
            ->implode('&');

        // 4. 前面加上 hash_key，後面加上 hash_iv
        $raw = "hash_key={$hashKey}&{$encodedParams}&hash_iv={$hashIv}";
        
        // 5. URL encode (使用 urlencode 並依轉換表處理)
        $encoded = urlencode($raw);
        
        // 6. 依照 urlencode 轉換表替換字元
        // 根據金流商規範，需要將某些字元替換回去
        $encoded = str_replace('%2d', '-', $encoded);  // - 不編碼
        $encoded = str_replace('%5f', '_', $encoded);  // _ 不編碼
        $encoded = str_replace('%2e', '.', $encoded);  // . 不編碼
        $encoded = str_replace('%21', '!', $encoded);  // ! 不編碼
        $encoded = str_replace('%2a', '*', $encoded);  // * 不編碼
        $encoded = str_replace('%28', '(', $encoded);  // ( 不編碼
        $encoded = str_replace('%29', ')', $encoded);  // ) 不編碼
        
        // 注意：urlencode 已經將空格轉為 +，所以不需要額外處理
        
        // 7. 轉小寫
        $lower = strtolower($encoded);

        // 8. SHA256 加密
        $hash = hash('sha256', $lower);
        
        // 9. 轉大寫
        return strtoupper($hash);
    }
}

