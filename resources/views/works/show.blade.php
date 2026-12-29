<x-app-layout>
    <x-slot name="title">{{ $work->title }}</x-slot>
    <p class="mb-3"><a href="{{ route('works.index') }}" wire:navigate class="link">Tous les chants</a></p>
    <x-page-header :title="$work->title" :subtitle="collect([$work->composer, $work->arranger ? 'arr. '.$work->arranger : null, $work->type->label()])->filter()->implode(' · ')">
        @if($score)
            <x-slot name="actions">
                <a href="{{ route('documents.preview', $score) }}" target="_blank" rel="noopener" class="btn btn-primary"><x-icon name="book" class="h-4 w-4" /> Ouvrir la partition</a>
            </x-slot>
        @endif
    </x-page-header>

    @php($facts = collect([
        'Tonalité' => trim($work->key_signature.' '.$work->mode),
        'Tempo' => $work->tempo ? $work->tempo.' à la noire' : null,
        'Durée' => $work->duration_minutes ? $work->duration_minutes.' min' : null,
        'Langue' => $work->language,
        'Niveau' => $work->difficulty->label(),
        'Temps liturgique' => $work->season?->name,
        'Paroles de' => $work->text_author,
    ])->filter())
    <dl class="song-facts">
        @foreach($facts as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
    </dl>

    <div class="grid gap-8 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section aria-labelledby="song-voices">
            <h2 id="song-voices" class="home-title">{{ $manager ? 'Écouter chaque voix' : 'Écouter ma voix' }}</h2>
            @forelse($recordings as $recording)
                <article class="song-recording">
                    <div class="flex flex-wrap items-center gap-2"><x-enum-badge :enum="$recording->voice" /><h3 class="font-semibold">{{ $recording->title }}</h3></div>
                    @if($recording->audio_path)
                        <audio controls preload="none" class="mt-3 w-full" src="{{ route('voice-space.audio', $recording) }}" aria-label="{{ $recording->title }}, {{ $recording->voice->label() }}">Votre navigateur ne permet pas la lecture audio.</audio>
                    @endif
                    @if($recording->lyrics)
                        <details class="mt-2" @if(! $recording->audio_path) open @endif>
                            <summary class="help-control cursor-pointer py-3 font-semibold">Paroles et notes</summary>
                            <p class="whitespace-pre-wrap text-base leading-7">{{ $recording->lyrics }}</p>
                        </details>
                    @endif
                </article>
            @empty
                <div class="song-empty">
                    <p>{{ ! $manager && ! $voice ? 'Votre pupitre n’est pas encore renseigné. Demandez à la direction de choisir votre voix.' : 'Aucun enregistrement n’est encore relié à ce chant.' }}</p>
                    @if($manager || $voice)<a href="{{ route('voice-space.index') }}" wire:navigate class="btn btn-secondary mt-3">{{ $manager ? 'Ajouter un enregistrement' : 'Voir mon pupitre' }}</a>@endif
                </div>
            @endforelse
        </section>

        <div class="space-y-8">
            <section aria-labelledby="song-dates">
                <h2 id="song-dates" class="home-title">Prochaines dates</h2>
                @if($dates->isEmpty())
                    <p class="text-slate-600">Ce chant n’est pas encore au programme.</p>
                @else
                    <ul class="home-list">
                        @foreach($dates as $date)
                            <li><div><span><strong class="block">{{ $date['title'] }}</strong><span class="text-sm text-slate-600">{{ \Illuminate\Support\Str::ucfirst($date['at']->translatedFormat('l j F')) }}{{ $date['time'] ? ' · '.$date['time'] : '' }}{{ $date['venue'] ? ' · '.$date['venue'] : '' }}</span>@if($date['note'])<span class="mt-1 block text-sm">À travailler : {{ $date['note'] }}</span>@endif</span></div></li>
                        @endforeach
                    </ul>
                @endif
            </section>
            @unless($score)
                <section aria-labelledby="song-score"><h2 id="song-score" class="home-title">Partition</h2>
                    <p class="text-slate-600">{{ $work->score_document_id ? 'La partition est réservée à certaines personnes. Demandez l’accès à la commission liturgique.' : 'Aucune partition n’est encore reliée à ce chant.' }}</p>
                    @if($manager && ! $work->score_document_id)<p class="mt-1 text-slate-600">Modifiez le chant pour choisir un PDF des archives liturgiques.</p>@endif
                </section>
            @endunless
            @if($work->notes)
                <section aria-labelledby="song-notes"><h2 id="song-notes" class="home-title">Conseils de travail</h2><p class="whitespace-pre-wrap text-base">{{ $work->notes }}</p></section>
            @endif
        </div>
    </div>
</x-app-layout>
