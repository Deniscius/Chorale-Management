<?php

namespace App\Services;

use App\Enums\ActivityStatus;
use App\Enums\ContributionStatus;
use App\Models\Activity;
use App\Models\Contribution;
use App\Models\FinancialType;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Creates one traceable participation contribution per activity and chorister. */
final class ActivityParticipationFee
{
    /**
     * @param iterable<int> $memberIds
     */
    public function createFor(Activity $activity, iterable $memberIds): int
    {
        if (! $this->applies($activity)) {
            return 0;
        }

        $type = $this->typeFor($activity);
        $startsAt = CarbonImmutable::instance($activity->starts_at);
        $dueOn = $this->dueOn($activity);
        $members = Member::query()->active()->whereIn('id', collect($memberIds)->map(fn ($id) => (int) $id)->unique()->all())->get();
        $created = 0;

        foreach ($members as $member) {
            $contribution = Contribution::firstOrCreate(
                ['activity_id' => $activity->id, 'member_id' => $member->id],
                [
                    'type_code' => $type->code,
                    'choir_id' => $member->choir_id,
                    'year' => $startsAt->year,
                    'month' => $startsAt->month,
                    'period_starts_on' => $startsAt->toDateString(),
                    'due_on' => $dueOn->toDateString(),
                    'due_amount' => $activity->participation_fee_amount,
                    'paid_amount' => 0,
                    'status' => $dueOn->lt(today()) ? ContributionStatus::Retard : ContributionStatus::Due,
                    'notes' => 'Participation à l’activité « '.$activity->title.' ».',
                ],
            );
            $created += $contribution->wasRecentlyCreated ? 1 : 0;
        }

        return $created;
    }

    /** Apply a newly configured fee to participants already registered. */
    public function syncExisting(Activity $activity): int
    {
        return $this->createFor($activity, $activity->participants()->pluck('members.id'));
    }

    /**
     * Align unpaid fees with the activity after a change: withdrawn participant,
     * cancelled activity, fee switched off, new amount or new due date.
     * Payments, exemptions and amounts adjusted by the treasurer are never touched.
     */
    public function reconcile(Activity $activity, float|string|null $previousAmount = null): void
    {
        $participants = $activity->participants()->pluck('members.id')->map(fn ($id) => (int) $id)->all();
        $applies = $this->applies($activity);
        $unpaid = Contribution::query()->where('activity_id', $activity->id)->where('paid_amount', '<=', 0)
            ->whereNull('exemption_id')->where('status', '!=', ContributionStatus::Exoneree->value)
            ->whereDoesntHave('receipts')->lockForUpdate()->get();

        foreach ($unpaid as $entry) {
            if (! $applies || ! in_array((int) $entry->member_id, $participants, true)) {
                $entry->delete();

                continue;
            }
            $dueOn = $this->dueOn($activity);
            $entry->fill(['due_on' => $dueOn->toDateString(), 'status' => $dueOn->lt(today()) ? ContributionStatus::Retard : ContributionStatus::Due]);
            if ($previousAmount !== null && (float) $entry->due_amount === (float) $previousAmount) {
                $entry->due_amount = $activity->participation_fee_amount;
            }
            $entry->save();
        }
        if ($applies) {
            $this->createFor($activity, $participants);
        }
    }

    private function applies(Activity $activity): bool
    {
        return $activity->participation_fee_enabled && (float) $activity->participation_fee_amount > 0
            && $activity->status !== ActivityStatus::Annulee;
    }

    private function dueOn(Activity $activity): CarbonImmutable
    {
        return CarbonImmutable::instance($activity->participation_fee_due_on ?? $activity->starts_at)->startOfDay();
    }

    private function typeFor(Activity $activity): FinancialType
    {
        $code = 'participation-activite-'.$activity->id;

        $type = FinancialType::query()->where('code', $code)->first();
        if ($type) {
            return $type;
        }

        // Two activities may share a title; accounting labels must stay distinct.
        $label = Str::limit('Participation — '.$activity->title, 77);
        if (FinancialType::query()->where('kind', 'contribution')->where('label_key', mb_strtolower(Str::squish($label)))->exists()) {
            $suffix = ' (n° '.$activity->id.')';
            $label = Str::limit('Participation — '.$activity->title, 77 - mb_strlen($suffix)).$suffix;
        }

        $type = new FinancialType;
        $type->forceFill([
            'code' => $code,
            'kind' => 'contribution',
            // FinancialType labels are intentionally capped at 80 characters.
            // The full activity name remains available through activity_id.
            'label' => $label,
            'default_amount' => $activity->participation_fee_amount,
            'frequency_months' => 0,
            'starts_on' => null,
            'due_day' => null,
            'is_active' => true,
        ]);
        $type->save();

        return $type;
    }
}
