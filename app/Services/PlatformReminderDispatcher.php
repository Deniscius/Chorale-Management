<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\UserRole;
use App\Mail\MailDeliveryRejected;
use App\Models\Activity;
use App\Models\AttendanceIncident;
use App\Models\Contribution;
use App\Models\Correspondence;
use App\Models\InstrumentMaintenance;
use App\Models\InstrumentMovement;
use App\Models\NotificationDispatch;
use App\Models\Performance;
use App\Models\Rehearsal;
use App\Models\User;
use App\Notifications\PlatformReminderNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Rappels applicatifs transversaux. Chaque envoi est journalisé par une
 * empreinte stable afin que les exécutions quotidiennes restent idempotentes.
 */
final class PlatformReminderDispatcher
{
    /** @return array{candidates:int,sent:int,skipped:int,failed:int,emailed:int} */
    public function dispatchAll(bool $dryRun = false): array
    {
        $result = ['candidates' => 0, 'sent' => 0, 'skipped' => 0, 'failed' => 0, 'emailed' => 0];
        $users = User::query()->with('member')->get();
        $members = $users->filter(fn (User $user) => $user->member?->status === MemberStatus::Actif)->values();

        $this->dispatchCalendar($members, $dryRun, $result);
        $this->dispatchImminentCalendar($members, $dryRun, $result);
        $this->dispatchPersonalObligations($dryRun, $result);
        $this->dispatchOperationalDeadlines($users, $dryRun, $result);

        return $result;
    }

    private function dispatchCalendar(Collection $members, bool $dryRun, array &$result): void
    {
        foreach ($this->leadDays() as $days) {
            // A hosted scheduler can start a few minutes late. Send the most
            // recent day-J slot once instead of silently losing the reminder.
            if ($days === 0 && ! $this->hasReachedDailyReminderSlot()) {
                continue;
            }
            $date = today()->addDays($days);

            // Le rappel de répétition configuré (J-2 par défaut) conserve ses canaux
            // e-mail/SMS. Les rappels complémentaires J-7 et jour J passent ici.
            if ($days !== max(0, (int) config('chorale.reminders.days_before', 2))) {
                Rehearsal::query()->whereDate('date', $date)->whereIn('status', ['planifiee', 'reportee'])
                    ->each(function (Rehearsal $event) use ($members, $days, $dryRun, &$result) {
                        $this->sendTo($members, [
                            'key' => $this->calendarKey("rehearsal:{$event->id}:{$event->date->toDateString()}:d{$days}", $days),
                            'kind' => 'rehearsal', 'subject' => $event, 'date' => $event->date,
                            'title' => $days === 0 ? 'Répétition aujourd’hui' : 'Répétition à venir',
                            'message' => $this->whenMessage('la répétition', $event->date, $days, $event->starts_at, $event->venue),
                            'url' => route('personal-notebook.show', absolute: false), 'icon' => 'music',
                        ], $dryRun, $result);
                    });
            }

            Performance::query()->whereDate('scheduled_at', $date)->whereIn('status', ['planifiee', 'reportee'])
                ->each(function (Performance $event) use ($members, $days, $dryRun, &$result) {
                    $this->sendTo($members, [
                        'key' => $this->calendarKey("performance:{$event->id}:{$event->scheduled_at->toDateString()}:d{$days}", $days),
                        'kind' => 'performance', 'subject' => $event, 'date' => $event->scheduled_at,
                        'title' => $days === 0 ? 'Événement aujourd’hui' : 'Événement à venir',
                        'message' => $this->whenMessage($event->title, $event->scheduled_at, $days, $event->scheduled_at->format('H:i'), $event->venue),
                        'url' => route('personal-notebook.show', absolute: false), 'icon' => 'sparkles',
                    ], $dryRun, $result);
                });

            Activity::query()->whereDate('starts_at', $date)->whereIn('status', ['planifiee', 'reportee'])
                ->with('participantRecords.member.user.member')->each(function (Activity $event) use ($members, $days, $dryRun, &$result) {
                    $participants = $event->participantRecords->isEmpty()
                        ? $members
                        : $event->participantRecords->map(fn ($record) => $record->member?->user)->filter()->unique('id')->values();
                    $this->sendTo($participants, [
                        'key' => $this->calendarKey("activity:{$event->id}:{$event->starts_at->toDateString()}:d{$days}", $days),
                        'kind' => 'activity', 'subject' => $event, 'date' => $event->starts_at,
                        'title' => $days === 0 ? 'Activité aujourd’hui' : 'Activité à venir',
                        'message' => $this->whenMessage($event->title, $event->starts_at, $days, $event->starts_at->format('H:i'), $event->venue),
                        'url' => route('personal-notebook.show', absolute: false), 'icon' => 'calendar',
                    ], $dryRun, $result);
                });
        }
    }

    /** Reminders at 60, 45, 30 and 15 minutes before a scheduled event. */
    private function dispatchImminentCalendar(Collection $members, bool $dryRun, array &$result): void
    {
        $slot = now()->copy()->startOfHour()->addMinutes(intdiv(now()->minute, 15) * 15);

        $send = function (Collection $recipients, string $kind, object $event, $startsAt, string $title, ?string $venue, string $icon) use ($dryRun, &$result, $slot): void {
            $minutes = (int) ceil(now()->diffInMinutes($startsAt, false));
            if ($minutes < 1 || $minutes > 60) {
                return;
            }
            $this->sendTo($recipients, [
                'key' => "urgent:{$kind}:{$event->id}:".$slot->format('YmdHi'),
                'kind' => $kind, 'subject' => $event, 'date' => $startsAt,
                'title' => 'Rappel imminent',
                'message' => $title.' commence dans '.$minutes.' minute'.($minutes > 1 ? 's' : '').($venue ? ' — '.$venue : '').'.',
                'url' => route('personal-notebook.show', absolute: false), 'icon' => $icon,
            ], $dryRun, $result);
        };

        Rehearsal::query()->whereDate('date', today())->whereIn('status', ['planifiee', 'reportee'])->get()
            ->each(function (Rehearsal $event) use ($members, $send): void {
                $send($members, 'rehearsal', $event, $event->date->copy()->setTimeFromTimeString($event->starts_at ?: '00:00'), 'La répétition', $event->venue, 'music');
            });
        Performance::query()->whereDate('scheduled_at', today())->whereIn('status', ['planifiee', 'reportee'])->get()
            ->each(fn (Performance $event) => $send($members, 'performance', $event, $event->scheduled_at, $event->title, $event->venue, 'sparkles'));
        Activity::query()->whereDate('starts_at', today())->whereIn('status', ['planifiee', 'reportee'])->with('participantRecords.member.user.member')->get()
            ->each(function (Activity $event) use ($members, $send): void {
                $recipients = $event->participantRecords->isEmpty() ? $members : $event->participantRecords->map(fn ($record) => $record->member?->user)->filter()->unique('id')->values();
                $send($recipients, 'activity', $event, $event->starts_at, $event->title, $event->venue, 'calendar');
            });
    }

    private function dispatchPersonalObligations(bool $dryRun, array &$result): void
    {
        // One weekly message per member, whatever the number of unpaid entries.
        Contribution::query()->with(['member.user.member', 'activity:id,title'])
            ->whereIn('status', ['due', 'partiel', 'retard'])->whereColumn('paid_amount', '<', 'due_amount')
            ->accrued()->sinceCounterReset()->orderBy('id')->get()->groupBy('member_id')
            ->each(function (Collection $items, int $memberId) use ($dryRun, &$result) {
                $user = $items->first()->member?->user;
                if (! $user) {
                    return;
                }
                $total = number_format($items->sum(fn (Contribution $item) => $item->balance()), 0, ',', ' ').' FCFA.';
                $this->sendTo(collect([$user]), [
                    'key' => "contributions:member:{$memberId}:week:".today()->format('o-W'),
                    'kind' => 'contribution', 'subject' => $items->first(), 'date' => today(),
                    'title' => $items->count() > 1 ? 'Cotisations à régulariser' : 'Cotisation à régulariser',
                    'message' => $items->count() > 1
                        ? 'vos '.$items->count().' cotisations en attente présentent un reste de '.$total
                        : 'votre cotisation « '.$items->first()->periodLabel().' » présente un reste de '.$total,
                    'url' => route('personal-notebook.show', absolute: false), 'icon' => 'banknotes',
                ], $dryRun, $result);
            });

        AttendanceIncident::query()->with('member.user.member')->where('status', AttendanceIncident::PENDING)
            ->each(function (AttendanceIncident $item) use ($dryRun, &$result) {
                if (! $item->member?->user) {
                    return;
                }
                $detail = $item->incident_type === 'late' ? 'un retard de '.$item->minutes_late.' minutes' : 'une absence';
                $this->sendTo(collect([$item->member->user]), [
                    'key' => "attendance-incident:{$item->id}:pending",
                    'kind' => 'attendance', 'subject' => $item, 'date' => $item->occurred_on,
                    'title' => 'Suivi de votre assiduité',
                    'message' => $detail.' a été enregistré pour « '.$item->event_label.' » le '.$item->occurred_on->format('d/m/Y').'.',
                    'url' => route('personal-notebook.show', absolute: false), 'icon' => 'clock',
                ], $dryRun, $result);
            });
    }

    private function dispatchOperationalDeadlines(Collection $users, bool $dryRun, array &$result): void
    {
        foreach ($this->leadDays() as $days) {
            $date = today()->addDays($days);
            InstrumentMaintenance::query()->with('instrument')->whereHas('instrument')->whereDate('scheduled_for', $date)->where('status', 'planifiee')
                ->each(function (InstrumentMaintenance $item) use ($users, $days, $date, $dryRun, &$result) {
                    $this->sendTo($this->moduleUsers($users, UserRole::MODULE_INSTRUMENTS), [
                        'key' => $this->calendarKey("maintenance:{$item->id}:{$date->toDateString()}:d{$days}", $days),
                        'kind' => 'maintenance', 'subject' => $item, 'date' => $date,
                        'title' => 'Maintenance d’instrument',
                        'message' => $this->whenMessage('la maintenance de '.$item->instrument->name, $date, $days),
                        'url' => route('instruments.maintenances', absolute: false), 'icon' => 'wrench',
                    ], $dryRun, $result);
                });

            InstrumentMovement::query()->with('instrument', 'responsible.user.member')->whereHas('instrument')
                ->whereIn('type', ['pret', 'sortie'])->whereNull('actual_return_on')->whereDate('expected_return_on', $date)
                ->each(function (InstrumentMovement $item) use ($users, $days, $date, $dryRun, &$result) {
                    $recipients = collect([$item->responsible?->user])->filter();
                    if ($recipients->isEmpty()) {
                        $recipients = $this->moduleUsers($users, UserRole::MODULE_INSTRUMENTS);
                    }
                    $this->sendTo($recipients, [
                        'key' => $this->calendarKey("instrument-return:{$item->id}:{$date->toDateString()}:d{$days}", $days),
                        'kind' => 'instrument-return', 'subject' => $item, 'date' => $date,
                        'title' => 'Retour d’instrument',
                        'message' => $this->whenMessage('le retour de '.$item->instrument->name, $date, $days),
                        'url' => route('personal-notebook.show', absolute: false), 'icon' => 'cube',
                    ], $dryRun, $result);
                });
        }

        Correspondence::query()->with('assignedMember.user.member')->open()->whereNotNull('assigned_to')
            ->each(function (Correspondence $item) use ($dryRun, &$result) {
                if (! $item->assignedMember?->user) {
                    return;
                }
                $this->sendTo(collect([$item->assignedMember->user]), [
                    'key' => "correspondence:{$item->id}:assigned:{$item->assigned_to}",
                    'kind' => 'correspondence', 'subject' => $item, 'date' => $item->correspondence_date,
                    'title' => 'Courrier à traiter',
                    'message' => ($item->isConfidential() ? 'un courrier confidentiel (réf. '.$item->reference.')' : 'le courrier « '.$item->subject.' »').' vous a été confié et reste à traiter.',
                    'url' => route('correspondences.index', absolute: false), 'icon' => 'mail',
                ], $dryRun, $result);
            });
    }

    private function sendTo(Collection $users, array $item, bool $dryRun, array &$result): void
    {
        foreach ($users->filter()->filter(fn (User $user) => $this->reachable($user))->unique('id') as $user) {
            $result['candidates']++;
            $fingerprint = hash('sha256', $item['key']);
            if ($dryRun) {
                $result['skipped']++;

                continue;
            }

            $dispatch = $this->reserveDispatch($user, $fingerprint, $item);
            if (! $dispatch) {
                $result['skipped']++;

                continue;
            }

            try {
                $notification = new PlatformReminderNotification(
                    $item['title'], $item['message'], $item['url'], $item['kind'], $fingerprint, $item['icon'],
                );
                $notification->dispatchId = $dispatch->id;
                $mailRequired = config('mail.delivery_enabled') && $user->notificationEmail();
                if ($dispatch->notified_at) {
                    // The application copy succeeded previously; retry only the missing mail.
                    Notification::sendNow($user, $notification, ['mail']);
                } else {
                    $user->notify($notification);
                }
                $dispatch->update(['notified_at' => $dispatch->fresh()->notified_at ?? now(), 'error' => null,
                    'mail_status' => $mailRequired ? 'accepted' : ($user->notificationEmail() ? 'pending' : 'no_address'),
                    'mail_notified_at' => $mailRequired ? now() : null]);
                if ($mailRequired) {
                    $result['emailed']++;
                }
                $result['sent']++;
            } catch (Throwable $exception) {
                $dispatch->refresh();
                $dispatch->update(['error' => mb_substr($exception->getMessage(), 0, 2000),
                    'mail_status' => $dispatch->notified_at
                        ? ($exception instanceof MailDeliveryRejected ? 'failed' : 'uncertain')
                        : 'pending']);
                report($exception);
                $result['failed']++;
            }
        }
    }

    /** A suspended or removed member can no longer sign in: no reminder either. */
    private function reachable(User $user): bool
    {
        return $user->member_id === null || $user->member?->status === MemberStatus::Actif;
    }

    private function reserveDispatch(User $user, string $fingerprint, array $item): ?NotificationDispatch
    {
        $seed = NotificationDispatch::query()->firstOrCreate(
            ['user_id' => $user->id, 'fingerprint' => $fingerprint],
            ['kind' => $item['kind'], 'subject_type' => $item['subject']::class, 'subject_id' => $item['subject']->getKey(), 'scheduled_for' => $item['date']],
        );

        return DB::transaction(function () use ($seed, $user) {
            $dispatch = NotificationDispatch::query()->lockForUpdate()->findOrFail($seed->id);
            if ($dispatch->notified_at) {
                if (! config('mail.delivery_enabled') || ! $user->notificationEmail()
                    || in_array($dispatch->mail_status, ['accepted', 'legacy', 'sending', 'uncertain'], true)) {
                    return null;
                }
            } elseif ($dispatch->attempts > 0 && blank($dispatch->error)) {
                return null;
            }
            if ($dispatch->attempts >= 3) {
                return null;
            }
            $dispatch->update(['attempts' => $dispatch->attempts + 1, 'error' => null,
                'mail_status' => config('mail.delivery_enabled') && $user->notificationEmail() ? 'sending' : 'pending']);

            return $dispatch;
        }, 3);
    }

    private function leadDays(): array
    {
        $days = array_map('intval', (array) config('chorale.reminders.platform_days', [7, 2, 0]));

        return array_values(array_unique(array_filter($days, fn (int $day) => $day >= 0 && $day <= 30)));
    }

    /** Advance reminders stay idempotent; day-J reminders repeat once per planned slot. */
    private function calendarKey(string $key, int $days): string
    {
        if ($days !== 0) {
            return $key;
        }

        $hours = collect((array) config('chorale.reminders.day_of_reminder_hours', [8, 12, 17]))
            ->map(fn ($hour) => max(0, min(23, (int) $hour)))->unique()->sort()->values();
        $slot = $hours->filter(fn (int $hour) => $hour <= now()->hour)->last() ?? $hours->first() ?? now()->hour;

        return $key.':j'.today()->toDateString().":h{$slot}";
    }

    private function hasReachedDailyReminderSlot(): bool
    {
        $first = collect((array) config('chorale.reminders.day_of_reminder_hours', [8, 12, 17]))
            ->map(fn ($hour) => max(0, min(23, (int) $hour)))
            ->sort()
            ->first();

        return $first !== null && now()->hour >= $first;
    }

    private function moduleUsers(Collection $users, string $module): Collection
    {
        return $users->filter(fn (User $user) => $user->canAccessModule($module))->values();
    }

    private function whenMessage(string $label, mixed $date, int $days, ?string $time = null, ?string $venue = null): string
    {
        $when = $days === 0 ? 'a lieu aujourd’hui' : 'a lieu dans '.$days.' jour'.($days > 1 ? 's' : '').', le '.$date->translatedFormat('l j F');

        return $label.' '.$when.($time ? ' à '.$time : '').($venue ? ' — '.$venue : '').'.';
    }
}
