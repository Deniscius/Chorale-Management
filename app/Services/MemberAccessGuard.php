<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\UserRole;
use App\Models\Member;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Suspending or removing a member also closes their account: a choir must always keep someone in charge. */
final class MemberAccessGuard
{
    public function assertMayClose(Member $member, string $field = 'operation'): void
    {
        $account = $member->user()->first();
        if (! $account) {
            return;
        }
        if ((int) $account->id === (int) auth()->id()) {
            throw ValidationException::withMessages([$field => 'Vous ne pouvez pas suspendre ou retirer votre propre accès.']);
        }
        if (in_array($account->role, [UserRole::Admin, UserRole::Directeur], true) && ! auth()->user()?->isAdmin()) {
            throw ValidationException::withMessages([$field => 'Seul un administrateur peut suspendre ou retirer un responsable de la chorale.']);
        }
        if ($account->role === UserRole::Admin && ! $this->anotherAdminCanSignIn($account)) {
            throw ValidationException::withMessages([$field => 'Conservez au moins un administrateur actif. Attribuez ce rôle à un autre compte avant de poursuivre.']);
        }
    }

    private function anotherAdminCanSignIn(User $account): bool
    {
        return User::query()->where('role', UserRole::Admin->value)->whereKeyNot($account->id)
            ->where(fn ($query) => $query->whereNull('member_id')
                ->orWhereHas('member', fn ($member) => $member->where('status', MemberStatus::Actif->value)))
            ->exists();
    }
}
