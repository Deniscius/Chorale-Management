<?php

namespace App\Http\Controllers;

use App\Models\ChoirCommission;
use App\Services\ActivityReview;
use App\Services\ChoraleIdentity;
use App\Services\CommissionReportAccess;
use App\Services\Letterhead;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Official evidence document scoped to one commission and its delegated officers. */
final class CommissionReportController
{
    public function __invoke(Request $request, ChoirCommission $commission, Letterhead $letterhead, ChoraleIdentity $identity)
    {
        app(CommissionReportAccess::class)->authorize($request->user(), $commission);
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $latest = ! isset($data['from']) && ! isset($data['to']) ? $commission->reportDrafts()->latest('updated_at')->latest('id')->first() : null;
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : ($latest ? CarbonImmutable::parse($latest->period_start)->startOfDay() : CarbonImmutable::today()->startOfYear());
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to'])->endOfDay() : ($latest ? CarbonImmutable::parse($latest->period_end)->endOfDay() : CarbonImmutable::today()->endOfDay());
        $reportDraft = $commission->reportDrafts()->whereDate('period_start', $from->toDateString())->whereDate('period_end', $to->toDateString())->first();
        abort_if($to->lt($from), 422, 'La fin de période doit suivre son début.');
        $commission->load(['leader:id,name', 'associate:id,name',
            'members' => fn ($query) => $query->orderBy('last_name')->orderBy('first_name')]);
        $activities = $commission->activities()->where('status', 'terminee')->where('starts_at', '<=', now())
            ->whereBetween('starts_at', [$from, $to])->withCount('participants')
            ->withSum(['transactions as accounted_receipts' => fn ($query) => $query->validated()->where('type', 'recette')], 'amount')
            ->withSum(['transactions as accounted_expenses' => fn ($query) => $query->validated()->where('type', 'depense')], 'amount')
            ->orderBy('starts_at')->orderBy('id')->get();
        $summary = ['budget' => 0, 'expenses' => 0, 'receipts' => 0, 'accounted_receipts' => 0, 'accounted_expenses' => 0];
        foreach ($activities as $activity) {
            $summary['budget'] += ActivityReview::cents($activity->budget_allocated);
            $summary['expenses'] += ActivityReview::cents($activity->budget_spent);
            $summary['receipts'] += ActivityReview::receipts($activity);
            $summary['accounted_receipts'] += ActivityReview::cents($activity->accounted_receipts ?? '0');
            $summary['accounted_expenses'] += ActivityReview::cents($activity->accounted_expenses ?? '0');
        }

        return response()->view('documents.commission-report', [
            ...$letterhead->viewData(), ...compact('identity', 'commission', 'activities', 'summary', 'from', 'to', 'reportDraft'),
        ], 200, ['Cache-Control' => 'private, no-store',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', 'rapport-commission-'.$commission->id.'-'.$from->format('Y-m-d').'-'.$to->format('Y-m-d').'.html'),
            'X-Content-Type-Options' => 'nosniff']);
    }
}
