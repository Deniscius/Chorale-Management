<?php

namespace App\Livewire\Commissions;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ChoirCommission;
use App\Models\CommissionReportDraft;
use App\Rules\ReadableText;
use App\Services\ActivityReview;
use App\Services\CommissionReportAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

final class ActivityJournal extends Component
{
    use WithPagination;

    #[Locked]
    public int $commissionId;

    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public string $appliedFrom;

    #[Locked]
    public string $appliedTo;

    public string $from = '';

    public string $to = '';

    public bool $showForm = false;

    public string $existingId = '';

    public string $title = '';

    public string $type = 'autre';

    public string $performedOn = '';

    public string $venue = '';

    public string $description = '';

    public string $participants = '';

    public string $outcomes = '';

    public string $budget = '';

    public array $items = [];

    public array $reportSections = [];

    public string $writingPages = '0';

    public string $writingTitle = 'Notes complémentaires';

    public string $journalNotice = '';

    #[Locked]
    public ?int $reportVersion = null;

    public function mount(ChoirCommission $commission): void
    {
        app(CommissionReportAccess::class)->authorize(auth()->user(), $commission);
        $this->commissionId = $commission->id;
        $this->from = $this->appliedFrom = today()->startOfYear()->toDateString();
        $this->to = $this->appliedTo = today()->toDateString();
        $latest = $commission->reportDrafts()->latest('updated_at')->latest('id')->first();
        if ($latest) {
            $this->from = $this->appliedFrom = $latest->period_start->toDateString();
            $this->to = $this->appliedTo = $latest->period_end->toDateString();
        }
        $this->loadReportDraft();
    }

    private function commission(): ChoirCommission
    {
        $commission = ChoirCommission::findOrFail($this->commissionId);
        app(CommissionReportAccess::class)->authorize(auth()->user(), $commission);

        return $commission;
    }

    public function applyFilters(): void
    {
        $this->commission();
        $this->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $this->appliedFrom = $this->from;
        $this->appliedTo = $this->to;
        $this->journalNotice = '';
        $this->loadReportDraft();
        $this->resetPage();
    }

    public function create(): void
    {
        $this->commission();
        $this->reset(['editingId', 'title', 'type', 'venue', 'description', 'participants', 'outcomes', 'budget', 'items']);
        $this->performedOn = today()->toDateString();
        $this->resetValidation();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $activity = $this->commission()->activities()->where('status', '!=', 'annulee')->whereDate('starts_at', '<=', today())->findOrFail($id);
        $this->editingId = $activity->id;
        $this->title = $activity->title;
        $this->type = $activity->type->value;
        $this->performedOn = $activity->starts_at->toDateString();
        $this->venue = $activity->venue ?? '';
        $this->description = $activity->description ?? '';
        $this->outcomes = $activity->report ?? '';
        $this->budget = (string) $activity->budget_allocated;
        $this->participants = $activity->review_data['participants'] ?? '';
        $this->items = $activity->review_data['items'] ?? [];
        if (! $this->items && ActivityReview::cents($activity->budget_spent) > 0) {
            $this->items[] = ['kind' => 'expense', 'label' => 'Dépenses déjà déclarées', 'amount' => (string) $activity->budget_spent, 'reference' => ''];
        }
        $this->resetValidation();
        $this->showForm = true;
    }

    public function useExisting(): void
    {
        $this->commission();
        $this->validate(['existingId' => ['required', 'integer']]);
        $this->edit((int) $this->existingId);
    }

    public function addItem(string $kind): void
    {
        $this->commission();
        abort_unless(in_array($kind, ['expense', 'receipt'], true) && count($this->items) < 50, 422);
        $this->items[] = ['kind' => $kind, 'label' => '', 'amount' => '', 'reference' => ''];
    }

    public function removeItem(int $index): void
    {
        $this->commission();
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function save(): void
    {
        $commission = $this->commission();
        $this->validate([
            'title' => ['required', 'string', 'max:255', new ReadableText],
            'type' => ['required', Rule::enum(ActivityType::class)],
            'performedOn' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'venue' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:3000'],
            'participants' => ['nullable', 'string', 'max:3000'], 'outcomes' => ['required', 'string', 'max:5000'],
            'budget' => ['nullable', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
            'items' => ['array', 'max:50'], 'items.*' => ['array:kind,label,amount,reference'],
            'items.*.kind' => ['required', 'in:expense,receipt'],
            'items.*.label' => ['required', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,10}(?:\.\d{1,2})?$/'],
            'items.*.reference' => ['nullable', 'string', 'max:255'],
        ], [], ['performedOn' => 'date de réalisation', 'outcomes' => 'bilan et résultats', 'items.*.label' => 'objet du mouvement', 'items.*.amount' => 'montant']);
        $items = array_map(fn ($item) => ['kind' => $item['kind'], 'label' => trim($item['label']),
            'amount' => ActivityReview::decimal(ActivityReview::cents($item['amount'])), 'reference' => trim($item['reference'] ?? '')], $this->items);
        $expenses = collect($items)->where('kind', 'expense')->sum(fn ($item) => ActivityReview::cents($item['amount']));
        if ($expenses > 999999999999) {
            $this->addError('items', 'Le total des dépenses dépasse le montant maximal autorisé.');

            return;
        }
        DB::transaction(function () use ($commission, $items, $expenses): void {
            $activity = $this->editingId ? $commission->activities()->where('status', '!=', 'annulee')->lockForUpdate()->findOrFail($this->editingId) : new Activity;
            $startsAt = Carbon::parse($this->performedOn)
                ->setTimeFromTimeString($activity->exists ? $activity->starts_at->format('H:i:s') : '00:00:00');
            $endsAt = $activity->exists && $activity->ends_at
                ? $startsAt->copy()->addSeconds((int) max(0, $activity->starts_at->diffInSeconds($activity->ends_at))) : null;
            $activity->fill(['choir_commission_id' => $commission->id, 'title' => trim($this->title), 'type' => $this->type,
                'starts_at' => $startsAt, 'ends_at' => $endsAt, 'venue' => trim($this->venue) ?: null, 'description' => trim($this->description) ?: null,
                'report' => trim($this->outcomes), 'status' => 'terminee', 'budget_allocated' => $this->budget ?: '0.00',
                'budget_spent' => ActivityReview::decimal($expenses), 'review_data' => ['participants' => trim($this->participants), 'items' => $items]]);
            if (! $activity->exists) {
                $activity->created_by = auth()->id();
            }
            $activity->save();
        }, 3);
        if ($this->performedOn < $this->appliedFrom || $this->performedOn > $this->appliedTo) {
            $this->journalNotice = 'L’activité a été enregistrée en dehors de la période affichée. Ajustez les dates pour la retrouver ; vos rubriques actuelles sont conservées.';
        }
        $this->showForm = false;
        $this->resetPage();
        $this->dispatch('toast', type: 'success', message: 'Activité réalisée et bilan enregistrés dans le carnet de la commission.');
    }

    private function loadReportDraft(): void
    {
        $draft = $this->commission()->reportDrafts()->whereDate('period_start', $this->appliedFrom)->whereDate('period_end', $this->appliedTo)->first();
        $this->reportSections = $draft?->sections ?? [];
        $this->writingPages = (string) ($draft?->writing_pages ?? 0);
        $this->writingTitle = $draft?->writing_title ?? 'Notes complémentaires';
        $this->reportVersion = $draft?->version;
        $this->resetValidation();
        $this->dispatch('report-rubrics-loaded');
    }

    public function addReportSection(): void
    {
        $this->commission();
        abort_if(count($this->reportSections) >= 20, 422);
        $this->reportSections[] = ['id' => (string) Str::uuid(), 'title' => '', 'content' => '', 'start_new_page' => false, 'ruled_lines' => 0];
    }

    public function removeReportSection(int $index): void
    {
        $this->commission();
        unset($this->reportSections[$index]);
        $this->reportSections = array_values($this->reportSections);
    }

    public function moveReportSection(int $index, int $direction): void
    {
        $this->commission();
        abort_unless(in_array($direction, [-1, 1], true), 422);
        $next = $index + $direction;
        if (isset($this->reportSections[$index], $this->reportSections[$next])) {
            [$this->reportSections[$index], $this->reportSections[$next]] = [$this->reportSections[$next], $this->reportSections[$index]];
        }
    }

    public function saveReportSections(): void
    {
        $this->commission();
        $this->validate([
            'reportSections' => ['array', 'list', 'max:20'],
            'reportSections.*' => ['array:id,title,content,start_new_page,ruled_lines'],
            'reportSections.*.id' => ['required', 'uuid', 'distinct'],
            'reportSections.*.title' => ['required', 'string', 'max:120'],
            'reportSections.*.content' => ['nullable', 'string', 'max:12000'],
            'reportSections.*.start_new_page' => ['required', 'boolean'],
            'reportSections.*.ruled_lines' => ['required', 'integer', 'min:0', 'max:12'],
            'writingPages' => ['required', 'integer', 'min:0', 'max:5'],
            'writingTitle' => ['required', 'string', 'max:120'],
        ], [], ['reportSections.*.title' => 'titre de rubrique', 'reportSections.*.content' => 'texte de rubrique', 'writingPages' => 'nombre de pages pointillées', 'writingTitle' => 'titre des pages pointillées']);
        $invalidSections = false;
        foreach ($this->reportSections as $index => $section) {
            if (blank($section['content'] ?? null) && (int) $section['ruled_lines'] === 0) {
                $invalidSections = true;
                $this->addError("reportSections.{$index}.content", 'Saisissez un texte ou prévoyez des lignes pointillées à compléter à la main.');
            }
        }
        if ($invalidSections) {
            return;
        }
        $sections = array_map(fn ($section) => ['id' => $section['id'], 'title' => trim($section['title']),
            'content' => trim($section['content'] ?? ''), 'start_new_page' => (bool) $section['start_new_page'], 'ruled_lines' => (int) $section['ruled_lines']], $this->reportSections);
        $draft = DB::transaction(function () use ($sections): CommissionReportDraft {
            $commission = ChoirCommission::lockForUpdate()->findOrFail($this->commissionId);
            app(CommissionReportAccess::class)->authorize(auth()->user(), $commission);
            $draft = $commission->reportDrafts()->whereDate('period_start', $this->appliedFrom)->whereDate('period_end', $this->appliedTo)->lockForUpdate()->first();
            if ($draft?->version !== $this->reportVersion) {
                throw ValidationException::withMessages(['reportSections' => 'Ce rapport a été modifié par un autre responsable. Conservez votre texte et rechargez la page avant de le fusionner.']);
            }
            $draft ??= new CommissionReportDraft(['choir_commission_id' => $commission->id, 'period_start' => $this->appliedFrom, 'period_end' => $this->appliedTo]);
            $draft->fill(['sections' => $sections, 'writing_pages' => (int) $this->writingPages, 'writing_title' => trim($this->writingTitle),
                'version' => ($draft->version ?? 0) + 1, 'updated_by' => auth()->id()]);
            $draft->save();

            return $draft;
        }, 3);
        $this->reportSections = $draft->sections;
        $this->reportVersion = $draft->version;
        $this->writingTitle = $draft->writing_title;
        $this->writingPages = (string) $draft->writing_pages;
        $this->dispatch('report-rubrics-saved');
        $this->dispatch('toast', type: 'success', message: 'Rubriques et pages complémentaires enregistrées pour cette période.');
    }

    public function render()
    {
        $commission = $this->commission();
        $activities = $commission->activities()->where('status', 'terminee')
            ->whereDate('starts_at', '>=', $this->appliedFrom)->whereDate('starts_at', '<=', $this->appliedTo)
            ->withCount('participants')->orderByDesc('starts_at')->orderByDesc('id')->paginate(15);

        $unfinished = $commission->activities()->whereNotIn('status', ['terminee', 'annulee'])
            ->whereDate('starts_at', '<=', today())->whereDate('starts_at', '>=', $this->appliedFrom)
            ->whereDate('starts_at', '<=', $this->appliedTo)->orderByDesc('starts_at')->get(['id', 'title', 'starts_at']);

        return view('livewire.commissions.activity-journal', compact('commission', 'activities', 'unfinished'));
    }
}
