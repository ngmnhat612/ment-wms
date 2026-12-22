<?php

namespace App\Rules;

use App\Models\Master\Department;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Quyền kho đang nhận diện bộ phận theo tên "Kho": không cho đổi tên bộ phận này,
 * cũng không cho bộ phận khác mang cùng tên.
 */
class ReservedWarehouseDepartmentName implements ValidationRule
{
    public const NAME = 'Kho';

    public function __construct(private readonly ?Department $current = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->current?->name === self::NAME) {
            if ($value !== self::NAME) {
                $fail('Không được đổi tên bộ phận Kho vì hệ thống phân quyền đang dựa vào tên này.');
            }

            return;
        }

        if (mb_strtolower(trim((string) $value)) === mb_strtolower(self::NAME)
            && Department::where('name', self::NAME)->exists()) {
            $fail('Tên "Kho" đã được dùng cho bộ phận Kho.');
        }
    }
}
