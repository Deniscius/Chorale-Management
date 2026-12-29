@props(['title' => null])

{{-- On phones only the search stays visible; the other filters open on demand. --}}
<div x-data="filterBar" @change="count()" :class="{ 'filters-closed': !open }"
    {{ $attributes->merge(['class' => 'filter-bar filters-closed card p-4 sm:p-5']) }}>
    @if ($title)
        <p class="mb-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $title }}</p>
    @endif

    <div x-ref="fields" id="{{ $fieldsId = 'filters-'.\Illuminate\Support\Str::slug(request()->route()?->getName() ?? 'list') }}" class="filter-fields">
        {{ $slot }}
    </div>
    <button type="button" x-cloak x-show="total > 0" @click="open = !open" :aria-expanded="open.toString()" aria-controls="{{ $fieldsId }}"
        class="filter-toggle btn btn-ghost mt-2 w-full justify-between md:hidden">
        <span x-text="(open ? 'Masquer les filtres' : 'Afficher les filtres') + (active ? ' (' + active + ' actif' + (active > 1 ? 's' : '') + ')' : '')"></span>
        <x-icon name="chevron-down" class="h-4 w-4" />
    </button>
</div>
