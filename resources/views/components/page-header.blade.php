@props(['title', 'subtitle' => null, 'icon' => null])
@php
    // With several secondary actions, phones show the main one and fold the others.
    $actionsHtml = isset($actions) ? $actions->toHtml() : '';
    $folds = str_contains($actionsHtml, 'btn-primary') && preg_match_all('/\bbtn-(?:secondary|soft)\b/', $actionsHtml) > 1;
@endphp

<header class="page-heading">
    <div class="min-w-0">
        <h1 class="page-title">{{ $title }}</h1>
        @if ($subtitle)
            <p class="page-description">{{ $subtitle }}</p>
        @endif
    </div>
    @isset($actions)
        <div @if($folds) x-data="{ more: false }" :class="{ 'actions-folded': !more }" @endif @class(['page-actions', 'actions-folded' => $folds])>
            {{ $actions }}
            @if($folds)
                <button type="button" @click="more = !more" :aria-expanded="more.toString()" class="actions-toggle btn btn-secondary sm:hidden"
                    x-text="more ? 'Moins d’actions' : 'Autres actions'">Autres actions</button>
            @endif
        </div>
    @endisset
</header>
