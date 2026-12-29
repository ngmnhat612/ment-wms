
@props(['colspan', 'icon' => 'cil-storage', 'text', 'hint' => null])

<tr>
    <td colspan="{{ $colspan }}" class="text-center text-body-secondary py-5">
        <x-ui.icon :name="$icon" size="3xl" class="d-block mx-auto mb-2 opacity-25" />
        {{ $text }}
        @if ($hint)
            <br><small>{{ $hint }}</small>
        @endif
    </td>
</tr>
