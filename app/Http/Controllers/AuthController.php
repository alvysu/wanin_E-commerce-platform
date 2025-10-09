<?php

namespace App\Http\Controllers;

use App\Constants\AppConstants;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * 使用者登入
     * 
     * 接受 email 和 password，驗證後返回 token
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function login(Request $request): JsonResponse
    {
        // 驗證輸入
        $validator = Validator::make($request->all(), [
            'email' => AppConstants::getEmailRules(false),
            'password' => ['required', 'string'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => AppConstants::ERROR_VALIDATION_FAILED,
                'errors' => $validator->errors(),
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }

        // 查詢使用者
        $user = User::where('email', $request->email)->first();

        // 驗證密碼
        if (!$user || !Hash::check($request->password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => AppConstants::ERROR_INVALID_CREDENTIALS,
            ], AppConstants::HTTP_UNAUTHORIZED);
        }

        // 建立 token
        $tokenData = $user->createToken(
            AppConstants::TOKEN_NAME,
            AppConstants::TOKEN_ABILITIES
        );

        return response()->json([
            'success' => true,
            'message' => AppConstants::SUCCESS_LOGIN,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role ?? 'buyer',
                ],
                'token' => $tokenData['plainTextToken'],
                'token_type' => 'Bearer',
            ],
        ], AppConstants::HTTP_OK);
    }

    /**
     * 使用者註冊
     * 
     * 接受 username, email, password, password_confirmation，建立用戶並返回 token
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function register(Request $request): JsonResponse
    {
        // 驗證輸入
        $validator = Validator::make($request->all(), [
            'username' => AppConstants::getUsernameRules(),
            'email' => AppConstants::getEmailRules(true),
            'password' => array_merge(
                AppConstants::getPasswordRules(),
                ['confirmed']
            ),
            'role' => ['nullable', 'string', 'in:buyer,seller,admin'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => AppConstants::ERROR_VALIDATION_FAILED,
                'errors' => $validator->errors(),
            ], AppConstants::HTTP_UNPROCESSABLE_ENTITY);
        }

        // 建立使用者
        $user = User::create([
            'name' => $request->username,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role' => $request->role ?? 'buyer',
        ]);

        // 建立 token
        $tokenData = $user->createToken(
            AppConstants::TOKEN_NAME,
            AppConstants::TOKEN_ABILITIES
        );

        return response()->json([
            'success' => true,
            'message' => AppConstants::SUCCESS_REGISTER,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role,
                ],
                'token' => $tokenData['plainTextToken'],
                'token_type' => 'Bearer',
            ],
        ], AppConstants::HTTP_CREATED);
    }

    /**
     * 使用者登出
     * 
     * 撤銷當前 token
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        // 從 middleware 取得當前的 token
        $currentAccessToken = $request->attributes->get('current_access_token');

        if ($currentAccessToken) {
            // 刪除（撤銷）token
            $currentAccessToken->delete();
        }

        return response()->json([
            'success' => true,
            'message' => AppConstants::SUCCESS_LOGOUT,
        ], AppConstants::HTTP_OK);
    }

    /**
     * 獲取當前認證用戶資訊
     *
     * @param  Request  $request
     * @return JsonResponse
     */
    public function me(Request $request): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => AppConstants::ERROR_USER_NOT_FOUND,
            ], AppConstants::HTTP_NOT_FOUND);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->role ?? 'buyer',
                    'email_verified_at' => $user->email_verified_at,
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                ],
            ],
        ], AppConstants::HTTP_OK);
    }
}

