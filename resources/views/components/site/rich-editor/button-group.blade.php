@props([
    'buttons' => [],
    'alignment' => 'start',
])

@if (count($buttons))
    <div class="btn-group btn-group-{{ $alignment }}">
        @foreach ($buttons as $button)
            @php
                $variant = $button['variant'] ?? 'primary';
                $size = $button['size'] ?? 'md';
                $classes = "btn btn-{$variant}";
                if ($size !== 'md') {
                    $classes .= " btn-{$size}";
                }
                $iconSvg = \Mmoollllee\Cms\Filament\RichEditor\IconOptions::svg($button['icon'] ?? null);
                $iconPosition = $button['icon_position'] ?? 'after';
            @endphp

            {{-- e() escapes entities but never checks the scheme — safeUrl()
                 rejects javascript:/data: and leaves a dead anchor instead. --}}
            <a class="{{ $classes }}"
                href="{{ \Mmoollllee\Cms\Support\Content\PayloadLink::safeUrl($button['href'] ?? null) ?? '#' }}"
                @if (! empty($button['wire_navigate'])) wire:navigate @endif
                @if (filled($button['rel'] ?? null)) rel="{{ $button['rel'] }}" @endif
            >@if ($iconPosition === 'before' && $iconSvg){!! $iconSvg !!}@endif{{ $button['label'] ?? '' }}@if ($iconPosition === 'after' && $iconSvg){!! $iconSvg !!}@endif</a>
        @endforeach
    </div>
@endif
