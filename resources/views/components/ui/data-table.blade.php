@props([
    'paginator' => null,
    'label' => 'dòng',
    'wrapped' => true,
    'tableId' => null,
    'bodyId' => null,
    'nowrapHead' => true,
    'datagrid' => true,
    'gridId' => null,
    'pinStart' => null,
    'pinEnd' => null,
    'maxHeight' => null,
    'autofill' => false,
    'tableClass' => '',
])

@if ($wrapped)
    <div class="card-body p-0">
@endif
        <div {{ $attributes->class('table-responsive') }}
             @if (! $datagrid)
                 data-wms-datagrid="false"
             @else
                 @if ($gridId || $pinStart !== null || $pinEnd !== null || $maxHeight)
                     data-wms-datagrid
                 @endif
                 @if ($gridId) data-wms-grid-id="{{ $gridId }}" @endif
                 @if ($pinStart !== null) data-wms-pin-start="{{ $pinStart }}" @endif
                 @if ($pinEnd !== null) data-wms-pin-end="{{ $pinEnd }}" @endif
                 @if ($maxHeight) data-wms-max-height="{{ $maxHeight }}" @endif
             @endif>
            <table class="table table-hover align-middle mb-0 {{ $tableClass }}"
                   @if ($tableId) id="{{ $tableId }}" @endif
                   @if ($autofill) data-wms-autofill @endif>
                @isset($head)
                    <thead class="table-light {{ $nowrapHead ? 'text-nowrap' : '' }}">
                        {{ $head }}
                    </thead>
                @endisset

                <tbody @if ($bodyId) id="{{ $bodyId }}" @endif>
                    {{ $slot }}
                </tbody>

                @isset($foot)
                    <tfoot class="table-light fw-semibold">
                        {{ $foot }}
                    </tfoot>
                @endisset
            </table>
        </div>
@if ($wrapped)
    </div>
@endif

@if ($paginator)
    <x-ui.pagination :paginator="$paginator" :label="$label" />
@endif
