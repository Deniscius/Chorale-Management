<section class="work-surface p-5" aria-labelledby="rubrics-heading">
    <h2 id="rubrics-heading" class="text-lg font-semibold">Rubriques libres du rapport</h2>
    <p class="mt-2 text-sm font-semibold">Période appliquée : du {{ \Carbon\Carbon::parse($appliedFrom)->format('d/m/Y') }} au {{ \Carbon\Carbon::parse($appliedTo)->format('d/m/Y') }}.</p>
    <p class="mt-2 text-sm text-slate-600">Ajoutez les sujets traités par votre commission : actions menées, difficultés, formations, projets, recommandations… Chaque titre et chaque texte seront repris dans le rapport de la période affichée.</p>
    <form wire:submit="saveReportSections" @input="rubricsDirty = true" @change="rubricsDirty = true" class="mt-5 space-y-5">
        <x-input-error :messages="$errors->get('reportSections')" />
        @forelse($reportSections as $index => $section)
            <fieldset wire:key="report-section-{{ $section['id'] }}" class="space-y-3 rounded-lg border border-slate-200 p-4">
                <legend class="px-2 font-semibold">Rubrique {{ $index + 1 }}</legend>
                <div><label for="section-title-{{ $index }}" class="form-label">Titre de la rubrique</label><input id="section-title-{{ $index }}" wire:model="reportSections.{{ $index }}.title" maxlength="120" required class="form-input" placeholder="Ex. Activités de formation menées"><x-input-error :messages="$errors->get('reportSections.'.$index.'.title')" /></div>
                <div><label for="section-content-{{ $index }}" class="form-label">Texte à faire apparaître dans le rapport</label><textarea id="section-content-{{ $index }}" wire:model="reportSections.{{ $index }}.content" rows="6" maxlength="12000" class="form-textarea" placeholder="Décrivez ce que la commission a réalisé, les résultats et les éléments à retenir…"></textarea><x-input-error :messages="$errors->get('reportSections.'.$index.'.content')" /></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label for="section-lines-{{ $index }}" class="form-label">Lignes pointillées après le texte</label><input id="section-lines-{{ $index }}" type="number" min="0" max="12" step="1" wire:model="reportSections.{{ $index }}.ruled_lines" class="form-input"><x-input-error :messages="$errors->get('reportSections.'.$index.'.ruled_lines')" /></div>
                    <label class="flex items-center gap-3 text-sm"><input type="checkbox" wire:model="reportSections.{{ $index }}.start_new_page" class="rounded border-slate-300">Commencer cette rubrique sur une nouvelle page</label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="moveReportSection({{ $index }}, -1)" @click="rubricsDirty = true" class="btn btn-secondary btn-sm" @disabled($index === 0) aria-label="Monter la rubrique {{ $index + 1 }}">Monter</button>
                    <button type="button" wire:click="moveReportSection({{ $index }}, 1)" @click="rubricsDirty = true" class="btn btn-secondary btn-sm" @disabled($loop->last) aria-label="Descendre la rubrique {{ $index + 1 }}">Descendre</button>
                    <button type="button" wire:click="removeReportSection({{ $index }})" @click="rubricsDirty = true" class="btn btn-ghost text-red-700" aria-label="Retirer la rubrique {{ $index + 1 }}">Retirer</button>
                </div>
            </fieldset>
        @empty
            <p class="rounded-lg bg-slate-50 p-4 text-sm text-slate-600">Aucune rubrique libre pour cette période. Vous pouvez les ajouter en complément des fiches d’activités et de leurs coûts.</p>
        @endforelse
        <button type="button" wire:click="addReportSection" @click="rubricsDirty = true" class="btn btn-secondary" @disabled(count($reportSections) >= 20)>Ajouter une rubrique</button>
        <fieldset class="space-y-3 rounded-lg border border-slate-200 p-4"><legend class="px-2 font-semibold">Pages supplémentaires pour écrire à la main</legend>
            <div class="grid gap-3 sm:grid-cols-2"><div><label for="writing-pages" class="form-label">Nombre de pages pointillées à la fin</label><input id="writing-pages" type="number" min="0" max="5" step="1" wire:model="writingPages" class="form-input"><x-input-error :messages="$errors->get('writingPages')" /></div><div><label for="writing-title" class="form-label">Titre de ces pages</label><input id="writing-title" wire:model="writingTitle" maxlength="120" required class="form-input"><x-input-error :messages="$errors->get('writingTitle')" /></div></div>
            <p class="form-help">0 désactive les pages supplémentaires. Chaque page reprend le nom de la commission, la période et le papier à en-tête officiel.</p>
        </fieldset>
        <div class="flex flex-wrap items-center gap-3"><button x-ref="rubricsSave" type="submit" wire:loading.attr="disabled" wire:target="saveReportSections" class="btn btn-primary">Enregistrer les rubriques et la mise en page</button><p x-cloak x-show="rubricsDirty" class="text-sm text-amber-800" role="status">Modifications non enregistrées.</p></div>
    </form>
</section>
