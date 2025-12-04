<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProductSkuRequest extends FormRequest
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
        $skuId = $this->route('sku');
        
        $rules = [
            'sku_code' => ['required', 'string', 'max:64'],
            'barcode' => ['nullable', 'string', 'max:128'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'promotional_price' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'promotion_start_at' => ['nullable', 'date', 'required_with:promotional_price'],
            'promotion_end_at' => ['nullable', 'date', 'required_with:promotional_price'],
            'stock_qty' => ['required', 'integer', 'min:0'],
            'safety_stock' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['boolean'],
            'is_default' => ['boolean'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'option_value_ids' => ['nullable', 'array'],
            'option_value_ids.*' => ['exists:product_option_values,id'],
        ];

        // 建立時：SKU編碼必須唯一
        if ($this->isMethod('POST')) {
            $rules['sku_code'][] = 'unique:product_skus,sku_code,NULL,id,deleted_at,NULL';
            if ($this->has('barcode') && $this->input('barcode')) {
                $rules['barcode'][] = 'unique:product_skus,barcode,NULL,id,deleted_at,NULL';
            }
        }

        // 更新時：允許部分更新
        if ($this->isMethod('PUT') || $this->isMethod('PATCH')) {
            $rules['sku_code'] = ['sometimes', 'required', 'string', 'max:64'];
            $rules['stock_qty'] = ['sometimes', 'required', 'integer', 'min:0'];
            
            // 更新時檢查唯一性（排除自己）
            if ($this->has('sku_code') && $skuId) {
                $rules['sku_code'][] = 'unique:product_skus,sku_code,' . $skuId . ',id,deleted_at,NULL';
            }
            if ($this->has('barcode') && $this->input('barcode') && $skuId) {
                $rules['barcode'][] = 'unique:product_skus,barcode,' . $skuId . ',id,deleted_at,NULL';
            }

            // 更新時，需要驗證促銷時間的邏輯關係
            if ($skuId) {
                // 如果只提供了 promotion_end_at，需要驗證它是否晚於現有的 promotion_start_at
                if ($this->has('promotion_end_at') && !$this->has('promotion_start_at')) {
                    $rules['promotion_end_at'][] = function ($attribute, $value, $fail) use ($skuId) {
                        $sku = \App\Models\ProductSku::find($skuId);
                        if ($sku && $sku->promotion_start_at) {
                            $endAt = \Carbon\Carbon::parse($value);
                            if ($endAt->lte($sku->promotion_start_at)) {
                                $fail('促銷結束時間必須晚於開始時間');
                            }
                        }
                    };
                }
                
                // 如果只提供了 promotion_start_at，需要驗證它是否早於現有的 promotion_end_at
                if ($this->has('promotion_start_at') && !$this->has('promotion_end_at')) {
                    $rules['promotion_start_at'][] = function ($attribute, $value, $fail) use ($skuId) {
                        $sku = \App\Models\ProductSku::find($skuId);
                        if ($sku && $sku->promotion_end_at) {
                            $startAt = \Carbon\Carbon::parse($value);
                            if ($startAt->gte($sku->promotion_end_at)) {
                                $fail('促銷開始時間必須早於結束時間');
                            }
                        }
                    };
                }
                
                // 如果同時提供了 promotion_start_at 和 promotion_end_at，驗證它們的關係
                if ($this->has('promotion_start_at') && $this->has('promotion_end_at')) {
                    $rules['promotion_end_at'][] = 'after:promotion_start_at';
                }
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
            'sku_code.required' => 'SKU編碼為必填',
            'sku_code.string' => 'SKU編碼必須是字串',
            'sku_code.max' => 'SKU編碼不得超過 64 個字元',
            'sku_code.unique' => 'SKU編碼已存在',
            'barcode.string' => '條碼必須是字串',
            'barcode.max' => '條碼不得超過 128 個字元',
            'barcode.unique' => '條碼已存在',
            'price.numeric' => '價格必須是數字',
            'price.min' => '價格不得小於 0',
            'price.max' => '價格不得超過 999999999.99',
            'cost_price.numeric' => '成本價格必須是數字',
            'cost_price.min' => '成本價格不得小於 0',
            'cost_price.max' => '成本價格不得超過 999999999.99',
            'promotional_price.numeric' => '促銷價格必須是數字',
            'promotional_price.min' => '促銷價格不得小於 0',
            'promotional_price.max' => '促銷價格不得超過 999999999.99',
            'promotion_start_at.date' => '促銷開始時間必須是有效的日期格式',
            'promotion_start_at.required_with' => '設置促銷價格時，必須設置促銷開始時間',
            'promotion_end_at.date' => '促銷結束時間必須是有效的日期格式',
            'promotion_end_at.required_with' => '設置促銷價格時，必須設置促銷結束時間',
            'promotion_end_at.after' => '促銷結束時間必須晚於開始時間',
            'stock_qty.required' => '庫存數量為必填',
            'stock_qty.integer' => '庫存數量必須是整數',
            'stock_qty.min' => '庫存數量不得小於 0',
            'safety_stock.integer' => '安全庫存必須是整數',
            'safety_stock.min' => '安全庫存不得小於 0',
            'is_active.boolean' => 'is_active 必須是布林值',
            'is_default.boolean' => 'is_default 必須是布林值',
            'image_url.string' => '圖片URL必須是字串',
            'image_url.max' => '圖片URL不得超過 500 個字元',
            'option_value_ids.array' => '規格值ID必須是陣列',
            'option_value_ids.*.exists' => '規格值不存在',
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

