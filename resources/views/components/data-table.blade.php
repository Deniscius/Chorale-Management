@props([
    'headers' => [],
    'caption' => null,
    'emptyTitle' => 'Aucun résultat',
    'emptyMessage' => null,
    'emptyIcon' => 'inbox',
    'loading' => true,
])
@php
    // Phones show each row as a card: CSS reads the column names and the title column from here.
    $columns = array_values($headers);
    $labels = collect($columns)->map(fn ($header, $index) => '--col-'.($index + 1).':'
        .json_encode(strip_tags($header['label']), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))->implode(';');
    $titleColumn = (array_search(true, array_column(array_map(fn ($header) => ['primary' => $header['primary'] ?? false], $columns), 'primary'), true) ?: 0) + 1;
@endphp

<div {{ $attributes->merge(['class' => 'table-surface overflow-hidden scroll-mt-20']) }}>
    <div class="relative">
        @if ($loading)
            <div wire:loading class="absolute inset-x-0 top-0 z-20 h-0.5 animate-pulse bg-slate-900/70"
                aria-hidden="true"></div>
        @endif

        <div class="overflow-x-auto scrollbar-slim" tabindex="0" role="region" aria-label="Résultats">
            <table class="table table-cards transition-opacity duration-150" data-title-column="{{ $titleColumn }}" style="{{ $labels }}" wire:loading.delay.class="opacity-60"
                wire:loading.delay.attr="aria-busy">
                @if ($caption)
                    <caption class="sr-only">{{ $caption }}</caption>
                @endif

                <thead>
                    <tr>
                        @foreach ($headers as $header)
                            <th scope="col"
                                class="{{ $header['align'] ?? 'text-left' }} {{ $header['class'] ?? '' }}">
                                {{ $header['label'] }}
                                @if ($header['hint'] ?? false)
                                    <span
                                        class="ml-1 font-normal normal-case tracking-normal text-slate-400">{{ $header['hint'] }}</span>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>

                <tbody>
                    @if ($slot->isEmpty())
                        <tr>
                            <td colspan="{{ max(count($headers), 1) }}" class="table-empty">
                                <x-empty-state :icon="$emptyIcon" :title="$emptyTitle" :message="$emptyMessage"
                                    :border="false" compact />
                            </td>
                        </tr>
                    @else
                        {{ $slot }}
                    @endif
                </tbody>
            </table>
        </div>
    </div>
</div>
