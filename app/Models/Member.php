<?php

namespace App\Models;

use App\Enums\MemberStatus;
use App\Enums\UserRole;
use App\Enums\Voice;
use App\Models\Concerns\HasPublicId;
use App\Tenancy\BelongsToTenant;
use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Member extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<MemberFactory> */
    use HasFactory, SoftDeletes;

    use HasPublicId;

    protected $fillable = [
        'choir_id',
        'first_name',
        'last_name',
        'sex',
        'birth_date',
        'voice',
        'part',
        'email',
        'notify_email',
        'phone',
        'notify_sms',
        'address',
        'profession',
        'commission',
        'joined_on',
        'left_on',
        'status',
        'notes',
        'photo_path',
    ];

    protected static function booted(): void
    {
        // The leaving date stops new contributions; coming back starts them again.
        static::updating(function (self $member): void {
            if (! $member->isDirty('status') || $member->isDirty('left_on')) {
                return;
            }
            if ($member->status === MemberStatus::Inactif) {
                $member->left_on ??= today();
            } elseif ($member->status === MemberStatus::Actif) {
                $member->left_on = null;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'joined_on' => 'date',
            'left_on' => 'date',
            'notify_email' => 'boolean',
            'notify_sms' => 'boolean',
            'voice' => Voice::class,
            'status' => MemberStatus::class,
        ];
    }

    public function choir(): BelongsTo
    {
        return $this->belongsTo(Choir::class);
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function onboardingFollowup(): HasOne
    {
        return $this->hasOne(MemberOnboardingFollowup::class);
    }

    public function invitation(): HasOne
    {
        return $this->hasOne(MemberInvitation::class);
    }

    public function rehearsalAttendances(): HasMany
    {
        return $this->hasMany(RehearsalAttendance::class);
    }

    public function activityParticipants(): HasMany
    {
        return $this->hasMany(ActivityParticipant::class);
    }

    public function commissions(): BelongsToMany
    {
        return $this->belongsToMany(ChoirCommission::class, 'choir_commission_member');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(Contribution::class);
    }

    public function donations(): HasMany
    {
        return $this->hasMany(Donation::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class);
    }

    public function attendanceIncidents(): HasMany
    {
        return $this->hasMany(AttendanceIncident::class);
    }

    /**
     * Le choriste peut-il recevoir un rappel par e-mail ?
     */
    public function canReceiveEmail(): bool
    {
        return filter_var(trim((string) $this->email), FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Le choriste peut-il recevoir un rappel par SMS ?
     *
     * Le canal SMS doit en plus être activé au niveau de l'application.
     */
    public function canReceiveSms(): bool
    {
        return $this->notify_sms
            && filled($this->phone)
            && config('chorale.reminders.sms_enabled');
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function getInitialsAttribute(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }

    /**
     * Le choriste dispose-t-il d'un compte d'accès à l'application ?
     */
    public function hasAccount(): bool
    {
        return $this->user !== null;
    }

    /**
     * Rôle applicatif du choriste, s'il dispose d'un compte.
     */
    public function accessRole(): ?UserRole
    {
        return $this->user?->role;
    }

    /**
     * Scope : choristes actifs.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', MemberStatus::Actif->value);
    }

    /**
     * Scope : recherche plein texte simple.
     */
    public function scopeActivityEligible(Builder $query): Builder
    {
        return $query->whereIn('status', [MemberStatus::Actif->value, MemberStatus::Externe->value]);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $words = preg_split('/\\s+/u', trim($term)) ?: [];
        // "Sophie Mensah" works even when first and last names are stored
        // in separate fields. Each word can match any indexed field.
        foreach (array_slice($words, 0, 5) as $word) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $word).'%';
            $query->where(function (Builder $q) use ($like): void {
                $q->whereLike('first_name', $like)
                    ->orWhereLike('last_name', $like)
                    ->orWhereLike('email', $like)
                    ->orWhereLike('phone', $like);
            });
        }

        return $query;
    }
}
