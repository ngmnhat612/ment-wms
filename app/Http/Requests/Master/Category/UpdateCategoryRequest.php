<?php

namespace App\Http\Requests\Master\Category;

use App\Enums\LocationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $categoryId = $this->route('category')?->id;

        return [
            'code' => "required|string|max:20|regex:/^[A-Za-z0-9]+$/|unique:categories,code,{$categoryId}",
            'name' => 'required|string|max:200',
            'parent_id' => 'nullable|exists:categories,id',
            'note' => 'nullable|string|max:500',
            'status' => 'required|in:0,1',
            'location_id' => [
                'nullable',
                Rule::exists('locations', 'id')->where('type', LocationType::Internal->value),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => 'Vui lòng nhập mã danh mục.',
            'code.unique' => 'Mã danh mục đã tồn tại.',
            'code.max' => 'Mã danh mục không quá 20 ký tự.',
            'code.regex' => 'Mã danh mục chỉ được phép chứa chữ cái và số, không chứa ký tự đặc biệt.',
            'name.required' => 'Vui lòng nhập tên danh mục.',
            'name.max' => 'Tên danh mục không quá 200 ký tự.',
            'parent_id.exists' => 'Danh mục cha không hợp lệ.',
            'status.required' => 'Vui lòng chọn trạng thái.',
            'location_id.exists' => 'Vị trí không tồn tại trong hệ thống.',
        ];
    }
}
