@props(['title' => 'Ajouter des précisions', 'hint' => null, 'fields' => [], 'values' => []])
@php
    // Ouvert d'office quand une information y est déjà saisie ou refusée : rien d'utile ne reste caché.
    $failed = $errors->hasAny($fields);
    $open = $failed || collect($values)->contains(fn ($value) => filled($value) && $value !== false);
@endphp
<details wire:ignore.self wire:key="optional-fields-{{ $failed ? 'erreur' : 'libre' }}" class="optional-fields" @if($open) open @endif
    x-data x-on:invalid.capture="$el.open = true">
    <summary>
        <x-icon name="chevron-right" class="optional-fields-arrow h-5 w-5 shrink-0" />
        <span><span class="font-semibold text-slate-900">{{ $title }}</span> <span class="text-slate-600">(facultatif)</span>
            @if($hint)<span class="mt-0.5 block text-sm font-normal text-slate-600">{{ $hint }}</span>@endif</span>
    </summary>
    <div class="space-y-5 px-4 pb-4">{{ $slot }}</div>
</details>
