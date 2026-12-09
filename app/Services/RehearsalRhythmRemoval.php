<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\RehearsalRhythm;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RehearsalRhythmRemoval
{
    /**
     * Stop future automatic sessions before deleting the schedule.
     * Rehearsals and their history remain; their rhythm reference is cleared
     * by the foreign key's nullOnDelete rule.
     *
     * @return 'deleted'
     */
    public function remove(int $id): string
    {
        Gate::authorize('manage-module', UserRole::MODULE_LITURGIQUE);

        return DB::transaction(function () use ($id): string {
            $rhythm = RehearsalRhythm::query()->lockForUpdate()->findOrFail($id);

            $previous = $rhythm->getRawOriginal();
            $rhythm->update(['is_active' => false]);
            app(RehearsalRhythmSynchronizer::class)->synchronize($rhythm, $previous, true);
            $rhythm->delete();
            app(RhythmChangeNotifications::class)->record($previous, null);

            return 'deleted';
        }, 3);
    }
}
