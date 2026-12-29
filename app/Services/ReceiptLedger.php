<?php

namespace App\Services;

use App\Enums\ContributionFrequency;
use App\Enums\ContributionStatus;
use App\Enums\DonationType;
use App\Enums\DonorType;
use App\Enums\TransactionStatus;
use App\Models\Contribution;
use App\Models\Donation;
use App\Models\FinancialType;
use App\Models\Member;
use App\Models\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Receipt creation is explicit in user actions; historical records are never backfilled automatically. */
final class ReceiptLedger
{
    public function saveDonation(?Donation $donation, array $data): Donation
    {
        return DB::transaction(function () use ($donation, $data): Donation {
            $donation = $donation?->exists ? Donation::query()->lockForUpdate()->findOrFail($donation->id) : new Donation;
            $currentCode = $donation->type_code ?? $donation->donation_type?->value;
            $type = app(FinancialCatalog::class)->forWrite('donation', $data['type_code'] ?? $data['donation_type'] ?? $currentCode ?? 'autre', $currentCode);
            $data['type_code'] = $type->code;
            $data['donation_type'] = $type->base_type;
            if ($donation->exists && ! $donation->transaction_id && $donation->donation_type !== DonationType::DonMateriel) {
                throw ValidationException::withMessages(['amount' => 'Ce don historique doit être rapproché par le trésorier avant modification.']);
            }
            $entry = $donation->transaction_id ? Transaction::query()->lockForUpdate()->findOrFail($donation->transaction_id) : null;
            if ($entry) {
                $this->assertDraft($entry);
            }
            $donation->fill($data);
            if ($donation->donor_type === DonorType::Anonyme) {
                $donation->donor_name = null;
                $donation->member_id = null;
            }
            $donation->choir_id = $donation->member_id ? Member::findOrFail($donation->member_id)->choir_id : $donation->choir_id;
            if ($donation->donation_type === DonationType::DonMateriel) {
                if ($entry) {
                    $donation->transaction_id = null;
                    $donation->save();
                    $entry->delete();
                } else {
                    $donation->save();
                }

                return $donation;
            }
            $entry ??= new Transaction;
            $entry->fill([
                'type' => 'recette', 'transaction_date' => $donation->donated_on,
                'description' => $type->label.' : '.($donation->donor_name ?: 'Anonyme'),
                'amount' => $donation->amount, 'member_id' => $donation->member_id,
                'choir_id' => $donation->choir_id, 'category' => app(FinancialCatalog::class)->section('donation'),
                'payment_method' => $data['payment_method'] ?? $entry->payment_method?->value ?? 'especes', 'status' => 'brouillon',
            ]);
            if (! $entry->exists) {
                $entry->created_by = auth()->id();
            }
            $entry->save();
            $donation->transaction_id = $entry->id;
            $donation->save();

            return $donation;
        }, 3);
    }

    public function saveContribution(?Contribution $contribution, array $data): Contribution
    {
        return DB::transaction(function () use ($contribution, $data): Contribution {
            $contribution = $contribution?->exists ? Contribution::query()->lockForUpdate()->findOrFail($contribution->id) : new Contribution;
            if ($contribution->exists && $contribution->status === ContributionStatus::Exoneree) {
                throw ValidationException::withMessages(['status' => 'Échéance exonérée : la décision doit être révisée dans une procédure administrative dédiée.']);
            }
            $type = app(FinancialCatalog::class)->forWrite('contribution', $data['type_code'] ?? $contribution->type_code ?? 'mensuelle', $contribution->exists ? $contribution->type_code : null);
            $data['type_code'] = $type->code;
            $data = [...$data, ...$this->period($contribution, $type, $data)];
            $entries = $contribution->exists ? $contribution->receipts()->lockForUpdate()->get() : collect();
            $validated = $entries->filter(fn (Transaction $entry) => $entry->isLocked())->sum(fn ($entry) => $this->cents($entry->amount));
            $previousPaidOn = $contribution->paid_on;
            $contribution->fill($data);
            if ($previousPaidOn && $contribution->paid_on?->isSameDay($previousPaidOn)) {
                $contribution->paid_on = $contribution->getRawOriginal('paid_on');
            }
            $paid = $this->cents($contribution->paid_amount ?? 0);
            $due = $this->cents($contribution->due_amount);
            if ($paid < 0 || $paid > $due || $paid < $validated) {
                throw ValidationException::withMessages(['paid_amount' => 'Le montant encaissé doit rester entre le total déjà validé et le montant dû.']);
            }
            if ($validated > 0 && $contribution->isDirty(['member_id', 'activity_id', 'year', 'month', 'due_amount', 'type_code'])) {
                throw ValidationException::withMessages(['member_id' => 'Une cotisation avec un règlement validé conserve son choriste, sa période et son montant dû.']);
            }
            // Never infer a second receipt for a historical payment without an accounting link.
            if ($contribution->exists && $entries->isEmpty() && $this->cents($contribution->getRawOriginal('paid_amount') ?? 0) > 0) {
                if ($contribution->isDirty(['member_id', 'activity_id', 'year', 'month', 'due_amount', 'paid_amount', 'paid_on'])
                    || ($contribution->isDirty('type_code') && ! ($contribution->getRawOriginal('type_code') === null && $contribution->type_code === 'mensuelle'))) {
                    throw ValidationException::withMessages(['paid_amount' => 'Ce règlement historique doit être rapproché par le trésorier avant modification des montants ou de la période. Les notes restent modifiables.']);
                }
                $contribution->status = $contribution->getRawOriginal('status');
                $contribution->save();

                return $contribution;
            }
            $contribution->status = $paid > 0 ? ($paid >= $due ? ContributionStatus::Payee : ContributionStatus::Partiel)
                : ($contribution->status === ContributionStatus::Retard ? ContributionStatus::Retard : ContributionStatus::Due);
            if ($validated > 0 && $paid === $validated) {
                $contribution->paid_on = $previousPaidOn;
            }
            $contribution->paid_on = $paid > 0 ? ($contribution->paid_on ?? today()) : null;
            $contribution->choir_id = Member::findOrFail($contribution->member_id)->choir_id;
            $contribution->save();
            $pending = $entries->where('status', TransactionStatus::Brouillon)->first();
            $remaining = $paid - $validated;
            if ($remaining > 0) {
                $pending ??= new Transaction;
                $pending->fill([
                    'contribution_id' => $contribution->id, 'activity_id' => $contribution->activity_id, 'type' => 'recette',
                    'transaction_date' => $data['paid_on'] ?? ($pending->exists ? $pending->transaction_date : ($validated > 0 ? today() : $contribution->paid_on)),
                    'description' => $type->label.' '.$contribution->month.'/'.$contribution->year,
                    'amount' => number_format($remaining / 100, 2, '.', ''), 'member_id' => $contribution->member_id,
                    'choir_id' => $contribution->choir_id, 'category' => app(FinancialCatalog::class)->section('contribution'),
                    'payment_method' => $data['payment_method'] ?? $pending->payment_method?->value ?? 'especes', 'status' => 'brouillon',
                ]);
                if (! $pending->exists) {
                    $pending->created_by = auth()->id();
                }
                $pending->save();
            } elseif ($pending) {
                $pending->delete();
            }

            return $contribution;
        }, 3);
    }

    /** The month chosen in the form decides the period and the due date, on creation and on correction. */
    private function period(Contribution $contribution, FinancialType $type, array $data): array
    {
        $year = (int) ($data['year'] ?? $contribution->year);
        $month = (int) ($data['month'] ?? $contribution->month);
        $moved = $contribution->exists && $contribution->activity_id === null
            && ($year !== $contribution->year || $month !== $contribution->month || $type->code !== $contribution->type_code);
        if ((! $moved && $contribution->exists) || $year < 1 || $month < 1 || $month > 12) {
            return [];
        }
        $period = CarbonImmutable::create($year, $month, 1);
        $frequency = (int) $type->frequency_months;
        // Same rule as the schedule: a month becomes payable once it is over.
        $dueOn = match (true) {
            $frequency <= 0 => null,
            $frequency === ContributionFrequency::Mensuelle->value => $period->endOfMonth()->startOfDay(),
            default => $period->day(min((int) ($type->due_day ?: 1), $period->daysInMonth)),
        };
        $values = ['period_starts_on' => $period->toDateString(), 'due_on' => $dueOn?->toDateString()];
        if ($dueOn && (float) ($data['paid_amount'] ?? $contribution->paid_amount) <= 0) {
            $values['status'] = $dueOn->lt(CarbonImmutable::today()) ? ContributionStatus::Retard : ContributionStatus::Due;
        }

        return $values;
    }

    public function deleteDonation(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $donation = Donation::query()->lockForUpdate()->findOrFail($id);
            $entry = $donation->transaction_id ? Transaction::query()->lockForUpdate()->findOrFail($donation->transaction_id) : null;
            if ($entry) {
                $this->assertDraft($entry);
            }
            $donation->delete();
            $entry?->delete();
        });
    }

    public function deleteContribution(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $contribution = Contribution::query()->lockForUpdate()->findOrFail($id);
            $entries = $contribution->receipts()->lockForUpdate()->get();
            foreach ($entries as $entry) {
                $this->assertDraft($entry);
            }
            foreach ($entries as $entry) {
                $entry->delete();
            }
            $contribution->delete();
        });
    }

    private function assertDraft(Transaction $entry): void
    {
        if ($entry->status !== TransactionStatus::Brouillon) {
            throw ValidationException::withMessages(['amount' => 'Cette recette a déjà été traitée. Le trésorier doit enregistrer une écriture de régularisation.']);
        }
    }

    private function cents(string|int|float $amount): int
    {
        return (int) round((float) $amount * 100);
    }
}
