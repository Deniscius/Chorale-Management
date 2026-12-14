<?php

namespace App\Livewire\Commissions;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\ChoirCommission;
use App\Rules\ReadableText;
use App\Services\ActivityReview;
use App\Services\CommissionReportAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    public function mount(ChoirCommission $commission): void
    {
        app(CommissionReportAccess::class)->authorize(auth()->user(), $commission);
        $this->commissionId = $commission->id;
        $this->from = $this->appliedFrom = today()->startOfYear()->toDateString();
        $this->to = $this->appliedTo = today()->toDateString();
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
            $this->from = $this->appliedFrom = substr($this->performedOn, 0, 4).'-01-01';
            $this->to = $this->appliedTo = $this->performedOn;
        }
        $this->showForm = false;
        $this->resetPage();
        $this->dispatch('toast', type: 'success', message: 'Activité réalisée et bilan enregistrés dans le carnet de la commission.');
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
