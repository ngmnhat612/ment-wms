
@props(['colspan', 'icon' => 'cil-storage', 'text', 'hint' => null])

<tr>
    <td colspan="{{ $colspan }}" class="text-center text-body-secondary py-5">
        <svg class="icon icon-3xl d-block mx-auto mb-2 opacity-25">
            <use xlink:href="{{ asset('vendor/coreui/icons/sprites/free.svg#' . $icon) }}"></use>
        </svg>
        {{ $text }}
        @if ($hint)
            <br><small>{{ $hint }}</small>
        @endif
    </td>
</tr>
