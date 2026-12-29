<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Entries without a period were invisible as soon as a management year was selected. */
    public function up(): void
    {
        DB::table('contributions')->whereNull('period_starts_on')->whereBetween('month', [1, 12])
            ->select('year', 'month')->distinct()->get()
            ->each(fn ($period) => DB::table('contributions')->whereNull('period_starts_on')
                ->where('year', $period->year)->where('month', $period->month)
                ->update(['period_starts_on' => sprintf('%04d-%02d-01', $period->year, $period->month)]));
    }

    public function down(): void
    {
        // The calculated month is valid data: nothing to undo.
    }
};
