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
            'date_from' => ['nullable', 'date'],
            'date_to'   => ['nullable', 'date', 'after_or_equal:date_from'],
            'causer_id' => ['nullable', 'integer'],
            'module'    => ['nullable', 'in:document,stocktake,master,account,auth'],
            'event'     => ['nullable', 'string', 'max:30'],
            'search'    => ['nullable', 'string', 'max:50'],
            'sort'      => ['nullable', 'string', 'in:created_at'],
            'dir'       => ['nullable', 'string', 'in:asc,desc'],
        ];
    }
}
