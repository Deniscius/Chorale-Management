<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\ChoirCommission;
use App\Models\User;

final class CommissionReportAccess
{
    public function allows(User $user, ChoirCommission $commission): bool
    {
        return (int) $commission->tenant_id === (int) $user->tenant_id
            && $commission->status === 'active'
            && (in_array($user->role, [UserRole::Admin, UserRole::Directeur], true)
                || (int) $commission->leader_id === (int) $user->id
                || (int) $commission->associate_id === (int) $user->id);
    }

    public function authorize(User $user, ChoirCommission $commission): void
    {
        abort_unless((int) $commission->tenant_id === (int) $user->tenant_id, 404);
        abort_unless($this->allows($user, $commission), 403);
    }
}
