<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Models\Contribution;
use App\Models\ContributionCounterReset;
use App\Models\ContributionExemption;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class MonthlyContributionArrears
{
    public function __construct(
        private readonly FinancialCatalog $catalog,
        private readonly ContributionSchedule $schedule,
    ) {}

    /**
     * Calcule la situation mensuelle sans créer d'écriture comptable.
     *
     * Un mois déjà enregistré conserve son montant dû historique. Un mois
     * absent utilise le montant mensuel actuellement configuré par la chorale.
     * Sans date d'adhésion, aucun mois manquant n'est inventé.
     *
     * @return array{from:?CarbonImmutable, through:CarbonImmutable, expected_months:int, recorded_months:int, missing_months:int, default_amount:float, outstanding:float, missing_amount:float}
     */
    public function for(Member $member): array
    {
        $today = CarbonImmutable::today();
        $through = $member->left_on && $member->left_on->lt($today)
            ? CarbonImmutable::instance($member->left_on)
            : $today;

        $type = $this->catalog->all()->firstWhere('code', 'mensuelle');
        $defaultAmount = (float) ($type?->default_amount ?? 0);
        $all = $member->contributions()->where('type_code', 'mensuelle')->accrued()->get();
        // Same members as the schedule: a suspended member without a leaving date owes no new month.
        $followed = $member->status === MemberStatus::Actif || $member->left_on !== null;
        $reset = ContributionCounterReset::query()->where('member_id', $member->id)
            ->where(fn ($query) => $query->whereNull('type_code')->orWhere('type_code', 'mensuelle'))
            ->max('starts_on');
        $current = fn (CarbonImmutable $period): bool => $reset === null || $period->gte(CarbonImmutable::parse($reset)->startOfDay());
        $periods = $type?->is_active && $followed
            ? $this->schedule->duePeriods($member, $type, $today)->filter(fn (array $item) => $current($item['period']))->values()
            : collect();
        $monthly = $all->filter(fn (Contribution $item) => $current(CarbonImmutable::create($item->year, $item->month, 1)))->values();

        $from = $periods->first()['period'] ?? null;

        if ($from === null || $from->gt($through)) {
            return $this->fromRecordedOnly($monthly, $through, $defaultAmount);
        }

        $byPeriod = $monthly->keyBy(fn ($item) => sprintf('%04d-%02d', $item->year, $item->month));
        $exemptions = ContributionExemption::query()->where('member_id', $member->id)->where('type_code', 'mensuelle')->get();
        $recorded = 0;
        $missing = 0;
        foreach ($periods as $period) {
            if ($byPeriod->has($period['period']->format('Y-m'))) {
                $recorded++;
            } elseif (! $exemptions->contains(fn (ContributionExemption $item) => $item->covers($period['period'])
                || ($item->clears_prior_arrears && $item->starts_on->gt($period['period'])))) {
                $missing++;
            }
        }

        return [
            'from' => $from,
            'through' => $through,
            'expected_months' => $periods->count(),
            'recorded_months' => $recorded,
            'missing_months' => $missing,
            'default_amount' => $defaultAmount,
            'missing_amount' => $missing * $defaultAmount,
            // Every recorded debt counts, even outside the membership dates.
            'outstanding' => $this->balance($monthly) + $missing * $defaultAmount,
        ];
    }

    /** @param Collection<int, Contribution> $monthly */
    private function fromRecordedOnly(Collection $monthly, CarbonImmutable $through, float $defaultAmount): array
    {
        return [
            'from' => null,
            'through' => $through,
            'expected_months' => $monthly->count(),
            'recorded_months' => $monthly->count(),
            'missing_months' => 0,
            'default_amount' => $defaultAmount,
            'missing_amount' => 0.0,
            'outstanding' => $this->balance($monthly),
        ];
    }

    /** @param Collection<int, Contribution> $entries */
    private function balance(Collection $entries): float
    {
        return (float) $entries->sum(fn (Contribution $item) => max(0, $item->balance()));
    }
}
