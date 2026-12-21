<?php

namespace App\Http\Requests\ActivityLog;

use Illuminate\Foundation\Http\FormRequest;

class ActivityLogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('activity-log.view') ?? false;
    }

    public function rules(): array
    {
        return [
            'date_from'    => ['nullable', 'date'],
            'date_to'      => ['nullable', 'date', 'after_or_equal:date_from'],
            'causer_id'    => ['nullable', 'integer'],
            'log_name'     => ['nullable', 'string', 'max:30'],
            'subject_code' => ['nullable', 'string', 'max:50'],
            'result'       => ['nullable', 'in:success,failed'],
            'event'        => ['nullable', 'string', 'max:30'],
            'subject_type' => ['nullable', 'string', 'max:150'],
            'search'       => ['nullable', 'string', 'max:50'],
        ];
    }
}
