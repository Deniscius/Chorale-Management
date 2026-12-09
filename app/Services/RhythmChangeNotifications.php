<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Mail\MailDeliveryRejected;
use App\Mail\TenantAnnouncement;
use App\Models\Choir;
use App\Models\Member;
use App\Models\RehearsalRhythm;
use App\Models\RhythmChangeNotice;
use App\Models\Tenant;
use App\Notifications\Channels\WebPushChannel;
use App\Notifications\RhythmChangeNotification;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

final class RhythmChangeNotifications
{
    /** Record the immutable message and its recipients in the schedule transaction. */
    public function record(?array $previous, ?RehearsalRhythm $rhythm, ?string $effectiveOn = null): int
    {
        $before = $previous ? $this->snapshot($previous) : null;
        $after = $rhythm ? $this->snapshot($rhythm->getAttributes()) : null;
        if ($before === $after || (! $this->relevant($before) && ! $this->relevant($after))) {
            return 0;
        }
        if ($before && $after && $before['choir_id'] !== $after['choir_id']) {
            return $this->record($previous, null, max(today()->toDateString(), $after['effective_from'])) + $this->record(null, $rhythm);
        }
        $effectiveOn ??= $this->relevant($after) ? max(today()->toDateString(), $after['effective_from']) : today()->toDateString();
        $summary = 'À partir du '.date('d/m/Y', strtotime($effectiveOn)).' : '
            .($this->relevant($after) ? $this->shortSlot($after).'.' : 'ce créneau de répétition est arrêté.');
        $tenantId = app(TenantContext::class)->requireId();
        $choir = Choir::findOrFail(($after ?? $before)['choir_id']);
        $tenant = Tenant::findOrFail($tenantId);
        $payload = [
            'title' => 'Changement du rythme des répétitions',
            'message' => $summary."\n".'Le planning des répétitions de « '.$choir->name.' » a changé.'."\n"
                .'Ancien créneau : '.$this->describe($before)."\n"
                .'Nouveau créneau : '.$this->describe($after)."\n"
                ."\nLes autres créneaux restent inchangés. Consultez votre carnet pour les dates et les éventuelles exceptions.",
            'summary' => $summary,
            'before' => $before, 'after' => $after, 'tenant_name' => $tenant->name,
            'email_url' => route('tenant.entry', ['slug' => $tenant->slug]),
        ];
        $changeId = (string) Str::uuid();
        $count = 0;
        Member::query()->where('choir_id', $choir->id)->where('status', MemberStatus::Actif->value)
            ->select('id')->each(function (Member $member) use ($changeId, $payload, $choir, &$count): void {
                RhythmChangeNotice::create(['choir_id' => $choir->id, 'member_id' => $member->id,
                    'change_id' => $changeId, 'notification_id' => (string) Str::uuid(), 'payload' => $payload]);
                $count++;
            });
        if ($count) {
            DB::afterCommit(function () use ($tenantId, $changeId): void {
                try {
                    app(TenantContext::class)->run($tenantId, fn () => $this->deliverPending($changeId));
                } catch (Throwable $exception) {
                    // The schedule is already committed; the outbox remains recoverable.
                    report($exception);
                }
            });
        }

        return $count;
    }

    /** Safe to call repeatedly from the hosted reminder scheduler. */
    public function deliverPending(?string $changeId = null): int
    {
        if (TenantContext::isolated() && ! Tenant::find(app(TenantContext::class)->requireId())?->hasAccess()) {
            return 0;
        }
        $ids = RhythmChangeNotice::query()->when($changeId, fn ($q) => $q->where('change_id', $changeId))
            ->where('attempts', '<', 3)->where(fn ($q) => $q
            ->whereIn('application_status', ['pending', 'failed'])->orWhereIn('email_status', ['pending', 'failed']))
            ->orderBy('id')->limit(50)->pluck('id');
        foreach ($ids as $id) {
            $this->deliver((int) $id);
        }

        return $ids->count();
    }

    private function deliver(int $id): void
    {
        try {
            $reservation = DB::transaction(function () use ($id): ?array {
                $notice = RhythmChangeNotice::query()->lockForUpdate()->findOrFail($id);
                $appPending = in_array($notice->application_status, ['pending', 'failed'], true);
                $mailPending = in_array($notice->email_status, ['pending', 'failed'], true);
                if ($notice->attempts >= 3 || (! $appPending && ! $mailPending)) {
                    return null;
                }
                $member = Member::query()->whereKey($notice->member_id)->where('choir_id', $notice->choir_id)
                    ->where('status', MemberStatus::Actif->value)->with('user')->first();
                if (! $member) {
                    $notice->update(['application_status' => 'skipped', 'email_status' => 'skipped']);

                    return null;
                }
                $notice->attempts++;
                $user = $member->user;
                $push = false;
                $notification = new RhythmChangeNotification($notice->payload, $notice->change_id);
                if ($appPending) {
                    if ($user) {
                        $copy = $user->notifications()->firstOrCreate(['id' => $notice->notification_id],
                            ['type' => RhythmChangeNotification::class, 'data' => $notification->toDatabase($user)]);
                        $push = $copy->wasRecentlyCreated;
                        $notice->application_status = 'sent';
                        $notice->application_sent_at = now();
                    } else {
                        $notice->application_status = 'no_account';
                    }
                }
                $email = $user?->notificationEmail() ?? ($member->canReceiveEmail() ? trim($member->email) : null);
                $sendMail = false;
                if ($mailPending) {
                    $notice->email_status = ! config('mail.delivery_enabled') ? 'disabled' : ($email ? 'sending' : 'no_address');
                    $sendMail = $notice->email_status === 'sending';
                }
                $notice->last_error = null;
                $notice->save();

                return [$notice, $user, $notification, $push, $sendMail, $email];
            }, 3);
            if (! $reservation) {
                return;
            }
            [$notice, $user, $notification, $push, $sendMail, $email] = $reservation;
            if ($push) {
                try {
                    Notification::sendNow($user, $notification, [WebPushChannel::class]);
                } catch (Throwable $exception) {
                    report($exception);
                }
            }
            if ($sendMail) {
                try {
                    Mail::to($email)->send(new TenantAnnouncement($notice->payload['title'], $notice->payload['message'],
                        $notice->payload['tenant_name'], $notice->payload['email_url'], 'Consulter le planning'));
                    $notice->update(['email_status' => 'accepted', 'email_sent_at' => now()]);
                } catch (Throwable $exception) {
                    // An ambiguous transport result must never be retried automatically.
                    $notice->update(['email_status' => $exception instanceof MailDeliveryRejected ? 'failed' : 'uncertain',
                        'last_error' => $exception instanceof MailDeliveryRejected ? 'Envoi e-mail refusé.' : 'Résultat de l’envoi e-mail à vérifier.']);
                    report($exception);
                }
            }
        } catch (Throwable $exception) {
            // A reservation failure leaves a pending row for the next scheduled run.
            report($exception);
        }
    }

    private function snapshot(array $data): array
    {
        return ['choir_id' => (int) $data['choir_id'], 'weekday' => (int) $data['weekday'],
            'starts_at' => substr($data['starts_at'], 0, 5), 'ends_at' => empty($data['ends_at']) ? null : substr($data['ends_at'], 0, 5),
            'venue' => trim($data['venue'] ?? ''), 'effective_from' => substr((string) $data['effective_from'], 0, 10),
            'effective_until' => empty($data['effective_until']) ? null : substr((string) $data['effective_until'], 0, 10),
            'is_active' => (bool) $data['is_active']];
    }

    private function relevant(?array $data): bool
    {
        return $data && $data['is_active'] && (! $data['effective_until'] || $data['effective_until'] >= today()->toDateString());
    }

    private function describe(?array $data): string
    {
        if (! $this->relevant($data)) {
            return 'aucun créneau actif.';
        }

        return $this->shortSlot($data)
            .($data['venue'] ? ', '.$data['venue'] : '')
            .($data['effective_until'] ? ', jusqu’au '.date('d/m/Y', strtotime($data['effective_until'])) : '').'.';
    }

    private function shortSlot(array $data): string
    {
        $days = [1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi', 7 => 'dimanche'];

        return $days[$data['weekday']].' à '.$data['starts_at'].($data['ends_at'] ? ' – '.$data['ends_at'] : '');
    }
}
