<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class RehearsalRhythm extends Model
{
    use BelongsToTenant;

    protected $fillable = ['choir_id', 'weekday', 'starts_at', 'ends_at', 'venue', 'effective_from', 'effective_until', 'is_active'];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'effective_from' => 'date',
            'effective_until' => 'date',
            'is_active' => 'boolean',
        ];
    }

    /** Next real appointment, including future start dates and expired periods. */
    public function nextOccurrence(?CarbonImmutable $at = null): ?CarbonImmutable
    {
        if (! $this->is_active) {
            return null;
        }

        $at ??= CarbonImmutable::now();
        $day = $at->startOfDay()->max(CarbonImmutable::instance($this->effective_from)->startOfDay());
        $day = $day->addDays(($this->weekday - $day->dayOfWeekIso + 7) % 7);
        $next = $day->setTimeFromTimeString($this->starts_at);
        if ($next->lt($at)) {
            $next = $next->addWeek();
        }

        return $this->effective_until && $next->startOfDay()->gt($this->effective_until)
            ? null
            : $next;
    }

    public function choir(): BelongsTo
    {
        return $this->belongsTo(Choir::class);
    }

    public function rehearsals(): HasMany
    {
        return $this->hasMany(Rehearsal::class, 'rehearsal_rhythm_id');
    }
}
