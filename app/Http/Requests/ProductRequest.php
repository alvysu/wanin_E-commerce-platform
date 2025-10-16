<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // 權限檢查在 Policy 中處理
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $productId = $this->route('id') ?? $this->route('product');
        
        $rules = [
            'category_id' => ['required', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:191'],
            'sku' => ['required', 'string', 'max:64'],
            'price' => ['required', 'numeric', 'min:0', 'max:999999999.99'],
            'is_active' => ['boolean'],
        ];

        // 建立時：SKU 必須唯一
        if ($this->isMethod('POST')) {
            $rules['sku'][] = 'unique:products,sku';
        }

        // 更新時：移除 SKU 驗證，不允許更新 SKU
        if ($this->isMethod('PATCH') || $this->isMethod('PUT')) {
            // 移除 SKU 規則，不允許更新 SKU
            unset($rules['sku']);
            
            $rules['category_id'] = ['sometimes', 'required', 'exists:categories,id'];
            $rules['name'] = ['sometimes', 'required', 'string', 'max:191'];
            $rules['price'] = ['sometimes', 'required', 'numeric', 'min:0', 'max:999999999.99'];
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
            'category_id.required' => '商品分類為必填',
            'category_id.exists' => '商品分類不存在',
            'name.required' => '商品名稱為必填',
            'name.string' => '商品名稱必須是字串',
            'name.max' => '商品名稱不得超過 191 個字元',
            'sku.required' => 'SKU 為必填',
            'sku.string' => 'SKU 必須是字串',
            'sku.max' => 'SKU 不得超過 64 個字元',
            'sku.unique' => 'SKU 已存在',
            'price.required' => '價格為必填',
            'price.numeric' => '價格必須是數字',
            'price.min' => '價格不得小於 0',
            'price.max' => '價格不得超過 999999999.99',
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

