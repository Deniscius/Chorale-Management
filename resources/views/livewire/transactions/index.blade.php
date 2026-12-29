<div>
    <x-validation-summary />
    <x-page-header title="Recettes & dépenses" icon="banknotes"
        :subtitle="'Journal des opérations de la chorale — '.$this->stats['total'].' écriture(s).'">
        <x-slot name="actions">
            <a href="{{ route('accounting.accounts') }}" wire:navigate class="btn btn-secondary">Comptes</a>
            <a href="{{ route('accounting.member-expenses', ['activite' => $activityId]) }}" wire:navigate class="btn btn-secondary">Avances des choristes</a>
            <a href="{{ route('accounting.dashboard') }}" wire:navigate class="btn btn-secondary">Synthèse comptable</a>
            @if ($this->canManage())
                <button type="button" wire:click="create"
                    class="btn btn-primary">
                    <x-icon name="plus" class="h-4 w-4" />
                    Nouvelle opération
                </button>
            @endif
        </x-slot>
    </x-page-header>

    <div class="metric-grid grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Recettes" :value="\App\Support\Money::compact($this->stats['recettes'])" icon="banknotes" color="green" :href="route('transactions.index', ['activite'=>$activityId,'compte'=>$accountId,'type'=>'recette','vue'=>'validees']).'#resultats'" />
        <x-stat-card label="Dépenses" :value="\App\Support\Money::compact($this->stats['depenses'])" icon="banknotes" color="red" :href="route('transactions.index', ['activite'=>$activityId,'compte'=>$accountId,'type'=>'depense','vue'=>'validees']).'#resultats'" />
        <x-stat-card label="Solde" :value="\App\Support\Money::compact($this->stats['solde'])" icon="chart" color="blue" :href="route('transactions.index', ['activite'=>$activityId,'compte'=>$accountId,'vue'=>'validees']).'#resultats'" />
        <x-stat-card label="Brouillons" :value="$this->stats['brouillons']" icon="folder" color="amber" :href="route('transactions.index', ['activite'=>$activityId,'compte'=>$accountId,'statut'=>'brouillon']).'#resultats'" />
    </div>

    @if ($overview !== '')
        <p class="my-3 text-sm text-slate-600">Sélection issue d’une carte de synthèse. <a class="underline" href="{{ url()->current() }}" wire:navigate>Tout afficher</a></p>
    @endif
    <x-filter-bar class="mt-6">
        <div class="grid gap-3 md:grid-cols-4">
            <div class="md:col-span-2">
                <label for="search" class="sr-only">Rechercher</label>
                <div class="relative">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                        <x-icon name="search" class="h-4 w-4" />
                    </span>
                    <input id="search" type="search" wire:model.live.debounce.300ms="search"
                        placeholder="Référence, libellé, poste…"
                        class="form-input form-input-icon pr-3">
                </div>
            </div>

            <div>
                <label for="type" class="sr-only">Nature</label>
                <x-choice id="type" wire:model.live="type"
                    class="form-select">
                    <option value="">Recettes & dépenses</option>
                    @foreach ($this->typeOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-choice>
            </div>

            <div>
                <label for="status" class="sr-only">Statut</label>
                <x-choice id="status" wire:model.live="status"
                    class="form-select">
                    <option value="">Tous les statuts</option>
                    @foreach ($this->statusOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-choice>
            </div>

            <div class="md:col-span-2">
                <label for="category" class="sr-only">Poste</label>
                <x-choice id="category" wire:model.live="category"
                    class="form-select">
                    <option value="">Tous les postes</option>
                    @foreach ($this->categoryOptions as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-choice>
            </div>

            <div class="grid grid-cols-2 gap-3 md:col-span-2">
                <x-choice aria-label="Mois" id="month" wire:model.live="month"
                    class="form-select">
                    <option value="">Mois</option>
                    @foreach (range(1, 12) as $m)
                        <option value="{{ $m }}">{{ \App\Support\Months::label($m) }}</option>
                    @endforeach
                </x-choice>

                <x-choice aria-label="Exercice" id="year" wire:model.live="year"
                    class="form-select">
                    <option value="">Année</option>
                    @foreach (range((int) now()->year, (int) now()->year - 4) as $y)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endforeach
                </x-choice>
            </div>
        </div>

        <div class="filter-extra mt-3 grid gap-3 md:grid-cols-2">
            <div><label for="transaction-activity-filter" class="form-label">Activité</label><x-choice id="transaction-activity-filter" wire:model.live="activityId" class="form-select"><option value="">Toutes les activités</option>@foreach($this->activities as $activity)<option value="{{ $activity->id }}">{{ $activity->title }}</option>@endforeach</x-choice></div>
            <div><label for="transaction-account-filter" class="form-label">Compte d’opération</label><x-choice id="transaction-account-filter" wire:model.live="accountId" class="form-select"><option value="">Tous les comptes</option>@foreach($this->accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}{{ $account->is_active ? '' : ' (désactivé)' }}</option>@endforeach</x-choice></div>
        </div>

        @if ($this->search !== '' || $this->type !== '' || $this->status !== '' || $this->category !== '' || $this->month !== '' || $this->year !== '' || $activityId || $accountId)
            <div class="mt-3 flex items-center gap-2 border-t border-slate-100 pt-3">
                <span class="text-xs text-slate-500">Filtres actifs</span>
                <button type="button" wire:click="resetFilters"
                    class="btn btn-soft btn-sm">
                    Tout réinitialiser
                </button>
            </div>
        @endif
    </x-filter-bar>

    @if($this->selectedActivity)
        <section class="work-surface my-4 p-4" aria-label="Contexte de l’activité">
            <h2 class="text-lg">{{ $this->selectedActivity->title }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ $this->selectedActivity->starts_at->format('d/m/Y') }}. Une nouvelle opération sera pré-rattachée à cette activité. Seules les écritures validées ou clôturées entrent dans le bilan.</p>
            <a href="{{ route('activities.detail-report', $this->selectedActivity) }}" target="_blank" rel="noopener" class="btn btn-secondary mt-3">Rapport complet de l’activité</a>
        </section>
    @endif
    @if($activityId)<p class="my-3 text-sm text-slate-600">Toutes les écritures de cette activité sont incluses, même hors de la période globale de travail. Les autres filtres ci-dessus restent applicables.</p>@endif
    <div class="mt-4">
        <x-data-table id="resultats" :headers="[
            ['label' => 'Référence'],
            ['label' => 'Date'],
            ['label' => 'Libellé', 'primary' => true],
            ['label' => 'Nature'],
            ['label' => 'Poste'],
            ['label' => 'Compte'],
            ['label' => 'Montant', 'align' => 'text-right'],
            ['label' => 'Statut'],
            ['label' => 'Actions', 'align' => 'text-right'],
        ]" empty-title="Aucune opération" empty-message="Aucune écriture ne correspond aux filtres sélectionnés."
            empty-icon="banknotes">
            @forelse ($this->transactions as $transaction)
                <tr wire:key="transaction-{{ $transaction->id }}" class="transition hover:bg-slate-50">
                    <td class="whitespace-nowrap px-4 py-3 text-sm font-semibold text-slate-900">
                        {{ $transaction->reference }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-slate-600">
                        {{ $transaction->transaction_date->format('d/m/Y') }}
                    </td>
                    <td class="px-4 py-3">
                        <p class="text-sm text-slate-800">{{ $transaction->description }}</p>
                        @if ($transaction->member || $transaction->activity || $transaction->performance)
                            <p class="mt-0.5 text-xs text-slate-500">
                                @if($transaction->member)<span class="block">Choriste : {{ $transaction->member->full_name }}</span>@endif
                                @if($transaction->activity)<a href="{{ route('transactions.index', ['activite' => $transaction->activity_id]) }}" wire:navigate class="block underline">Activité : {{ $transaction->activity->title }}</a>@endif
                                @if($transaction->performance)<span class="block">Célébration : {{ $transaction->performance->title }}</span>@endif
                                @if($transaction->member_expense_id)<a href="{{ route('accounting.member-expenses', ['activite' => $transaction->activity_id]) }}" wire:navigate class="block underline">Remboursement de l’avance #{{ $transaction->member_expense_id }}</a>@endif
                            </p>
                        @endif
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <x-enum-badge :enum="$transaction->type" />
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-slate-600">
                        {{ $transaction->category ?? '—' }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-sm text-slate-600">
                        {{ $transaction->account?->code ?? '—' }}<p class="text-xs text-slate-500">{{ $transaction->account?->name }}</p>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right text-sm font-semibold {{ $transaction->type->value === 'recette' ? 'text-emerald-700' : 'text-rose-700' }}">
                        {{ $transaction->type->value === 'recette' ? '+' : '−' }} {{ number_format((float) $transaction->amount, 2, ',', ' ') }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3">
                        <x-enum-badge :enum="$transaction->status" />
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        @if ($this->canManage())
                            <div class="flex items-center justify-end gap-1">
                                @if ($transaction->status->value === 'brouillon')
                                    <button type="button" wire:click="classify({{ $transaction->id }})" class="btn btn-secondary btn-sm">Rattacher</button>
                                    <x-confirm-action :call="'validateTransaction('.$transaction->id.')'" title="Valider l’écriture"
                                        message="Cette écriture entrera dans les soldes comptables." label="Valider l’écriture"
                                        icon="sparkles" icon-only trigger-class="rounded-lg p-2 text-slate-500 transition hover:bg-emerald-50 hover:text-emerald-600" />
                                @endif
                                @if (! $transaction->isLocked())
                                <x-row-actions edit="edit" :id="$transaction->id" remove="delete"
                                    :confirm="'Supprimer l\'écriture '.$transaction->reference.' ?'" />
                                @else
                                    <span class="text-xs text-slate-500">Écriture protégée</span>
                                @endif
                            </div>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </div>

    <div class="mt-4">
        {{ $this->transactions->links() }}
    </div>

    @if($showClassification)
        <x-modal-panel title="Rattachement comptable" subtitle="Classer un brouillon sans modifier son règlement." close-event="close-classification" size="md">
            <form wire:submit="saveClassification" class="space-y-4">
                <x-validation-summary />
                <p class="text-sm text-slate-600">Le montant, la date et le bénéficiaire sont conservés. Pour une cotisation ou un remboursement, l’activité doit rester celle du document d’origine.</p>
                <div><label for="classification-activity" class="form-label">Activité</label><x-choice id="classification-activity" wire:model="classificationActivity" class="form-select"><option value="">Opération générale, sans activité</option>@foreach($this->activities as $activity)<option value="{{ $activity->id }}">{{ $activity->starts_at->format('d/m/Y') }} — {{ $activity->title }}</option>@endforeach</x-choice></div>
                <div><label for="classification-account" class="form-label">Compte d’opération</label><x-choice id="classification-account" wire:model="classificationAccount" class="form-select"><option value="">Non classé</option>@foreach($this->accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} — {{ $account->name }}{{ $account->is_active ? '' : ' (désactivé)' }}</option>@endforeach</x-choice></div>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Enregistrer le rattachement</button>
            </form>
        </x-modal-panel>
    @endif
    @if ($showForm)
        <x-modal-panel :title="$editingId ? 'Modifier l\'opération' : 'Nouvelle opération'"
            subtitle="La référence d'écriture (OP/AAAA/0000) est attribuée automatiquement.">
            <livewire:transactions.form :transaction="$this->editingTransaction" :activity-id="$activityId" :key="'operation-form-'.($editingId ?? 'new-'.($activityId ?? 'general'))" />
        </x-modal-panel>
    @endif
</div>
