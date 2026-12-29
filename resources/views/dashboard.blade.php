@inject('chorale', 'App\Services\ChoraleIdentity')
@php
    $me = auth()->user();
    $member = $personalNotebook['member'];
    $firstName = $member?->first_name ?: \Illuminate\Support\Str::before(trim($me->name), ' ');
    $next = $member ? $personalNotebook['timeline']->first() : null;
    $canSing = $me->can('view-module', \App\Enums\UserRole::MODULE_LITURGIQUE);
    // Accounts without a member file still see what the choir is preparing.
    if (! $next && ! $member) {
        $next = $prochainesRepetitions->take(1)->map(fn ($item) => ['title' => 'Répétition de la chorale', 'at' => $item->date->copy()->setTimeFromTimeString($item->starts_at ?: '00:00'), 'venue' => $item->venue])
            ->concat($prochainesCelebrations->take(1)->map(fn ($item) => ['title' => $item->title, 'at' => $item->scheduled_at, 'venue' => $item->venue]))
            ->concat($activitesRecentes->take(1)->map(fn ($item) => ['title' => $item->title, 'at' => $item->starts_at, 'venue' => $item->venue]))
            ->sortBy('at')->first();
    }
@endphp
<x-app-layout>
    <x-slot name="title">Accueil</x-slot>
    <div class="home-top">
        <header class="home-welcome">
            <div class="min-w-0">
                <p class="text-sm text-slate-600">{{ \Illuminate\Support\Str::ucfirst(now()->translatedFormat('l j F Y')) }}</p>
                <h1 class="page-title">Bonjour {{ $firstName }}</h1>
            </div>
        </header>
        @if($cover = $chorale->coverUrl())
            <img src="{{ $cover }}" alt="{{ $chorale->name() }}" class="home-cover">
        @endif
        <section class="next-event" aria-labelledby="next-event-title">
            @if($next)
                <p class="next-date" aria-hidden="true"><b>{{ $next['at']->day }}</b>{{ $next['at']->translatedFormat('M') }}</p>
            @endif
            <div class="next-text min-w-0">
                @if($next)
                    <p class="text-sm">{{ $member ? 'Votre prochain rendez-vous' : 'Prochain rendez-vous de la chorale' }}@if($next['at']->isToday()) · aujourd’hui @elseif($next['at']->isTomorrow()) · demain @endif</p>
                    <h2 id="next-event-title">{{ $next['title'] }}</h2>
                    <p class="mt-1 text-base">{{ \Illuminate\Support\Str::ucfirst($next['at']->translatedFormat('l j F')) }}@if($next['at']->format('H:i') !== '00:00') à {{ $next['at']->format('H:i') }}@endif</p>
                    @if($next['venue'])<p class="text-base">{{ $next['venue'] }}</p>@endif
                @else
                    <h2 id="next-event-title">Aucun rendez-vous prévu</h2>
                    <p class="mt-1 text-base">Les prochaines répétitions et célébrations s’afficheront ici.</p>
                @endif
            </div>
            @if($member)
                <a href="{{ route('personal-notebook.show') }}" wire:navigate class="btn btn-next">Ouvrir mon carnet</a>
            @endif
        </section>
    </div>

    <div class="home-columns">
        @if($tasks->isNotEmpty())
            <section aria-labelledby="home-tasks">
                <h2 id="home-tasks" class="home-title">À faire</h2>
                <ul class="home-list">
                    @foreach($tasks as $task)
                        <li><a href="{{ $task['url'] }}" wire:navigate><span>{{ $task['label'] }}</span><x-icon name="chevron-right" class="h-5 w-5 shrink-0" /></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if($member && $personalNotebook['outstanding'] > 0)
            <section aria-labelledby="home-dues">
                <h2 id="home-dues" class="home-title">Ma cotisation</h2>
                <ul class="home-list"><li><a href="{{ route('personal-notebook.show') }}" wire:navigate><span><strong>{{ number_format($personalNotebook['outstanding'], 0, ',', ' ') }} FCFA</strong> à régulariser</span><x-icon name="chevron-right" class="h-5 w-5 shrink-0" /></a></li></ul>
            </section>
        @endif
        @if($canSing && $chantsAPreparer->isNotEmpty())
            <section aria-labelledby="home-songs">
                <h2 id="home-songs" class="home-title">Chants à préparer</h2>
                <ul class="home-list">
                    @foreach($chantsAPreparer as $song)
                        <li><a href="{{ route('works.show', $song) }}" wire:navigate><span class="min-w-0"><strong class="block">{{ $song->title }}</strong>@if($song->composer)<span class="text-sm text-slate-600">{{ $song->composer }}</span>@endif</span><x-icon name="chevron-right" class="h-5 w-5 shrink-0" /></a></li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if($birthdays->isNotEmpty())
            <section aria-labelledby="home-birthdays">
                <h2 id="home-birthdays" class="home-title">Anniversaires de la semaine</h2>
                <ul class="home-list">
                    @foreach($birthdays as $person)
                        <li><div><span class="flex min-w-0 items-center gap-3"><x-member-avatar :member="$person" /><span>{{ $person->full_name }}</span></span><span class="shrink-0 text-sm text-slate-600">{{ $person->birth_date->isBirthday() ? 'Aujourd’hui' : $person->birth_date->translatedFormat('j F') }}</span></div></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>

    <x-welcome-actions />

    <details class="work-surface p-4">
        <summary class="help-control cursor-pointer rounded-lg px-2 py-3 text-lg font-semibold text-slate-900">Voir les détails de la chorale</summary>
        <div class="mt-4">
    {{-- Indicateurs --}}
    <div class="metric-grid grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @can('view-module', \App\Enums\UserRole::MODULE_MEMBERS)
            <x-stat-card label="Choristes actifs" :value="$kpis['choristes']" icon="users" color="blue"
                :href="route('members.index', ['statut'=>'actif'])" />
        @endcan

        @can('view-module', \App\Enums\UserRole::MODULE_LITURGIQUE)
            <x-stat-card label="Partitions au répertoire" :value="$kpis['partitions']" icon="book" color="purple" :href="route('works.index', ['repertoire'=>'oui']).'#resultats'" />
        @endcan

        @can('view-module', \App\Enums\UserRole::MODULE_COURRIERS)
            <x-stat-card label="Courriers à traiter" :value="$kpis['courriers']" icon="mail" color="amber" :href="route('correspondences.index', ['vue'=>'ouverts']).'#resultats'" />
        @endcan

        @can('view-module', \App\Enums\UserRole::MODULE_COMPTABILITE)
            <x-stat-card label="Solde trésorerie" :value="number_format($kpis['solde'], 0, ',', ' ').' FCFA'"
                icon="banknotes" color="green" :href="route('transactions.index', ['vue'=>'validees']).'#resultats'" />
        @endcan
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- Prochaines répétitions --}}
        @can('view-module', \App\Enums\UserRole::MODULE_LITURGIQUE)
            <section class="work-surface">
                <header class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Prochaines répétitions</h2>
                    <span class="text-xs text-slate-500">{{ $kpis['repetitions'] }} à venir</span>
                </header>

                @if ($prochainesRepetitions->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-slate-500">Aucune répétition planifiée.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($prochainesRepetitions as $rehearsal)
                            <li class="flex items-start gap-4 px-5 py-3">
                                <div class="w-14 shrink-0 rounded-lg bg-slate-100 py-1.5 text-center">
                                    <p class="text-lg font-semibold leading-none text-slate-900">{{ $rehearsal->date->format('d') }}</p>
                                    <p class="mt-0.5 text-xs font-semibold uppercase text-slate-600">{{ $rehearsal->date->translatedFormat('M') }}</p>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-slate-900">
                                        {{ $rehearsal->works_count }} œuvre(s) au programme
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ $rehearsal->date->translatedFormat('l') }}
                                        @if ($rehearsal->timeRange()) — {{ $rehearsal->timeRange() }} @endif
                                        @if ($rehearsal->venue) — {{ $rehearsal->venue }} @endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endcan

        {{-- Célébrations & concerts --}}
        @can('view-module', \App\Enums\UserRole::MODULE_LITURGIQUE)
            <section class="work-surface">
                <header class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Célébrations & concerts</h2>
                    <span class="text-xs text-slate-500">{{ $kpis['concerts'] }} à venir</span>
                </header>

                @if ($prochainesCelebrations->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-slate-500">Aucune célébration planifiée.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($prochainesCelebrations as $performance)
                            <li class="flex items-start gap-4 px-5 py-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-purple-50 text-purple-600">
                                    <x-icon name="sparkles" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-slate-900">{{ $performance->title }}</p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ $performance->scheduled_at->translatedFormat('l j F Y à H:i') }}
                                        @if ($performance->venue) — {{ $performance->venue }} @endif
                                    </p>
                                </div>
                                <x-enum-badge :enum="$performance->type" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endcan

        {{-- Derniers courriers --}}
        @can('view-module', \App\Enums\UserRole::MODULE_COURRIERS)
            <section class="work-surface">
                <header class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Derniers courriers</h2>
                    <span class="text-xs text-slate-500">{{ $kpis['courriers'] }} en attente</span>
                </header>

                @if ($derniersCourriers->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-slate-500">Aucun courrier enregistré.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($derniersCourriers as $courrier)
                            <li class="flex items-start gap-4 px-5 py-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-slate-50 text-slate-500">
                                    <x-icon name="mail" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-slate-900">
                                        <span class="font-mono text-xs text-slate-400">{{ $courrier->reference }}</span>
                                        {{ $courrier->subject }}
                                    </p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ $courrier->sender_name }}
                                        @if ($courrier->service) — {{ $courrier->service->name }} @endif
                                        — {{ $courrier->correspondence_date->translatedFormat('d/m/Y') }}
                                    </p>
                                </div>
                                <x-enum-badge :enum="$courrier->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endcan

        {{-- Activités --}}
        @can('view-module', \App\Enums\UserRole::MODULE_ACTIVITES)
            <section class="work-surface">
                <header class="flex items-center justify-between border-b border-slate-200 px-5 py-3">
                    <h2 class="text-sm font-semibold text-slate-900">Prochaines activités</h2>
                    <span class="text-xs text-slate-500">{{ $kpis['activites'] }} actives</span>
                </header>

                @if ($activitesRecentes->isEmpty())
                    <p class="px-5 py-8 text-center text-sm text-slate-500">Aucune activité à venir.</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($activitesRecentes as $activite)
                            <li class="flex items-start gap-4 px-5 py-3">
                                <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-emerald-50 text-emerald-600">
                                    <x-icon name="chart" class="h-4 w-4" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-medium text-slate-900">{{ $activite->title }}</p>
                                    <p class="truncate text-xs text-slate-500">
                                        {{ $activite->starts_at->translatedFormat('d/m/Y') }}
                                        @if ($activite->venue) — {{ $activite->venue }} @endif
                                    </p>
                                </div>
                                <x-enum-badge :enum="$activite->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endcan
    </div>
        </div>
    </details>
</x-app-layout>
