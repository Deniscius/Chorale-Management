<?php

namespace App\Livewire\Performances;

use App\Enums\EventStatus;
use App\Enums\PerformanceType;
use App\Enums\UserRole;
use App\Livewire\Concerns\InteractsWithModule;
use App\Livewire\Concerns\SuggestsPastValues;
use App\Models\Performance;
use App\Models\Work;
use App\Services\PerformanceFundingPolicy;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Validate;
use Livewire\Component;

class Form extends Component
{
    use InteractsWithModule;
    use SuggestsPastValues;

    public const MODULE_KEY = UserRole::MODULE_LITURGIQUE;

    public ?Performance $performance = null;

    #[Validate('required|string|max:255')]
    public string $title = '';

    #[Validate]
    public string $type = 'messe';

    #[Validate('required|date')]
    public ?string $scheduled_at = null;

    #[Validate('nullable|string|max:255')]
    public ?string $venue = null;

    #[Validate('nullable|string|max:255')]
    public ?string $audience = null;

    #[Validate]
    public string $status = 'planifiee';

    #[Validate('nullable|numeric|min:0|max:999999999999')]
    public ?string $budget = null;

    #[Validate('nullable|numeric|min:0|max:999999999999')]
    public ?string $revenue = null;

    /**
     * Identifiants des œuvres au programme.
     *
     * @var array<int, int>
     */
    #[Validate('array|max:500')]
    public array $works = [];

    #[Validate('nullable|string|max:2000')]
    public ?string $notes = null;

    protected function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PerformanceType::class)],
            'status' => ['required', Rule::enum(EventStatus::class)],
            'works.*' => ['integer', 'distinct', Rule::exists('works', 'id')->whereNull('deleted_at')],
        ];
    }

    public function mount(?Performance $performance = null): void
    {
        $this->authorizeManage();

        $performance = $performance?->exists ? $performance : null;
        $this->performance = $performance;

        if ($performance) {
            $this->fill([
                'title' => $performance->title,
                'type' => $performance->type->value,
                'scheduled_at' => $performance->scheduled_at->format('Y-m-d\TH:i'),
                'venue' => $performance->venue,
                'audience' => $performance->audience,
                'status' => $performance->status->value,
                'budget' => $performance->budget,
                'revenue' => $performance->revenue,
                'works' => $performance->works->pluck('id')->all(),
                'notes' => $performance->notes,
            ]);
        } else {
            $this->scheduled_at = now()->addWeek()->startOfHour()->format('Y-m-d\TH:i');
            $this->venue = Performance::query()->latest('scheduled_at')->value('venue');
            $this->budget = (string) app(PerformanceFundingPolicy::class)->defaultFor($this->type);
        }
    }

    public function updatedType(string $type): void
    {
        if (! $this->performance && PerformanceType::tryFrom($type)) {
            $this->budget = (string) app(PerformanceFundingPolicy::class)->defaultFor($type);
        }
    }

    /** Fill the native date picker with a useful future appointment. */
    public function useSuggestedDate(string $preset): void
    {
        $scheduledAt = match ($preset) {
            'today' => now()->startOfHour(),
            'tomorrow' => now()->addDay()->setTime(19, 0),
            'next_week' => now()->addWeek()->setTime(19, 0),
            default => throw new \InvalidArgumentException('Suggestion de date inconnue.'),
        };

        $this->scheduled_at = $scheduledAt->format('Y-m-d\\TH:i');
    }

    public function save(): void
    {
        $this->authorizeManage();

        $this->validate();

        $data = [
            'title' => $this->title,
            'type' => $this->type,
            'scheduled_at' => $this->scheduled_at,
            'venue' => $this->venue,
            'audience' => $this->audience,
            'status' => $this->status,
            'budget' => $this->budget !== null && $this->budget !== '' ? (float) $this->budget : 0,
            'revenue' => $this->revenue !== null && $this->revenue !== '' ? (float) $this->revenue : 0,
            'notes' => $this->notes,
        ];

        $editing = $this->performance !== null;
        $this->performance = DB::transaction(function () use ($data) {
            $entry = $this->performance ? Performance::query()->lockForUpdate()->findOrFail($this->performance->id) : new Performance(['created_by' => auth()->id()]);
            $entry->fill($data)->save();
            $entry->works()->sync(collect($this->works)->map(fn ($id) => (int) $id)->all());

            return $entry;
        });
        $message = $editing ? 'Célébration mise à jour.' : 'Célébration enregistrée.';

        $this->dispatch('toast', type: 'success', message: $message);
        $this->dispatch('close-form');
    }

    #[Computed]
    public function availableWorks()
    {
        return Work::query()
            ->where(fn ($q) => $q->where('is_repertoire', true)->orWhereIntegerInRaw('id', $this->works))
            ->orderBy('title')
            ->get(['id', 'title', 'type', 'duration_minutes']);
    }

    #[Computed]
    public function typeOptions(): array
    {
        return PerformanceType::options();
    }

    #[Computed]
    public function statusOptions(): array
    {
        return EventStatus::options();
    }

    /** @return list<string> */
    #[Computed]
    public function knownVenues(): array
    {
        return $this->pastValues(Performance::class, 'venue');
    }

    public function render(): View
    {
        return view('livewire.performances.form');
    }
}
