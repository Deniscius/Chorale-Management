<div class="space-y-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold text-slate-900">Rythmes de répétition</h1>
            <p class="text-sm text-slate-600">Définissez les jours, heures et lieux. Les prochains rendez-vous se synchronisent avec « Mon carnet » à chaque enregistrement.</p>
        </div>
        <a href="{{ route('rehearsals.index') }}" wire:navigate class="btn btn-secondary">Retour aux répétitions</a>
    </header>
    <form wire:submit="save" class="rounded-xl border bg-white p-5 space-y-4">
        <x-validation-summary />
        <p class="text-sm text-slate-600">Chaque changement réel du rythme informe les choristes actifs de cette chorale : notification dans l’application et push pour les comptes, e-mail aux personnes joignables lorsque les envois sont activés.</p>
        <h2 class="font-semibold">{{ $editingId ? 'Modifier le rythme' : 'Nouveau rythme hebdomadaire' }}</h2>
        @if(!$editingId && $replacementRhythms->isNotEmpty())
            <label class="block text-sm">Rythme à remplacer
                <x-choice wire:model="replaces_id" class="form-select mt-1" required>
                    <option value="">Choisissez le rythme à remplacer</option>
                    @foreach($replacementRhythms as $existing)
                        <option value="{{ $existing->id }}">{{ [1=>'Lundi',2=>'Mardi',3=>'Mercredi',4=>'Jeudi',5=>'Vendredi',6=>'Samedi',7=>'Dimanche'][$existing->weekday] }} à {{ substr($existing->starts_at, 0, 5) }} — depuis le {{ $existing->effective_from->format('d/m/Y') }}</option>
                    @endforeach
                </x-choice>
                @error('replaces_id')<span class="text-red-600">{{ $message }}</span>@enderror
                <span class="mt-1 block text-xs text-slate-500">Choisissez l’ancien rythme pour le remplacer à la date d’application. Ses séances futures seront recalculées.</span>
            </label>
        @endif
        <div class="grid gap-4 sm:grid-cols-3">
            <label class="block text-sm">Chorale
                <x-choice wire:model.live="choir_id" class="form-select mt-1" required>
                    @foreach($choirs as $choir)<option value="{{ $choir->id }}">{{ $choir->name }}</option>@endforeach
                </x-choice>
                @error('choir_id')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm">Jour de la semaine
                <x-choice wire:model="weekday" class="form-select mt-1">
                    @foreach([1=>'Lundi',2=>'Mardi',3=>'Mercredi',4=>'Jeudi',5=>'Vendredi',6=>'Samedi',7=>'Dimanche'] as $day=>$name)
                        <option value="{{ $day }}">{{ $name }}</option>
                    @endforeach
                </x-choice>
                @error('weekday')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm">Lieu habituel
                <input wire:model="venue" class="form-input mt-1" maxlength="255">
            </label>
            <label class="block text-sm">Début de séance
                <input wire:model="starts_at" type="time" class="form-input mt-1" required>
                @error('starts_at')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm">Fin de séance
                <input wire:model="ends_at" type="time" class="form-input mt-1">
                @error('ends_at')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="inline-flex items-center gap-2 self-end text-sm">
                <input wire:model="is_active" type="checkbox"> Rythme actif
            </label>
            <label class="block text-sm">Applicable à partir du
                <input wire:model="effective_from" type="date" class="form-input mt-1" required>
                @error('effective_from')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
            <label class="block text-sm">Jusqu'au (facultatif)
                <input wire:model="effective_until" type="date" class="form-input mt-1">
                @error('effective_until')<span class="text-red-600">{{ $message }}</span>@enderror
            </label>
        </div>
        <div class="flex flex-wrap gap-3">
            <button class="btn btn-primary" type="submit">Enregistrer le rythme</button>
            @if($editingId)<button class="btn btn-secondary" type="button" wire:click="$set('editingId', null)">Annuler la modification</button>@endif
        </div>
    </form>
    <section class="rounded-xl border bg-white p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="font-semibold">Rythmes configurés</h2><span class="text-xs text-slate-500">Prochaines séances en premier</span>
            <button type="button" wire:click="generate" wire:confirm="Synchroniser les 45 prochains jours ? Les anciennes séances automatiques sans rythme seront annulées si elles ne correspondent plus aux jours et horaires configurés. Les séances personnalisées et les données d’historique seront conservées." class="btn btn-primary">Synchroniser les 45 prochains jours</button>
        </div>
        <p class="text-xs text-slate-600">Le rythme prend effet à la date « Applicable à partir du », uniquement pour le jour choisi. Si vous modifiez ou remplacez un rythme avec une date future, l’ancien reste valable jusqu’à la veille. La synchronisation annule les anciennes séances automatiques hors rythme, même si un rappel a déjà été envoyé, et conserve l’historique de ces rappels. Les séances personnalisées, avec présences, œuvres ou cahier restent à vérifier individuellement. Aucune répétition passée n’est supprimée.</p>
        <div class="overflow-x-auto">
            <table {{ \App\Support\CardTable::attributes(['Chorale', 'Jour', 'Horaire', 'Période', 'Prochaine séance', 'État', ''], 2) }} class="table table-cards w-full text-left text-sm">
                <thead><tr class="border-b"><th class="p-2">Chorale</th><th class="p-2">Jour</th><th class="p-2">Horaire</th><th class="p-2">Période</th><th class="p-2">Prochaine séance</th><th class="p-2">État</th><th class="p-2"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @forelse($rhythms as $rhythm)
                        <tr wire:key="rhythm-{{ $rhythm->id }}" class="border-b">
                            <td class="p-2">{{ $rhythm->choir?->name }}</td>
                            <td class="p-2">{{ [1=>'Lundi',2=>'Mardi',3=>'Mercredi',4=>'Jeudi',5=>'Vendredi',6=>'Samedi',7=>'Dimanche'][$rhythm->weekday] }}</td>
                            <td class="p-2">{{ substr($rhythm->starts_at, 0, 5) }} – {{ $rhythm->ends_at ? substr($rhythm->ends_at,0,5) : '—' }}</td>
                            <td class="p-2">{{ $rhythm->effective_from->format('d/m/Y') }} – {{ $rhythm->effective_until?->format('d/m/Y') ?? 'Sans fin' }}</td>
                            <td class="p-2">{{ $rhythm->nextOccurrence()?->format('d/m/Y à H:i') ?? 'Aucune séance à venir' }}</td>
                            <td class="p-2">{{ $rhythm->is_active ? 'Actif' : 'Inactif' }}</td>
                            <td class="p-2">
                                <div class="flex flex-wrap items-center gap-3">
                                    <button type="button" wire:click="edit({{ $rhythm->id }})" class="text-choir-700 font-semibold">Modifier</button>
                                    <button type="button" wire:click="repairNotebook({{ $rhythm->id }})"
                                        wire:confirm="Vérifier les anciennes séances automatiques de cette chorale et aligner ce rythme ? Les dates devenues obsolètes seront annulées ; les séances personnalisées, les présences, les œuvres, les cahiers et l’historique des rappels seront conservés."
                                        class="font-semibold text-sky-700">Réparer les carnets</button>
                                    <button type="button" wire:click="remove({{ $rhythm->id }})"
                                        wire:confirm="Supprimer ce rythme et annuler ses séances automatiques futures ? Les répétitions passées et les séances personnalisées ou avec historique seront conservées."
                                        class="font-semibold text-red-700">Supprimer</button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-4 text-slate-500">Aucun rythme configuré.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
