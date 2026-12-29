@props([
    'name' => null,
    'code' => null,
    'href' => null,
    'empty' => '-',
])

@if (blank($name) && blank($code) && $slot->isEmpty())
    <span class="text-body-secondary">{{ $empty }}</span>
@else
    <div {{ $attributes }}>
        @if (filled($name))
            <div class="fw-medium">{{ $name }}</div>
        @endif
        @if (filled($code))
            <div><x-ui.code :value="$code" :href="$href" empty="" /></div>
        @endif
        {{ $slot }}
    </div>
@endif
