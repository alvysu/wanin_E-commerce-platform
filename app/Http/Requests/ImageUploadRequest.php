<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ImageUploadRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $imageableType = $this->input('imageable_type');

        return [
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => ['required', 'image', 'mimes:jpeg,jpg,png,gif,webp', 'max:10240'], // 最大 10MB
            'imageable_type' => ['required', 'string', 'in:App\Models\Product,App\Models\Category'],
            'imageable_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($imageableType) {
                    $modelClass = match ($imageableType) {
                        'App\Models\Product' => \App\Models\Product::class,
                        'App\Models\Category' => \App\Models\Category::class,
                        default => null,
                    };

                    if ($modelClass === null || !$modelClass::query()->whereKey($value)->exists()) {
                        $fail('關聯物件不存在');
                    }
                },
            ],
            'alt_text' => ['nullable', 'array'],
            'alt_text.*' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['nullable', 'integer'], // 指定哪一張為主圖（索引）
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
            'images.required' => '至少需要上傳一張圖片',
            'images.array' => '圖片必須是陣列格式',
            'images.min' => '至少需要上傳一張圖片',
            'images.max' => '最多只能上傳 10 張圖片',
            'images.*.required' => '圖片為必填',
            'images.*.image' => '檔案必須是圖片格式',
            'images.*.mimes' => '圖片格式必須為 jpeg, jpg, png, gif 或 webp',
            'images.*.max' => '單張圖片大小不得超過 10MB',
            'imageable_type.required' => '關聯類型為必填',
            'imageable_type.in' => '關聯類型必須為 Product 或 Category',
            'imageable_id.required' => '關聯 ID 為必填',
            'imageable_id.exists' => '關聯物件不存在',
            'alt_text.array' => '替代文字必須是陣列格式',
            'alt_text.*.string' => '替代文字必須是字串',
            'alt_text.*.max' => '替代文字不得超過 255 個字元',
            'is_primary.integer' => '主圖索引必須是整數',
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

