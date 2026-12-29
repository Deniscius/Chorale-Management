<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\UserRole;
use App\Models\Member;
use App\Models\MemberJoinRequest;
use App\Models\Rehearsal;
use App\Models\User;
use Illuminate\Support\Collection;

/** What concerns the signed-in person today. Never shared through the dashboard cache. */
final class HomeFeed
{
    /**
     * Work waiting for this person, limited to what they may actually handle.
     *
     * @return Collection<int, array{label: string, url: string}>
     */
    public function tasks(User $user, int $openMail): Collection
    {
        $tasks = collect();
        if ($user->can('manage-attendance')) {
            $sheets = Rehearsal::query()->whereNull('attendance_finalized_at')
                ->whereNotIn('status', ['annulee', 'reportee'])
                ->whereBetween('date', [now()->subDays(30)->toDateString(), now()->subDay()->toDateString()])->count();
            if ($sheets) {
                $tasks->push(['label' => $sheets === 1 ? '1 fiche de présence à terminer' : $sheets.' fiches de présence à terminer', 'url' => route('attendance.sheet')]);
            }
        }
        if ($user->can('manage-users')) {
            $requests = MemberJoinRequest::query()->where('status', MemberJoinRequest::STATUS_PENDING)->count();
            if ($requests) {
                $tasks->push(['label' => $requests === 1 ? '1 personne souhaite rejoindre la chorale' : $requests.' personnes souhaitent rejoindre la chorale', 'url' => route('members.onboarding')]);
            }
        }
        if ($openMail && $user->can('manage-module', UserRole::MODULE_COURRIERS)) {
            $tasks->push(['label' => $openMail === 1 ? '1 courrier à traiter' : $openMail.' courriers à traiter', 'url' => route('correspondences.index', ['vue' => 'ouverts'])]);
        }

        return $tasks;
    }

    /**
     * Birthdays of the coming week, without the age. Birth dates stay limited
     * to the roles that may already open a chorister's file.
     *
     * @return Collection<int, Member>
     */
    public function birthdays(User $user): Collection
    {
        if (! in_array($user->role, [UserRole::Admin, UserRole::Directeur, UserRole::Secretaire, UserRole::Tresorier], true)) {
            return collect();
        }
        $days = collect(range(0, 6))->mapWithKeys(fn (int $day) => [now()->addDays($day)->format('m-d') => $day]);

        return Member::query()->where('status', MemberStatus::Actif->value)->whereNotNull('birth_date')
            ->get(['id', 'tenant_id', 'first_name', 'last_name', 'voice', 'birth_date', 'photo_path'])
            ->filter(fn (Member $member) => $days->has($member->birth_date->format('m-d')))
            ->sortBy(fn (Member $member) => $days[$member->birth_date->format('m-d')])->take(5)->values();
    }
}
