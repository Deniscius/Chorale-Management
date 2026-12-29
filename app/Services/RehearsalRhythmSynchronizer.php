<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\RehearsalType;
use App\Models\AuditEvent;
use App\Models\Choir;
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
        $orphans = $this->reconcileOrphans($rhythm->choir_id);
        $counts = $this->synchronize($rhythm, $rhythm->getRawOriginal(), true, true);
        $counts['updated'] += $orphans['linked'];
        $counts['cancelled'] += $orphans['cancelled'];
        $counts['protected'] += $orphans['protected'];

        return $counts;
    }

    /**
     * Recover generated appointments whose schedule was deleted. Match against
     * every current rhythm for the choir, never just the rhythm being edited.
     * Reminder history survives cancellation and does not freeze obsolete dates.
     *
     * @return array{linked:int,cancelled:int,protected:int}
     */
    public function reconcileOrphans(int $choirId, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($choirId, $dryRun): array {
            Choir::query()->findOrFail($choirId);
            $rhythms = RehearsalRhythm::query()->where('choir_id', $choirId)
                ->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
            $sessions = Rehearsal::query()->where('choir_id', $choirId)
                ->whereNull('rehearsal_rhythm_id')->where('status', EventStatus::Planifiee->value)
                ->where('type', RehearsalType::Repetition->value)->where('is_special', false)
                ->where('notes', self::GENERATED_NOTE)
                ->where(fn ($query) => $query->whereDate('date', '>', today()->toDateString())
                    ->orWhere(fn ($today) => $today->whereDate('date', today()->toDateString())
                        ->where('starts_at', '>=', now()->format('H:i:s'))))
                ->withExists(['attendances', 'works'])->orderBy('id')->lockForUpdate()->get();
            $editedIds = AuditEvent::query()->where('subject_type', (new Rehearsal)->getMorphClass())
                ->where('action', 'updated')->whereIn('subject_id', $sessions->modelKeys())
                ->pluck('subject_id')->map(fn ($id) => (int) $id)->flip();
            $counts = ['linked' => 0, 'cancelled' => 0, 'protected' => 0];
            foreach ($sessions as $session) {
                if ($session->created_by !== null || ! $session->created_at->equalTo($session->updated_at)
                    || $editedIds->has((int) $session->id)
                    || $session->attendances_exists || $session->works_exists
                    || $session->attendance_finalized_at || filled($session->ai_report)) {
                    $counts['protected']++;

                    continue;
                }
                $matching = $rhythms->first(fn (RehearsalRhythm $rhythm) => $session->date->dayOfWeekIso === $rhythm->weekday
                    && $session->date->gte($rhythm->effective_from)
                    && (! $rhythm->effective_until || $session->date->lte($rhythm->effective_until))
                    && $session->starts_at === substr($rhythm->starts_at, 0, 5)
                    && $session->ends_at === ($rhythm->ends_at ? substr($rhythm->ends_at, 0, 5) : null)
                );
                if ($matching) {
                    if (! $dryRun) {
                        $session->update(['rehearsal_rhythm_id' => $matching->id, 'rhythm_date' => $session->date->toDateString()]);
                    }
                    $counts['linked']++;
                } else {
                    if (! $dryRun) {
                        $session->update(['status' => EventStatus::Annulee->value, 'notes' => self::RESCHEDULED_NOTE]);
                    }
                    $counts['cancelled']++;
                }
            }

            return $counts;
        }, 3);
    }

    /**
     * Update only untouched, future, automatically generated rehearsals.
     * Manual changes, attendance, works and reports remain explicit exceptions.
     * Sent reminders protect an existing appointment's time, but do not prevent
     * cancelling an obsolete appointment. Their history is always retained.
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
                    // work and attendance stay protected below. Reminder history
                    // survives any cancellation of an obsolete appointment.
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
                        && ! $session->attendances_exists && ! $session->works_exists
                        && ! $session->attendance_finalized_at && blank($session->ai_report)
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

                    // Keep already announced times for individual review, but
                    // an obsolete day above must no longer remain planned.
                    if ($session->reminders_exists || $notifiedIds->has((int) $session->id)) {
                        $counts['protected']++;

                        continue;
                    }

                    $session->fill([
                        'choir_id' => $current->choir_id,
                        'rehearsal_rhythm_id' => $current->id,
                        'rhythm_date' => $session->rhythm_date?->toDateString() ?? $date->toDateString(),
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
