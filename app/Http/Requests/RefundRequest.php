<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RefundRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // 權限檢查在控制器中處理
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        
        // 買家申請退款時需要提供銀行帳號
        // 管理員/賣家處理退款時不需要提供銀行帳號（銀行帳號已在申請時提供）
        if ($user && ($user->isAdmin() || $user->isSeller())) {
            // 管理員/賣家處理退款：只需要 reason（可選，用於記錄）
            return [
                'reason' => ['nullable', 'string', 'max:500'],
            ];
        }
        
        // 買家申請退款：需要所有資訊
        return [
            'reason' => ['required', 'string', 'max:500'],
            'bank_name' => ['required', 'string', 'max:100'],
            'bank_code' => ['nullable', 'string', 'max:20'],
            'account_number' => ['required', 'string', 'max:50'],
            'account_name' => ['required', 'string', 'max:100'],
            'branch_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => '退款原因為必填',
            'reason.string' => '退款原因必須是字串',
            'reason.max' => '退款原因不得超過 500 個字元',
            'bank_name.required' => '銀行名稱為必填',
            'bank_name.string' => '銀行名稱必須是字串',
            'bank_name.max' => '銀行名稱不得超過 100 個字元',
            'bank_code.string' => '銀行代碼必須是字串',
            'bank_code.max' => '銀行代碼不得超過 20 個字元',
            'account_number.required' => '帳號為必填',
            'account_number.string' => '帳號必須是字串',
            'account_number.max' => '帳號不得超過 50 個字元',
            'account_name.required' => '戶名為必填',
            'account_name.string' => '戶名必須是字串',
            'account_name.max' => '戶名不得超過 100 個字元',
            'branch_name.string' => '分行名稱必須是字串',
            'branch_name.max' => '分行名稱不得超過 100 個字元',
        ];
    }

    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Http\Exceptions\HttpResponseException
     */
    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        throw new \Illuminate\Http\Exceptions\HttpResponseException(
            response()->json([
                'success' => false,
                'message' => '驗證失敗',
                'errors' => $validator->errors(),
            ], 422)
        );
    }
}

