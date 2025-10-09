<?php

namespace App\Http\Middleware;

use App\Constants\AppConstants;
use App\Models\PersonalAccessToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CustomSanctumAuth
{
    /**
     * 處理傳入的請求
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        // 1. 從 Authorization header 提取 Bearer token
        $bearerToken = $request->bearerToken();

        if (!$bearerToken) {
            return $this->unauthorizedResponse(AppConstants::ERROR_UNAUTHORIZED);
        }

        // 2. 驗證 token 格式（必須包含 | 符號，格式為 ID|隨機字串）
        if (strpos($bearerToken, '|') === false) {
            return $this->unauthorizedResponse(AppConstants::ERROR_TOKEN_FORMAT);
        }

        // 3. 檢查 token 是否存在於資料庫
        $accessToken = PersonalAccessToken::findToken($bearerToken);

        if (!$accessToken) {
            return $this->unauthorizedResponse(AppConstants::ERROR_TOKEN_INVALID);
        }

        // 4. 檢查 token 是否過期
        // 4.1 檢查 expires_at 欄位
        if ($accessToken->expires_at && $accessToken->expires_at->isPast()) {
            return $this->unauthorizedResponse(AppConstants::ERROR_TOKEN_EXPIRED);
        }

        // 4.2 檢查 30 天未使用自動過期
        if ($accessToken->last_used_at) {
            $daysSinceLastUse = now()->diffInDays($accessToken->last_used_at);
            if ($daysSinceLastUse > AppConstants::TOKEN_EXPIRY_DAYS) {
                return $this->unauthorizedResponse(AppConstants::ERROR_TOKEN_EXPIRED);
            }
        }

        // 5. 更新 token 的 last_used_at 時間
        $accessToken->update([
            'last_used_at' => now(),
        ]);

        // 6. 設定認證用戶到 Auth guard 和 request
        $user = $accessToken->user;
        
        if (!$user) {
            return $this->unauthorizedResponse(AppConstants::ERROR_USER_NOT_FOUND);
        }

        // 設定當前用戶到 Auth 系統
        Auth::setUser($user);
        
        // 也可以設定到 request，方便存取
        $request->setUserResolver(function () use ($user) {
            return $user;
        });

        // 將 token 實例附加到 request，方便後續使用（如 logout）
        $request->attributes->set('current_access_token', $accessToken);

        return $next($request);
    }

    /**
     * 回傳未授權的 JSON 回應
     */
    private function unauthorizedResponse(string $message): Response
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], AppConstants::HTTP_UNAUTHORIZED);
    }
}

