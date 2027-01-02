@props(['icon' => 'inbox', 'title' => 'Aucun résultat', 'message' => null, 'compact' => false, 'border' => true])
<div @class(['empty-state', 'work-surface' => $border, 'py-8' => $compact, 'py-14' => !$compact])>
    @unless($compact)
        <svg class="mb-4 h-14 w-28" viewBox="0 0 112 56" fill="none" aria-hidden="true"><g stroke="#b7dfe1" stroke-width="1"><path d="M4 14h104M4 21h104M4 28h104M4 35h104M4 42h104"/></g><g fill="#0a6f78" stroke="#0a6f78" stroke-width="2"><ellipse cx="38" cy="38" rx="5" ry="3.6" transform="rotate(-18 38 38)"/><path d="M42.6 36V14"/><ellipse fill="#ff8a70" stroke="#ff8a70" cx="72" cy="31" rx="5" ry="3.6" transform="rotate(-18 72 31)"/><path d="M76.6 29V8M42.6 14l34-6"/></g></svg>
    @endunless
    <h2 class="empty-state-title">{{ $title }}</h2>
    @if($message)<p class="mt-2 max-w-prose text-sm leading-relaxed">{{ $message }}</p>@endif
    @isset($actions)<div class="mt-5 flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
</div>
