<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        // 權限檢查在 Controller 或 Middleware 中處理
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:191'],
            'parent_id' => ['nullable', 'exists:categories,id'],
            'is_active' => ['boolean'],
        ];

        // 更新時允許不提供所有欄位
        // sometimes：有帶這個欄位才驗；沒帶就不驗（對 PATCH 友善）。
        // 搭配 required：如果你「有帶」name，那它就必須符合 required|string|max:191。
        if ($this->isMethod('PATCH') || $this->isMethod('PUT')) {
            $rules['name'] = ['sometimes', 'required', 'string', 'max:191'];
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
            'name.required' => '分類名稱為必填',
            'name.string' => '分類名稱必須是字串',
            'name.max' => '分類名稱不得超過 191 個字元',
            'parent_id.exists' => '父分類不存在',
            'is_active.boolean' => 'is_active 必須是布林值',
        ];
    }
}

