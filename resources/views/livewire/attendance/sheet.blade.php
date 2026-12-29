<div>
    <x-validation-summary />
    <x-page-header title="Fiches de présence" icon="users"
        subtitle="Saisissez les faits, enregistrez un brouillon puis finalisez la fiche pour la transmettre à la comptabilité." />

    <div class="work-surface p-5">
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-[12rem_15rem_minmax(0,1fr)]">
            <div>
                <label for="attendance-type" class="form-label">Type d’événement</label>
                <x-choice id="attendance-type" wire:model.live="eventType" class="form-select">
                    <option value="rehearsal">Répétition</option>
                    <option value="activity">Activité</option>
                </x-choice>
            </div>
            <div>
                <label for="attendance-period" class="form-label">Période</label>
                <x-choice id="attendance-period" wire:model.live="eventPeriod" class="form-select">
                    <option value="recent">Récentes et à venir</option>
                    <option value="all">Tout l’historique</option>
                </x-choice>
            </div>
            <div>
                <label for="attendance-event" class="form-label">Événement</label>
                <x-choice id="attendance-event" wire:model.live="eventId" class="form-select" data-searchable aria-describedby="attendance-event-help" data-placeholder="Rechercher une date, un jour ou un lieu…">
                    <option value="">Choisir un événement…</option>
                    @foreach($this->events->groupBy(fn ($event) => ($eventType === 'rehearsal' ? $event->date : $event->starts_at)->isToday() ? 'Aujourd’hui' : (($eventType === 'rehearsal' ? $event->date : $event->starts_at)->isFuture() ? 'À venir' : 'Passés'))->sortBy(fn ($events, $period) => array_search($period, ['Aujourd’hui', 'À venir', 'Passés'])) as $period => $events)
                        <optgroup label="{{ $period }}">
                            @foreach($events->sortBy(fn ($event) => $period === 'Passés' ? -($eventType === 'rehearsal' ? $event->date : $event->starts_at)->timestamp : ($eventType === 'rehearsal' ? $event->date : $event->starts_at)->timestamp) as $event)
                                <option value="{{ $event->id }}">
                                    {{ ($eventType === 'rehearsal' ? $event->date : $event->starts_at)->translatedFormat('l d/m/Y') }} · {{ $eventType === 'rehearsal' ? ($event->timeRange() ?: 'Horaire à préciser') : $event->starts_at->format('H:i') }}
                                    — {{ $eventType === 'rehearsal' ? ($event->venue ?: 'Lieu à préciser') : $event->title }}
                                    · {{ $event->status->label() }}{{ $event->attendance_finalized_at ? ' · Fiche finalisée' : '' }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </x-choice>
                <p id="attendance-event-help" class="form-help">Par défaut : 30 jours passés et 45 jours à venir. Recherchez par date, jour ou lieu. Les annulations sans présence sont masquées ; les fiches déjà renseignées restent accessibles.</p>
                <x-input-error :messages="$errors->get('eventId')" class="mt-1" />
                @if($this->events->isEmpty())
                    <div class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                        Aucun événement disponible sur cette période.
                        @if($eventPeriod !== 'all')<button type="button" wire:click="$set('eventPeriod', 'all')" class="mt-2 block font-semibold text-primary-700 underline underline-offset-2">Consulter tout l’historique</button>@endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if($this->selectedEvent)
        @if($eventType === 'activity' && !$this->isFinalized())
            @can('manage-attendance')
                <section class="work-surface mt-5 p-5" aria-label="Ajouter des choristes à l’activité">
                    <h2 class="font-semibold">Choristes attendus pour cette activité</h2>
                    <p class="mt-1 text-sm text-slate-600">Sélectionnez les participants pour préparer la fiche. L’ajout ne les marque pas présents. Les frais de participation s’appliquent aux choristes actifs ; les intervenants extérieurs en sont exclus.</p>
                    <x-input id="attendance-member-search" name="memberSearch" label="Rechercher un choriste" wire:model.live.debounce.300ms="memberSearch" class="mt-3" />
                    <fieldset class="mt-3 max-h-60 space-y-2 overflow-y-auto rounded-lg border p-3">
                        <legend class="px-1 text-sm font-medium">Choristes actifs et intervenants disponibles</legend>
                        @forelse($this->availableMembers as $member)
                            <label wire:key="available-{{ $eventId }}-{{ $member->id }}" class="flex items-center gap-2"><input type="checkbox" wire:model="selectedMemberIds" value="{{ $member->id }}">{{ $member->full_name }}{{ $member->status === \App\Enums\MemberStatus::Externe ? ' · Intervenant extérieur' : '' }}</label>
                        @empty<p class="text-sm text-slate-600">Aucun autre participant disponible ne correspond à la recherche.</p>@endforelse
                    </fieldset>
                    <div class="mt-3 flex flex-wrap gap-3"><button type="button" wire:click="selectVisibleMembers" class="btn btn-secondary">Sélectionner la liste affichée</button><button type="button" wire:click="addSelectedMembers" wire:loading.attr="disabled" class="btn btn-primary">Ajouter à la fiche</button></div>
                </section>
            @endcan
        @endif
        <div class="work-surface mt-5">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    <h2 class="font-semibold text-slate-900">Feuille des choristes attendus</h2>
                    <p class="text-sm text-slate-600">
                        {{ collect($rows)->filter(fn ($row) => filled($row['status']))->count() }} sur {{ count($rows) }} renseignés ·
                        @if($this->isFinalized())
                            <span class="font-semibold text-emerald-700">Finalisée le {{ $this->selectedEvent->attendance_finalized_at->format('d/m/Y à H:i') }}</span>
                        @else
                            <span class="font-semibold text-amber-700">Brouillon</span>
                        @endif
                    </p>
                </div>
                @can('manage-attendance')
                    @if(!$this->isFinalized())
                        <button type="button" wire:click="markAllPresent" class="btn btn-soft">Marquer les non renseignés présents</button>
                    @endif
                @endcan
            </div>

            @if(count($rows) === 0)
                <div class="p-8 text-center text-sm text-slate-600">
                    {{ $eventType === 'activity' ? 'Aucun participant inscrit. Ajoutez les choristes attendus avec la sélection ci-dessus.' : 'Aucun choriste actif à afficher.' }}
                </div>
            @else
                <div class="overflow-x-auto">
                    <table {{ \App\Support\CardTable::attributes(['Choriste', 'Présence', 'Minutes de retard', 'Motif accepté']) }} class="table table-cards min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50"><tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-600">Choriste</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-600">Présence</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-600">Minutes de retard</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold uppercase text-slate-600">Motif accepté</th>
                        </tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($rows as $index => $row)
                                <tr wire:key="attendance-row-{{ $eventType }}-{{ $eventId }}-{{ $row['member_id'] }}">
                                    <td class="px-4 py-3 text-sm font-medium text-slate-900"><span class="flex items-center gap-3">@if($face = $this->faces->get($row['member_id']))<x-member-avatar :member="$face" />@endif<span>{{ $row['name'] }}</span></span></td>
                                    <td class="px-4 py-3">
                                        <fieldset class="status-choice" @disabled($this->isFinalized())>
                                            <legend class="sr-only">Présence de {{ $row['name'] }}</legend>
                                            @foreach($this->statusOptions as $value => $label)
                                                <label><input type="radio" name="attendance-{{ $row['member_id'] }}" value="{{ $value }}" wire:model.live="rows.{{ $index }}.status"><span>{{ $label }}</span></label>
                                            @endforeach
                                        </fieldset>
                                        @if($row['status'] && !$this->isFinalized())
                                            <button type="button" wire:click="$set('rows.{{ $index }}.status', '')" class="help-control text-sm text-slate-600 underline" aria-label="Effacer la présence de {{ $row['name'] }}">Effacer</button>
                                        @endif
                                        <x-input-error :messages="$errors->get('rows.'.$index.'.status')" class="mt-1" />
                                    </td>
                                    <td @class(['px-4 py-3', 'card-cell-empty' => $row['status'] !== 'late'])>
                                        @if($row['status'] === 'late')
                                            <input type="number" inputmode="numeric" min="1" max="1440" wire:model="rows.{{ $index }}.minutes_late" @disabled($this->isFinalized()) class="form-input w-full sm:w-32" aria-label="Minutes de retard de {{ $row['name'] }}">
                                            <x-input-error :messages="$errors->get('rows.'.$index.'.minutes_late')" class="mt-1" />
                                        @else <span class="text-slate-400">—</span> @endif
                                    </td>
                                    <td @class(['px-4 py-3', 'card-cell-empty' => $row['status'] !== 'excuse'])>
                                        @if($row['status'] === 'excuse')
                                            <input type="text" maxlength="1000" wire:model="rows.{{ $index }}.excuse_reason" @disabled($this->isFinalized()) class="form-input w-full sm:min-w-56" aria-label="Motif accepté pour {{ $row['name'] }}">
                                            <x-input-error :messages="$errors->get('rows.'.$index.'.excuse_reason')" class="mt-1" />
                                        @else <span class="text-slate-400">—</span> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="flex flex-wrap justify-end gap-3 border-t border-slate-200 px-5 py-4">
                <a href="{{ route('attendance.report', [$eventType === 'rehearsal' ? 'repetition' : 'activite', $eventId, 'document' => 'fiche']) }}" target="_blank" rel="noopener" class="btn btn-secondary">Imprimer la fiche de présence</a>
                @if($eventType === 'activity')<a href="{{ route('activities.detail-report', $eventId) }}" target="_blank" rel="noopener" class="btn btn-secondary">Rapport de l’activité</a>@endif
                @if(!$this->isFinalized())
                    <a href="{{ route('attendance.report', [$eventType === 'rehearsal' ? 'repetition' : 'activite', $eventId]) }}" target="_blank" rel="noopener" class="btn btn-secondary">Rapport provisoire (données enregistrées)</a>
                @endif
            </div>
            <div class="sheet-actions flex flex-wrap justify-end gap-3 border-t border-slate-200 px-5 py-4">
                @if($this->isFinalized())
                    <a href="{{ route('attendance.report', [$eventType === 'rehearsal' ? 'repetition' : 'activite', $eventId]) }}" target="_blank" rel="noopener" class="btn btn-primary"><x-icon name="archive" class="h-4 w-4" />Voir le rapport officiel</a>
                    @can('finalize-attendance')<x-confirm-action call="reopen" title="Corriger la fiche" message="Les incidents du rapport courant seront annulés." label="Corriger la fiche" />@endcan
                @elseif(count($rows) > 0)
                    @can('manage-attendance')<button type="button" wire:click="saveDraft" class="btn btn-secondary">Enregistrer le brouillon</button>@endcan
                    @can('finalize-attendance')<x-confirm-action call="finalize" title="Finaliser la fiche" message="Les absences et retards non excusés seront transmis à la comptabilité." label="Finaliser la fiche" trigger-class="btn btn-primary" />@endcan
                @endif
            </div>
        </div>
    @endif
</div>
