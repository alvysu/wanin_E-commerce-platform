<?php

namespace App\Constants;

class AppConstants
{
    // HTTP 狀態碼
    const HTTP_OK = 200;
    const HTTP_CREATED = 201;
    const HTTP_BAD_REQUEST = 400;
    const HTTP_UNAUTHORIZED = 401;
    const HTTP_FORBIDDEN = 403;
    const HTTP_NOT_FOUND = 404;
    const HTTP_UNPROCESSABLE_ENTITY = 422;
    const HTTP_INTERNAL_SERVER_ERROR = 500;

    // Token 設定
    const TOKEN_NAME = 'api-token';
    const TOKEN_EXPIRY_DAYS = 30; // Token 未使用 30 天後過期
    const TOKEN_ABILITIES = ['*']; // 預設權限

    // 購物車設定
    const CART_COOKIE_NAME = 'cart_sid';
    const CART_COOKIE_EXPIRY_MINUTES = 10080; // 7 天 = 60 * 24 * 7 分鐘
    const CART_ANONYMOUS_EXPIRY_DAYS = 7; // 匿名購物車 7 天過期
    const CART_USER_EXPIRY_DAYS = 30; // 登入使用者購物車 30 天過期
    const CART_MIN_QUANTITY = 1; // 購物車商品最小數量
    const CART_DELETE_QUANTITY = 0; // 數量為 0 表示刪除商品

    // 分頁設定
    const PAGINATION_DEFAULT_PER_PAGE = 15; // 預設每頁筆數
    const PAGINATION_DEFAULT_LIMIT = 20; // 預設查詢限制
    const PAGINATION_DEFAULT_PAGE = 1; // 預設頁碼
    const PAGINATION_STATS_LIMIT = 5; // 統計資料限制筆數

    // 快取設定
    const CACHE_CATEGORY_TREE_SECONDS = 600; // 分類樹快取時間（秒）

    // 驗證規則 - 密碼
    const PASSWORD_MIN_LENGTH = 8;
    const PASSWORD_MAX_LENGTH = 255;
    
    // 驗證規則 - 使用者名稱
    const USERNAME_MIN_LENGTH = 3;
    const USERNAME_MAX_LENGTH = 50;
    
    // 驗證規則 - Email
    const EMAIL_MAX_LENGTH = 255;

    // 錯誤訊息
    const ERROR_INVALID_CREDENTIALS = '帳號或密碼錯誤';
    const ERROR_UNAUTHORIZED = '未授權，請先登入';
    const ERROR_TOKEN_INVALID = 'Token 無效';
    const ERROR_TOKEN_EXPIRED = 'Token 已過期，請重新登入';
    const ERROR_TOKEN_FORMAT = 'Token 格式錯誤';
    const ERROR_VALIDATION_FAILED = '資料驗證失敗';
    const ERROR_USER_NOT_FOUND = '找不到使用者';
    const ERROR_EMAIL_EXISTS = '此 Email 已被註冊';

    // 成功訊息
    const SUCCESS_LOGIN = '登入成功';
    const SUCCESS_REGISTER = '註冊成功';
    const SUCCESS_LOGOUT = '登出成功';
    const SUCCESS_TOKEN_CREATED = 'Token 建立成功';

    // 驗證規則組合
    public static function getPasswordRules(): array
    {
        return [
            'required',
            'string',
            'min:' . self::PASSWORD_MIN_LENGTH,
            'max:' . self::PASSWORD_MAX_LENGTH,
        ];
    }

    public static function getUsernameRules(): array
    {
        return [
            'required',
            'string',
            'min:' . self::USERNAME_MIN_LENGTH,
            'max:' . self::USERNAME_MAX_LENGTH,
        ];
    }

    public static function getEmailRules(bool $unique = true): array
    {
        $rules = [
            'required',
            'string',
            'email',
            'max:' . self::EMAIL_MAX_LENGTH,
        ];

        if ($unique) {
            $rules[] = 'unique:users';
        }

        return $rules;
    }
}

