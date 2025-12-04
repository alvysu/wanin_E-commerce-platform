<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductOptionRequest extends FormRequest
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
        $productId = $this->route('product');
        $optionId = $this->route('option');
        
        $rules = [
            'name' => ['required', 'string', 'max:64'],
            'display_name' => ['required', 'string', 'max:128'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];

        // 建立時：規格名稱在同一商品內必須唯一
        if ($this->isMethod('POST') && $productId) {
            $rules['name'][] = 'unique:product_options,name,NULL,id,product_id,' . $productId . ',deleted_at,NULL';
        }

        // 更新時：允許部分更新
        if (($this->isMethod('PUT') || $this->isMethod('PATCH')) && $optionId) {
            $rules['name'] = ['sometimes', 'required', 'string', 'max:64'];
            $rules['display_name'] = ['sometimes', 'required', 'string', 'max:128'];
            
            // 更新時檢查名稱唯一性（排除自己）
            // 注意：product_id 會從 option 模型中取得，在 Service 層驗證
            // 這裡先不驗證唯一性，避免在驗證階段查詢資料庫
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
            'name.required' => '規格名稱為必填',
            'name.string' => '規格名稱必須是字串',
            'name.max' => '規格名稱不得超過 64 個字元',
            'name.unique' => '此商品已存在相同名稱的規格',
            'display_name.required' => '顯示名稱為必填',
            'display_name.string' => '顯示名稱必須是字串',
            'display_name.max' => '顯示名稱不得超過 128 個字元',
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

