<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\RehearsalType;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\RehearsalRhythm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class RehearsalRhythmSynchronizer
{
    public const GENERATED_NOTE = 'Répétition ordinaire programmée depuis le rythme de la chorale.';

    public const RESCHEDULED_NOTE = 'Répétition automatiquement annulée après modification du rythme.';

    /** Recover old automatically generated sessions created before synchronization existed. */
    public function repairPreviouslyGenerated(RehearsalRhythm $rhythm): array
    {
        return $this->synchronize($rhythm, $rhythm->getRawOriginal(), true, true);
    }

    /**
     * Update only untouched, future, automatically generated rehearsals.
     * An edited/cancelled session, or one with attendance, works or reminders,
     * remains an explicit exception and must be handled individually.
     *
     * @param  array<string, mixed>|null  $previous  previous rhythm attributes
     * @return array{updated:int,cancelled:int,protected:int,created:int}
     */
    public function synchronize(RehearsalRhythm $rhythm, ?array $previous, bool $repairLegacy = false, bool $repairOutdated = false): array
    {
        $counts = ['updated' => 0, 'cancelled' => 0, 'protected' => 0, 'created' => 0];
        if ($previous !== null) {
            DB::transaction(function () use ($rhythm, $previous, $repairLegacy, $repairOutdated, &$counts): void {
                $current = RehearsalRhythm::query()->whereKey($rhythm->id)->lockForUpdate()->firstOrFail();
                $sessions = Rehearsal::query()->where(function ($query) use ($current, $repairLegacy): void {
                    $query->where('rehearsal_rhythm_id', $current->id);
                    // Older generated sessions predate the rhythm foreign key.
                    // Reconcile only their untouched automatic form; all manual
                    // work, attendance and sent reminders stays protected below.
                    if ($repairLegacy) {
                        $query->orWhere(fn ($legacy) => $legacy->whereNull('rehearsal_rhythm_id')
                            ->where('choir_id', $current->choir_id)
                            ->where('notes', self::GENERATED_NOTE));
                    }
                })
                    ->where(function ($query): void {
                        $query->whereDate('date', '>', today()->toDateString())
                            ->orWhere(fn ($today) => $today->whereDate('date', today()->toDateString())
                                ->where('starts_at', '>=', now()->format('H:i:s')));
                    })
                    ->withExists(['attendances', 'reminders', 'works'])
                    ->orderBy('date')->lockForUpdate()->get();

                // In-app/push reminders are tracked separately from the legacy
                // e-mail/SMS Reminder relation. Those recipients may have already
                // received the original time, so keep the appointment for review.
                $notifiedIds = NotificationDispatch::query()
                    ->where('kind', 'rehearsal')
                    ->where('subject_type', (new Rehearsal)->getMorphClass())
                    ->whereIn('subject_id', $sessions->modelKeys())
                    ->whereNotNull('notified_at')
                    ->pluck('subject_id')->map(fn ($id) => (int) $id)->flip();

                foreach ($sessions as $session) {
                    // Match the old rhythm precisely, so manual changes are not overwritten.
                    $untouched = $session->status === EventStatus::Planifiee
                        && ! $session->is_special
                        && $session->type === RehearsalType::Repetition
                        && $session->notes === self::GENERATED_NOTE
                        && ! $session->attendances_exists && ! $session->reminders_exists && ! $session->works_exists
                        && ! $notifiedIds->has((int) $session->id)
                        && ($session->rehearsal_rhythm_id === null
                            ? ($repairLegacy && $session->created_by === null && $session->created_at->equalTo($session->updated_at)
                                && (int) $session->date->dayOfWeekIso === (int) $previous['weekday']
                                && $session->starts_at === substr((string) $previous['starts_at'], 0, 5)
                                && $session->ends_at === (empty($previous['ends_at']) ? null : substr((string) $previous['ends_at'], 0, 5))
                                && ($session->venue ?: null) === ($previous['venue'] ?: null))
                            : ((int) $session->choir_id === (int) $previous['choir_id']
                                && $session->starts_at === substr((string) $previous['starts_at'], 0, 5)
                                && $session->ends_at === (empty($previous['ends_at']) ? null : substr((string) $previous['ends_at'], 0, 5))
                                && ($session->venue ?: null) === ($previous['venue'] ?: null))
                            || ($repairOutdated && $session->rehearsal_rhythm_id !== null
                                && $session->created_by === null && $session->created_at->equalTo($session->updated_at)));

                    if (! $untouched) {
                        $counts['protected']++;

                        continue;
                    }

                    $date = CarbonImmutable::instance($session->date);
                    $stillScheduled = $current->is_active
                        && (int) $date->dayOfWeekIso === (int) $current->weekday
                        && $date->gte(CarbonImmutable::instance($current->effective_from)->startOfDay())
                        && (! $current->effective_until || $date->lte(CarbonImmutable::instance($current->effective_until)->startOfDay()));

                    if (! $stillScheduled) {
                        $session->update(['status' => EventStatus::Annulee->value, 'notes' => self::RESCHEDULED_NOTE]);
                        $counts['cancelled']++;

                        continue;
                    }

                    $session->fill([
                        'choir_id' => $current->choir_id,
                        'rehearsal_rhythm_id' => $current->id,
                        'starts_at' => $current->starts_at,
                        'ends_at' => $current->ends_at,
                        'venue' => $current->venue,
                    ]);
                    if ($session->isDirty()) {
                        $session->save();
                        $counts['updated']++;
                    }
                }
            }, 3);
        }

        if ($rhythm->is_active) {
            $counts['created'] = app(RehearsalPlanner::class)->generate(
                CarbonImmutable::today(), CarbonImmutable::today()->addDays(45), $rhythm->choir_id, $rhythm->id
            );
        }

        return $counts;
    }
}
