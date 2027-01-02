<?php

namespace App\Http\Controllers;

use App\Services\GitHubActionsTokenVerifier;
use App\Services\SubscriptionAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class RunReminderSchedulerController extends Controller
{
    public function __invoke(Request $request, Kernel $console, GitHubActionsTokenVerifier $oidc): JsonResponse
    {
        $provided = $request->bearerToken();
        abort_unless(is_string($provided) && $oidc->verify($provided), 401, 'Authentification requise.');

        $dryRun = $request->boolean('dry_run');
        // Renewals come first: the next steps skip spaces whose access has expired.
        $subscriptionsSynced = $dryRun ? null : $this->syncSubscriptions($console);
        $syncExit = $dryRun ? 0 : $console->call('chorale:sync-contributions');
        $rehearsalSyncExit = $dryRun ? 0 : $console->call('chorale:sync-rehearsals');
        $reminderExit = $console->call('chorale:send-reminders', $dryRun ? ['--dry-run' => true, '--inline' => true] : ['--inline' => true]);
        if (! $dryRun) {
            // The hosted service has no permanent scheduler: apply the 90-day retention here too.
            DB::table('platform_usage_daily')->where('day', '<', today()->subDays(90)->toDateString())->delete();
        }
        $exit = max($syncExit, $rehearsalSyncExit, $reminderExit);

        return response()->json([
            'ok' => $exit === 0,
            'mode' => $dryRun ? 'simulation' : 'delivery',
            'subscriptions_synced' => $subscriptionsSynced,
            'contributions_synced' => ! $dryRun && $syncExit === 0,
            'rehearsals_synced' => ! $dryRun && $rehearsalSyncExit === 0,
            'ran_at' => now()->toIso8601String(),
        ], $exit === 0 ? 200 : 500)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Null when no payment provider is configured. A provider outage is reported without failing
     * the request, otherwise the caller would retry and hold back the reminders.
     */
    private function syncSubscriptions(Kernel $console): ?bool
    {
        if (! SubscriptionAccess::syncable()) {
            return null;
        }
        // Bounded batch: the caller waits for this response. Oldest checks go first.
        $synced = $console->call('chorale:sync-subscriptions', ['--limit' => 25]) === 0;
        if (! $synced) {
            Log::warning('Synchronisation des abonnements incomplète.');
        }

        return $synced;
    }
}
