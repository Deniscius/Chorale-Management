<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\ReminderChannel;
use App\Enums\ReminderKind;
use App\Enums\ReminderStatus;
use App\Models\Member;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\Reminder;
use App\Tenancy\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Tells the members who were already reminded of a rehearsal that it is
 * cancelled, or that it takes place after all. Everybody else is left alone.
 */
final class RehearsalChangeAnnouncer
{
    /** Called while the rehearsal is being saved: its original values are what members were told. */
    public function statusChanged(Rehearsal $rehearsal): void
    {
        $before = $rehearsal->getOriginal('status');
        $after = $rehearsal->status;
        if ($before === $after || ! config('chorale.reminders.enabled')) {
            return;
        }
        if ($after === EventStatus::Annulee) {
            $this->announce($rehearsal, ReminderKind::Annulation, $rehearsal->getOriginal('date'), $rehearsal->getOriginal('starts_at'));
        } elseif ($before === EventStatus::Annulee && in_array($after, [EventStatus::Planifiee, EventStatus::Reportee], true)) {
            $this->announce($rehearsal, ReminderKind::Maintien, $rehearsal->date, $rehearsal->starts_at);
        }
    }

    public function wasAnnounced(Rehearsal $rehearsal): bool
    {
        return $this->lastMessages($rehearsal)->isNotEmpty();
    }

    private function announce(Rehearsal $rehearsal, ReminderKind $kind, CarbonInterface $date, ?string $startsAt): void
    {
        $startsAt = $startsAt ? substr($startsAt, 0, 5) : null;
        $start = $startsAt ? $date->copy()->setTimeFromTimeString($startsAt) : $date->copy()->endOfDay();
        if ($start->isPast()) {
            return;
        }
        $told = $this->lastMessages($rehearsal)->filter(fn (array $last) => $kind === ReminderKind::Annulation
            ? ($last['expected'] !== null && $last['expected'] >= $last['cancelled'])
            : ($last['cancelled'] !== null && $last['cancelled'] >= $last['expected']));
        if ($told->isEmpty()) {
            return;
        }

        $slot = $date->translatedFormat('l j F').($startsAt ? ' à '.$startsAt : '');
        $subject = $kind === ReminderKind::Annulation ? 'Répétition annulée : '.$slot : 'Répétition maintenue : '.$slot;
        $body = $kind === ReminderKind::Annulation
            ? 'La répétition du '.$slot.' est annulée. Ne vous déplacez pas.'
            : 'La répétition annoncée comme annulée aura bien lieu le '.$slot.($rehearsal->venue ? ', '.$rehearsal->venue : '').'.';
        $members = Member::with('user')->findMany($told->pluck('member_id')->unique())->keyBy('id');
        $entries = [];
        foreach ($told as $last) {
            $recipient = $members->has($last['member_id'])
                ? app(ReminderDispatcher::class)->recipient($members[$last['member_id']], $last['channel']) : null;
            if ($recipient === null) {
                continue;
            }
            // Written with the status change; an interrupted delivery stays visible in the journal.
            $entry = Reminder::updateOrCreate(
                ['rehearsal_id' => $rehearsal->id, 'member_id' => $last['member_id'], 'channel' => $last['channel']->value, 'kind' => $kind->value],
                ['recipient' => $recipient, 'subject' => $subject,
                    'body' => $last['channel'] === ReminderChannel::Sms ? Str::limit($body, 157) : $body,
                    'status' => ReminderStatus::EnAttente, 'error' => null, 'sent_at' => null, 'attempts' => 0,
                    'lease_token' => (string) Str::uuid(), 'reserved_at' => now(), 'sending_at' => null],
            );
            $entries[] = $entry->id;
        }
        $tenantId = $rehearsal->tenant_id;
        DB::afterCommit(function () use ($entries, $tenantId): void {
            try {
                app(TenantContext::class)->run($tenantId, fn () => app(ReminderDispatcher::class)->send($entries));
            } catch (Throwable $exception) {
                // The rehearsal is already saved: a delivery problem must not undo it.
                report($exception);
            }
        });
    }

    /**
     * For each member and channel, when they last heard that the rehearsal
     * takes place and when they last heard that it is cancelled.
     */
    private function lastMessages(Rehearsal $rehearsal): Collection
    {
        $told = collect();
        $note = function (int $memberId, ReminderChannel $channel, string $what, string $at) use ($told): void {
            $key = $memberId.':'.$channel->value;
            $row = $told->get($key, ['member_id' => $memberId, 'channel' => $channel, 'expected' => null, 'cancelled' => null]);
            $row[$what] = max($row[$what], $at);
            $told->put($key, $row);
        };
        // An uncertain delivery may have reached the member.
        Reminder::query()->where('rehearsal_id', $rehearsal->id)->whereNotNull('member_id')
            ->whereIn('status', [ReminderStatus::Envoye->value, ReminderStatus::Incertain->value])->get()
            ->each(fn (Reminder $entry) => $note($entry->member_id, $entry->channel,
                $entry->kind === ReminderKind::Annulation ? 'cancelled' : 'expected', ($entry->sent_at ?? $entry->updated_at)->toDateTimeString()));
        // Same-day and one-week reminders are kept in their own journal.
        NotificationDispatch::query()->with('user')->where('kind', 'rehearsal')
            ->where('subject_type', $rehearsal->getMorphClass())->where('subject_id', $rehearsal->id)
            ->where(fn ($q) => $q->whereNotNull('notified_at')->orWhereNotNull('mail_notified_at'))->get()
            ->each(function (NotificationDispatch $sent) use ($note): void {
                if (! $sent->user?->member_id) {
                    return;
                }
                if ($sent->notified_at) {
                    $note($sent->user->member_id, ReminderChannel::Application, 'expected', $sent->notified_at->toDateTimeString());
                }
                if ($sent->mail_notified_at) {
                    $note($sent->user->member_id, ReminderChannel::Mail, 'expected', $sent->mail_notified_at->toDateTimeString());
                }
            });

        return $told;
    }
}
