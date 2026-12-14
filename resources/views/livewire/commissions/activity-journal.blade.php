<div class="space-y-6" x-data="{ rubricsDirty: false }"
    @report-rubrics-loaded.window="rubricsDirty = false" @report-rubrics-saved.window="rubricsDirty = false"
    @beforeunload.window="if (rubricsDirty) { $event.preventDefault(); $event.returnValue = ''; }"
    @close-form.window="$wire.set('showForm', false)">
    <x-validation-summary />
    <x-page-header :title="'Activités réalisées · '.$commission->name" icon="chart" subtitle="Renseignez les activités effectivement réalisées, leur bilan et leurs coûts avant de générer le rapport.">
        <x-slot name="actions"><button type="button" wire:click="create" class="btn btn-primary">Ajouter une activité réalisée</button><a href="{{ route('reports.index') }}" class="btn btn-secondary">Centre de rapports</a></x-slot>
    </x-page-header>
    <section class="work-surface p-5">
        <h2 class="font-semibold">Période du bilan</h2>
        <form @submit.capture="if (rubricsDirty && !confirm('Des rubriques ne sont pas enregistrées. Changer de période et abandonner ces modifications ?')) { $event.preventDefault(); $event.stopImmediatePropagation(); }" wire:submit="applyFilters" class="mt-3 flex flex-wrap items-end gap-3">
            <div><label for="journal-from" class="form-label">Du</label><input id="journal-from" type="date" wire:model="from" required class="form-input"></div>
            <div><label for="journal-to" class="form-label">Au</label><input id="journal-to" type="date" wire:model="to" required class="form-input"></div>
            <button class="btn btn-secondary" type="submit">Afficher la période</button>
            <a @click="if (rubricsDirty) { $event.preventDefault(); $refs.rubricsSave.focus(); }" :aria-disabled="rubricsDirty ? 'true' : null" class="btn btn-primary" target="_blank" rel="noopener" href="{{ route('reports.commission', [$commission, 'from' => $appliedFrom, 'to' => $appliedTo]) }}">Générer le rapport de cette période</a>
        </form>
        <p x-cloak x-show="rubricsDirty" class="mt-3 text-sm text-amber-800">Enregistrez les rubriques avant de générer le rapport.</p>
        @if($journalNotice)<p role="status" class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-900">{{ $journalNotice }}</p>@endif
        @if($unfinished->isNotEmpty())
            <div class="mt-5 border-t pt-4"><label for="review-existing" class="form-label">Une activité figure déjà dans l’agenda ? Complétez-la sans créer de doublon.</label><div class="flex flex-wrap items-end gap-3"><div class="min-w-0 flex-1"><x-choice id="review-existing" wire:model="existingId" class="form-select"><option value="">Choisir une activité à clôturer…</option>@foreach($unfinished as $event)<option value="{{ $event->id }}">{{ $event->starts_at->format('d/m/Y') }} · {{ $event->title }}</option>@endforeach</x-choice></div><button type="button" wire:click="useExisting" class="btn btn-secondary">Renseigner son bilan</button></div><x-input-error :messages="$errors->get('existingId')" /></div>
        @endif
        <p class="form-help mt-3">Les dépenses et recettes saisies ici constituent le bilan déclaré par la commission. Elles ne créent aucune écriture comptable. Les montants validés par la comptabilité apparaissent séparément dans le rapport.</p>
    </section>
    @include('livewire.commissions.report-sections')
    <div class="space-y-4">
        @forelse($activities as $activity)
            <article wire:key="review-{{ $activity->id }}" class="work-surface p-5">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-sm text-slate-500">{{ $activity->starts_at->translatedFormat('l d F Y') }} · {{ $activity->type->label() }}</p><h2 class="mt-1 text-lg font-semibold">{{ $activity->title }}</h2><p class="text-sm text-slate-600">{{ $activity->venue ?: 'Lieu non renseigné' }}</p></div><button type="button" class="btn btn-secondary" wire:click="edit({{ $activity->id }})">Compléter le bilan</button></div>
                <p class="mt-3 whitespace-pre-line break-words text-sm">{{ $activity->report ?: 'Bilan à compléter avant le rapport.' }}</p>
                <dl class="mt-4 grid gap-3 sm:grid-cols-3"><div><dt class="text-sm text-slate-500">Budget prévu</dt><dd class="font-semibold">{{ number_format((float) $activity->budget_allocated, 2, ',', ' ') }} FCFA</dd></div><div><dt class="text-sm text-slate-500">Dépenses déclarées</dt><dd class="font-semibold">{{ number_format((float) $activity->budget_spent, 2, ',', ' ') }} FCFA</dd></div><div><dt class="text-sm text-slate-500">Recettes déclarées</dt><dd class="font-semibold">{{ number_format(\App\Services\ActivityReview::receipts($activity) / 100, 2, ',', ' ') }} FCFA</dd></div></dl>
            </article>
        @empty
            <section class="work-surface p-8 text-center"><h2 class="font-semibold">Aucune activité réalisée renseignée sur cette période</h2><p class="mt-2 text-sm text-slate-600">Ajoutez les actions déjà menées par votre commission, avec leurs résultats et leurs coûts. Les activités planifiées ou annulées ne sont pas présentées comme réalisées.</p><button type="button" wire:click="create" class="btn btn-primary mt-4">Renseigner la première activité</button></section>
        @endforelse
    </div>
    {{ $activities->links() }}
    @if($showForm)
        <x-modal-panel :title="$editingId ? 'Compléter le bilan de l’activité' : 'Activité réalisée'" subtitle="Ces informations alimenteront le rapport de votre commission." size="xl">
            <form wire:submit="save" class="space-y-5">
                <x-validation-summary />
                <div><label for="review-title" class="form-label">Activité menée</label><input id="review-title" wire:model="title" required maxlength="255" class="form-input" autofocus><x-input-error :messages="$errors->get('title')" /></div>
                <div class="grid gap-4 sm:grid-cols-2"><div><label for="review-date" class="form-label">Date de réalisation</label><input id="review-date" type="date" wire:model="performedOn" required max="{{ today()->toDateString() }}" class="form-input"><x-input-error :messages="$errors->get('performedOn')" /></div><div><label for="review-type" class="form-label">Type d’activité</label><x-choice id="review-type" wire:model="type" class="form-select">@foreach(\App\Enums\ActivityType::options() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-choice></div></div>
                <div><label for="review-venue" class="form-label">Lieu</label><input id="review-venue" wire:model="venue" maxlength="255" class="form-input"></div>
                <div><label for="review-description" class="form-label">Actions réalisées et déroulement</label><textarea id="review-description" wire:model="description" maxlength="3000" rows="3" class="form-textarea" placeholder="Qu’avez-vous organisé ou réalisé ?"></textarea></div>
                <div><label for="review-participants" class="form-label">Participants et bénéficiaires</label><textarea id="review-participants" wire:model="participants" maxlength="3000" rows="2" class="form-textarea" placeholder="Équipes présentes, nombre de participants, intervenants…"></textarea><p class="form-help">Cette description complète les inscriptions et fiches de présence existantes.</p></div>
                <div><label for="review-outcomes" class="form-label">Bilan et résultats obtenus</label><textarea id="review-outcomes" wire:model="outcomes" required maxlength="5000" rows="4" class="form-textarea" placeholder="Résultats, difficultés rencontrées et suites à donner…"></textarea><x-input-error :messages="$errors->get('outcomes')" /></div>
                <fieldset class="space-y-4 rounded-lg border p-4"><legend class="px-2 font-semibold">Coûts et financement · FCFA</legend>
                    <div><label for="review-budget" class="form-label">Budget prévu pour l’activité</label><input id="review-budget" type="number" wire:model="budget" min="0" step="0.01" class="form-input"><x-input-error :messages="$errors->get('budget')" /></div>
                    <p class="text-sm text-slate-600">Ajoutez chaque dépense et chaque recette réellement constatée. Le total des dépenses est calculé automatiquement. La référence d’un justificatif est facultative.</p>
                    @foreach($items as $index => $item)
                        <div wire:key="review-item-{{ $index }}" class="space-y-3 rounded-lg bg-slate-50 p-3">
                            <div class="grid gap-3 sm:grid-cols-2"><div><label class="form-label" for="review-kind-{{ $index }}">Nature</label><x-choice id="review-kind-{{ $index }}" wire:model="items.{{ $index }}.kind" class="form-select"><option value="expense">Dépense</option><option value="receipt">Recette</option></x-choice></div><div><label class="form-label" for="review-amount-{{ $index }}">Montant · FCFA</label><input id="review-amount-{{ $index }}" type="number" min="0.01" step="0.01" wire:model="items.{{ $index }}.amount" required class="form-input"><x-input-error :messages="$errors->get('items.'.$index.'.amount')" /></div></div>
                            <div><label class="form-label" for="review-label-{{ $index }}">Objet de la dépense ou recette</label><input id="review-label-{{ $index }}" wire:model="items.{{ $index }}.label" maxlength="255" required class="form-input" placeholder="Ex. transport, achat de matériel, participation…"><x-input-error :messages="$errors->get('items.'.$index.'.label')" /></div>
                            <div><label class="form-label" for="review-reference-{{ $index }}">Référence du justificatif</label><input id="review-reference-{{ $index }}" wire:model="items.{{ $index }}.reference" maxlength="255" class="form-input"></div>
                            <button type="button" wire:click="removeItem({{ $index }})" class="btn btn-ghost text-red-700">Retirer cette ligne</button>
                        </div>
                    @endforeach
                    <x-input-error :messages="$errors->get('items')" />
                    <div class="flex flex-wrap gap-2"><button type="button" wire:click="addItem('expense')" class="btn btn-secondary" @disabled(count($items) >= 50)>Ajouter une dépense</button><button type="button" wire:click="addItem('receipt')" class="btn btn-secondary" @disabled(count($items) >= 50)>Ajouter une recette</button></div>
                </fieldset>
                <div class="sticky bottom-0 flex flex-wrap justify-end gap-3 border-t bg-white py-3"><button type="button" x-on:click="requestClose()" class="btn btn-secondary">Annuler</button><button type="submit" wire:loading.attr="disabled" wire:target="save" class="btn btn-primary">Enregistrer le bilan</button></div>
            </form>
        </x-modal-panel>
    @endif
</div>
