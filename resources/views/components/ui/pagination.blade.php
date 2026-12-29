
@props(['paginator', 'label' => 'dòng'])

@if ($paginator->total() > 0)
    <div class="card-footer ui-pagination d-flex justify-content-between align-items-center py-2">
        <small class="text-body-secondary">
            Hiển thị <strong>{{ $paginator->firstItem() }}</strong>-<strong>{{ $paginator->lastItem() }}</strong>
            trong tổng số <strong>{{ $paginator->total() }}</strong> {{ $label }}
        </small>
        {{ $paginator->appends(request()->query())->links('pagination::bootstrap-5') }}
    </div>
@endif
