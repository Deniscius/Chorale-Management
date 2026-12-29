<?php

namespace App\Models;

use App\Enums\ContributionStatus;
use App\Enums\ContributionFrequency;
use Illuminate\Database\Eloquent\Builder;
use App\Services\FinancialCatalog;
use App\Support\Months;
use App\Tenancy\BelongsToTenant;
use Carbon\CarbonImmutable;
use Database\Factories\ContributionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contribution extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ContributionFactory> */
    use HasFactory;

    protected $fillable = [
        'type_code',
        'member_id',
        'activity_id',
        'choir_id',
        'year',
        'month',
        'period_starts_on',
        'due_on',
        'exemption_id',
        'due_amount',
        'paid_amount',
        'paid_on',
        'status',
        'notes',
    ];

    public function typeLabel(): string
    {
        return app(FinancialCatalog::class)->label($this->type_code);
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'period_starts_on' => 'date',
            'due_on' => 'date',
            'due_amount' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'paid_on' => 'date',
            'status' => ContributionStatus::class,
        ];
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function choir(): BelongsTo
    {
        return $this->belongsTo(Choir::class);
    }

    public function activity(): BelongsTo
    {
        return $this->belongsTo(Activity::class);
    }

    public function exemption(): BelongsTo
    {
        return $this->belongsTo(ContributionExemption::class);
    }

    protected static function booted(): void
    {
        // Every entry belongs to a month: without it, the entry would vanish from
        // the screens filtered by management year.
        static::saving(function (self $contribution): void {
            if ($contribution->period_starts_on === null && $contribution->year && $contribution->month >= 1 && $contribution->month <= 12) {
                $contribution->period_starts_on = CarbonImmutable::create($contribution->year, $contribution->month, 1)->toDateString();
            }
        });
    }

    /** Ignore les dettes antérieures au dernier « nouveau départ » du choriste. */
    public function scopeSinceCounterReset(Builder $query): Builder
    {
        return $query->whereNotExists(function ($reset): void {
            $reset->selectRaw('1')->from('contribution_counter_resets AS reset')
                ->whereColumn('reset.tenant_id', 'contributions.tenant_id')
                ->whereColumn('reset.member_id', 'contributions.member_id')
                ->where(fn ($type) => $type->whereNull('reset.type_code')
                    ->orWhereColumn('reset.type_code', 'contributions.type_code'))
                ->whereColumn('reset.starts_on', '>', 'contributions.period_starts_on');
        });
    }

    /** Échéances comptabilisables : le mois courant mensuel reste exclu. */
    public function scopeAccrued(Builder $query): Builder
    {
        return $query->where(function (Builder $q): void {
            $q->whereNotIn('contributions.type_code', FinancialType::query()
                    ->select('code')->where('kind', 'contribution')
                    ->where('frequency_months', ContributionFrequency::Mensuelle->value))
                ->orWhere('contributions.year', '<', today()->year)
                ->orWhere(fn (Builder $currentYear) => $currentYear->where('contributions.year', today()->year)
                    ->where('contributions.month', '<', today()->month));
        });
    }

    public function isPaid(): bool
    {
        return $this->status === ContributionStatus::Payee;
    }

    public function balance(): float
    {
        return (float) $this->due_amount - (float) $this->paid_amount;
    }

    public function monthLabel(): string
    {
        return Months::label($this->month);
    }

    /** Human-readable origin for monthly and activity participation contributions. */
    public function periodLabel(): string
    {
        return $this->activity?->title ?? $this->monthLabel().' '.$this->year;
    }
}
