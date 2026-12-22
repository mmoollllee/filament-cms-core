{{-- Block: fragment — a reusable fragment (by slug) rendered inline, resolved through
     the branding cascade ({@see FragmentBlock::renderSlug()}); nothing when it is
     missing, empty or renders nothing, and nothing for a fragment that is already
     being rendered further up (a fragment embedding itself, directly or through
     another one, would otherwise recurse forever). --}}
@props([
    'data' => [],
    'tenant' => null,
    'content' => null,
    'anchorId' => null,
    'navigationContext' => null,
    'layoutPreset' => '',
])

@php
    use Mmoollllee\Cms\Support\Content\Blocks\fragment\FragmentBlock;

    $html = FragmentBlock::renderSlug(
        $tenant ?? app(\Mmoollllee\Cms\Support\Tenancy\CurrentTenant::class)->get(),
        $data['slug'] ?? null,
        $content,
    );
@endphp

@if ($html !== null)
    <div {{ $attributes->class(['anim']) }} @if (filled($anchorId)) id="{{ $anchorId }}" @endif>
        {!! $html !!}
    </div>
@endif
