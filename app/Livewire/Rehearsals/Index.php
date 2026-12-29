<?php

namespace App\Livewire\Rehearsals;

use App\Enums\EventStatus;
use App\Enums\RehearsalType;
use App\Enums\UserRole;
use App\Livewire\Concerns\InteractsWithModule;
use App\Models\Rehearsal;
use App\Models\RehearsalAttendance;
use App\Services\ChoraleAssistant;
use App\Services\ManagementYearContext;
use App\Services\RehearsalChangeAnnouncer;
use App\Services\ReminderDispatcher;
use App\Support\SearchTerms;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

class Index extends Component
{
    use InteractsWithModule;
    use WithPagination;

    public const MODULE_KEY = UserRole::MODULE_LITURGIQUE;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'vue', except: '')]
    public string $overview = '';

    #[Url(as: 'type', except: '')]
    public string $type = '';

    #[Url(as: 'statut', except: 'planifiee')]
    public string $status = 'planifiee';

    #[Url(as: 'periode', except: 'avenir')]
    public string $period = 'avenir';

    public bool $showForm = false;

    public ?int $editingId = null;

    /** Identifiant de la répétition dont le compte rendu est affiché. */
    public ?int $reportId = null;

    /** Compte rendu actuellement proposé (brouillon modifiable). */
    public string $reportDraft = '';

    public bool $generatingReport = false;

    public function mount(): void
    {
        $this->authorizeView();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['overview', 'search', 'type', 'status', 'period'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'type', 'status', 'period', 'overview']);
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeManage();

        $this->editingId = null;
        $this->showForm = true;
    }

    public function edit(int $rehearsalId): void
    {
        $this->authorizeManage();

        $this->editingId = $rehearsalId;
        $this->showForm = true;
    }

    #[On('close-form')]
    public function closeForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->reportId = null;
        $this->reportDraft = '';
    }

    public function delete(int $rehearsalId): void
    {
        $this->authorizeManage();

        $rehearsal = Rehearsal::findOrFail($rehearsalId);
        if ($rehearsal->attendance_finalized_at !== null || $rehearsal->attendances()->exists()) {
            throw ValidationException::withMessages(['operation' => 'Cette répétition possède une fiche de présence. Conservez-la et changez son statut plutôt que de la supprimer.']);
        }
        $upcoming = $rehearsal->date->gte(today());
        $announced = $upcoming && $rehearsal->status !== EventStatus::Annulee && app(RehearsalChangeAnnouncer::class)->wasAnnounced($rehearsal);
        if ($announced || ($upcoming && $rehearsal->rehearsal_rhythm_id !== null)) {
            // Deleting the row would free its slot for the weekly rhythm, and
            // lose track of the members who must hear about the cancellation.
            $rehearsal->update(['status' => EventStatus::Annulee]);
            $this->dispatch('toast', type: 'success', message: 'Répétition annulée.'
                .($announced && config('chorale.reminders.enabled') ? ' Les choristes déjà prévenus en sont informés.' : '')
                .($rehearsal->rehearsal_rhythm_id !== null ? ' Le rythme hebdomadaire ne la reprogrammera pas.' : ''));

            return;
        }
        $rehearsal->delete();

        $this->dispatch('toast', type: 'success', message: 'Répétition supprimée.');
    }

    public function notifySpecial(int $id): void
    {
        $this->authorizeManage();
        $rehearsal = Rehearsal::findOrFail($id);
        abort_unless($rehearsal->is_special && $rehearsal->date->gte(today()) && $rehearsal->status === EventStatus::Planifiee, 422);
        abort_unless(config('chorale.reminders.enabled'), 422, 'Les notifications sont désactivées.');
        $result = app(ReminderDispatcher::class)->dispatchForRehearsal($rehearsal);
        $this->dispatch('toast', type: 'success', message: $result['queued'].' en file, '.$result['sent'].' envoyée(s), '.$result['skipped'].' déjà traitée(s), '.$result['failed'].' échec(s).');
    }

    #[Computed]
    public function rehearsals()
    {
        return Rehearsal::query()
            ->when(app(ManagementYearContext::class)->selected(), fn ($q, $selected) => $q->whereDate('date', '>=', $selected->starts_on)->whereDate('date', '<=', $selected->ends_on))
            ->with('works')
            ->withCount('attendances')
            ->when($this->overview === 'presences', fn ($q) => $q->whereHas('attendances', fn ($q) => $q->where('status', 'present')))
            ->when(trim($this->search) !== '', fn (Builder $query) => SearchTerms::apply($query, $this->search, ['venue', 'notes']))
            ->when($this->type !== '', fn (Builder $query) => $query->where('type', $this->type))
            ->when($this->status !== '', fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->period === 'avenir', fn (Builder $query) => $query->whereDate('date', '>=', today()))
            ->when($this->period === 'passee', fn (Builder $query) => $query->whereDate('date', '<', today()))
            // Un planning se lit de la prochaine séance vers les suivantes.
            // L'historique conserve en revanche la séance la plus récente en tête.
            ->when($this->period === 'avenir', fn (Builder $query) => $query->orderBy('date')->orderBy('starts_at')->orderBy('id'),
                fn (Builder $query) => $query->orderByDesc('date')->orderByDesc('starts_at')->orderByDesc('id'))
            ->paginate(15);
    }

    #[Computed]
    public function editingRehearsal(): ?Rehearsal
    {
        return $this->editingId ? Rehearsal::with('works')->findOrFail($this->editingId) : null;
    }

    #[Computed]
    public function typeOptions(): array
    {
        return RehearsalType::options();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return EventStatus::options();
    }

    #[Computed]
    public function stats(): array
    {
        $row = Rehearsal::query()
            ->when(app(ManagementYearContext::class)->selected(), fn ($q, $year) => $q->whereDate('date', '>=', $year->starts_on)->whereDate('date', '<=', $year->ends_on))
            ->selectRaw(
                'COUNT(*) AS total, COALESCE(SUM(CASE WHEN date >= ? AND status = ? THEN 1 ELSE 0 END), 0) AS avenir, COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS terminees',
                [today()->toDateString(), EventStatus::Planifiee->value, EventStatus::Terminee->value]
            )->toBase()->first();

        return ['total' => (int) $row->total, 'avenir' => (int) $row->avenir, 'terminees' => (int) $row->terminees, 'presence' => RehearsalAttendance::query()->where('status', 'present')
            ->when(app(ManagementYearContext::class)->selected(), fn ($q, $year) => $q->whereHas('rehearsal', fn ($q) => $q->whereDate('date', '>=', $year->starts_on)->whereDate('date', '<=', $year->ends_on)))->count()];
    }

    /**
     * L'assistant IA est-il disponible pour l'utilisateur courant ?
     */
    #[Computed]
    public function aiEnabled(): bool
    {
        if (! config('ai.enabled') || ! $this->canManage()) {
            return false;
        }

        $role = auth()->user()?->role;

        return $role !== null && in_array($role->value, (array) config('ai.roles', []), true);
    }

    /**
     * Répétition dont le compte rendu est ouvert.
     */
    #[Computed]
    public function reportRehearsal(): ?Rehearsal
    {
        return $this->reportId ? Rehearsal::with('works')->findOrFail($this->reportId) : null;
    }

    /**
     * Ouvre la fenêtre de compte rendu : brouillon IA existant ou vide.
     */
    public function openReport(int $rehearsalId): void
    {
        $this->authorizeManage();

        $rehearsal = Rehearsal::findOrFail($rehearsalId);

        $this->reportId = $rehearsal->getKey();
        $this->reportDraft = (string) ($rehearsal->ai_report ?? '');
    }

    /**
     * Demande une proposition de compte rendu à l'assistant.
     */
    #[Computed]
    public function reportContext(): string
    {
        return $this->reportRehearsal ? app(ChoraleAssistant::class)->rehearsalPrompt($this->reportRehearsal) : '';
    }

    public function generateReport(): void
    {
        $this->authorizeManage();

        abort_unless($this->aiEnabled, 403, 'Assistant IA indisponible.');

        $rehearsal = $this->reportRehearsal;

        if (! $rehearsal) {
            return;
        }

        $this->generatingReport = true;

        try {
            $this->reportDraft = app(ChoraleAssistant::class)->generateRehearsalReport($rehearsal);
        } catch (Throwable $exception) {
            Log::warning('Génération du compte rendu indisponible.', ['tenant_id' => app(TenantContext::class)->requireId(), 'rehearsal_id' => $rehearsal->id, 'exception' => get_class($exception)]);
            $this->dispatch('toast', type: 'error', message: 'La génération est momentanément indisponible. Votre brouillon est conservé. Réessayez plus tard.');
        } finally {
            $this->generatingReport = false;
        }
    }

    /**
     * Enregistre le compte rendu, après relecture humaine.
     */
    public function saveReport(): void
    {
        $this->authorizeManage();

        $this->validate([
            'reportDraft' => ['nullable', 'string', 'max:20000'],
        ], attributes: ['reportDraft' => 'compte rendu']);

        $rehearsal = $this->reportRehearsal;

        if (! $rehearsal) {
            return;
        }

        $rehearsal->forceFill([
            'ai_report' => $this->reportDraft !== '' ? $this->reportDraft : null,
            // This field is also the durable rehearsal notebook when AI is off.
            'ai_report_generated_at' => $this->reportDraft !== '' ? now() : null,
        ])->save();

        $this->dispatch('toast', type: 'success', message: 'Compte rendu enregistré.');
        $this->closeReport();
    }

    /**
     * Réinitialise l'état de la fenêtre de compte rendu.
     */
    public function closeReport(): void
    {
        $this->reportId = null;
        $this->reportDraft = '';
    }

    public function render(): View
    {
        return view('livewire.rehearsals.index');
    }
}
