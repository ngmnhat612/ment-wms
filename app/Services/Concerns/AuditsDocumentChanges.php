<?php

namespace App\Services\Concerns;

use App\Models\Inventory\Lot;
use App\Models\Inventory\Serial;
use App\Models\Master\Employee;
use App\Models\Master\Sn;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

trait AuditsDocumentChanges
{
    private static array $auditNames = [
        'lot_id' => [Lot::class, 'lot_code'],
        'serial_id' => [Serial::class, 'serial_number'],
        'sn_id' => [Sn::class, 'code'],
        'receiver_id' => [Employee::class, 'unique_name'],
        'requester_id' => [Employee::class, 'unique_name'],
        'qc_employee_id' => [Employee::class, 'unique_name'],
    ];

    private function auditedUpdate(Model $document, string $relation, Closure $mutate): void
    {
        $before = $this->auditSnapshot($document, $relation);

        $document->disableLogging();
        try {
            $mutate();
        } finally {
            $document->enableLogging();
        }

        $after = $this->auditSnapshot($document, $relation);
        $old = $new = [];

        foreach ($after as $key => $value) {
            if ($value != $before[$key]) {
                $old[$key] = $before[$key];
                $new[$key] = $value;
            }
        }

        if ($new) {
            activity($document->getActivitylogOptions()->logName)
                ->performedOn($document)
                ->event('updated')
                ->withProperties(['old' => $old, 'attributes' => $new])
                ->tap(fn ($log) => $log->description = $document->activityDescription('Cập nhật'))
                ->log('updated');
        }
    }

    private function auditedCreate(string $relation, Closure $create): Model
    {
        $document = activity()->withoutLogs($create);

        activity($document->getActivitylogOptions()->logName)
            ->performedOn($document)
            ->event('created')
            ->withProperties(['attributes' => $this->auditSnapshot($document, $relation)])
            ->tap(fn ($log) => $log->description = $document->activityDescription('Tạo'))
            ->log('created');

        return $document;
    }

    private function auditSnapshot(Model $document, string $relation): array
    {
        $fresh = $document->fresh();
        $query = $fresh->{$relation}();
        $nested = method_exists($query->getRelated(), 'details');

        $rows = $query->when($nested, fn ($q) => $q->with('details'))->get()
            ->map(function (Model $line) use ($nested) {
                $row = $this->auditRow($line);
                if ($nested) {
                    $row['details'] = $line->details->map(fn (Model $d) => $this->auditRow($d))->all();
                }

                return $row;
            })->all();

        return Arr::only($fresh->attributesToArray(), $fresh->activityAttributes()) + [$relation => $rows];
    }

    private function auditRow(Model $row): array
    {
        $keys = array_filter(
            $row->getFillable(),
            fn ($k) => ! preg_match('/^((stock_(receipt|issue|in_request|out_request|adjustment)(_line)?|inventory_check)_id)$/', $k)
        );

        $data = Arr::only($row->attributesToArray(), $keys);

        foreach (self::$auditNames as $field => [$model, $column]) {
            if (! empty($data[$field])) {

                $data[$field] = $model::query()->whereKey($data[$field])->value($column) ?? "#{$data[$field]}";
            }
        }

        return $data;
    }
}
