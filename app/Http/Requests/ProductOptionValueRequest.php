<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductOptionValueRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // 權限檢查在 Controller 中處理
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $optionId = $this->route('option');
        $valueId = $this->route('value');
        
        $rules = [
            'value' => ['required', 'string', 'max:64'],
            'display_value' => ['required', 'string', 'max:128'],
            'color_code' => ['nullable', 'string', 'max:7', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];

        // 建立時：規格值在同一規格內必須唯一
        if ($this->isMethod('POST') && $optionId) {
            $rules['value'][] = 'unique:product_option_values,value,NULL,id,product_option_id,' . $optionId . ',deleted_at,NULL';
        }

        // 更新時：允許部分更新
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['value'] = ['sometimes', 'required', 'string', 'max:64'];
            $rules['display_value'] = ['sometimes', 'required', 'string', 'max:128'];
            
            // 更新時檢查值唯一性（排除自己）
            // 注意：這裡的驗證會在 Service 層再次確認，因為需要查詢現有記錄的 product_option_id
            if ($this->has('value') && $valueId) {
                // 使用 Rule::unique 需要知道 product_option_id，但我們需要從現有記錄取得
                // 所以這裡先不驗證唯一性，在 Service 層處理
            }
        }

        return $rules;
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'value.required' => '規格值為必填',
            'value.string' => '規格值必須是字串',
            'value.max' => '規格值不得超過 64 個字元',
            'value.unique' => '此規格已存在相同值的規格值',
            'display_value.required' => '顯示值為必填',
            'display_value.string' => '顯示值必須是字串',
            'display_value.max' => '顯示值不得超過 128 個字元',
            'color_code.string' => '顏色代碼必須是字串',
            'color_code.max' => '顏色代碼不得超過 7 個字元',
            'color_code.regex' => '顏色代碼格式錯誤（應為 #RRGGBB）',
            'image_url.string' => '圖片URL必須是字串',
            'image_url.max' => '圖片URL不得超過 500 個字元',
            'sort_order.integer' => '排序順序必須是整數',
            'sort_order.min' => '排序順序不得小於 0',
            'is_active.boolean' => 'is_active 必須是布林值',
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

