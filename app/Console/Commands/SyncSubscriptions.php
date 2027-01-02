<?php

namespace App\Console\Commands;

use App\Services\ChariowLicense;
use App\Services\SasPayCheckout;
use App\Services\SubscriptionAccess;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class SyncSubscriptions extends Command
{
    protected $signature = 'chorale:sync-subscriptions {--limit=100 : Maximum de licences et de paiements à vérifier}';

    protected $description = 'Vérifier les licences Chariow et les paiements SasPay en attente sans déclencher de paiement';

    public function handle(ChariowLicense $licenses, SasPayCheckout $checkout): int
    {
        if (! SubscriptionAccess::syncable()) {
            $this->error('SasPay ou Chariow doit être configuré avant la synchronisation.');

            return self::FAILURE;
        }
        $limit = (string) $this->option('limit');
        if (! preg_match('/^\d{1,4}$/D', $limit) || (int) $limit < 1 || (int) $limit > 1000) {
            $this->error('La limite doit être comprise entre 1 et 1000.');

            return self::INVALID;
        }
        $failures = 0;
        if (SasPayCheckout::ready()) {
            $failures += $this->check('Paiements', DB::table('subscription_payments')->where('status', 'pending'), (int) $limit, fn (int $id) => $checkout->sync($id) !== 'error');
        }
        if (SubscriptionAccess::chariowReady()) {
            $failures += $this->check('Licences', DB::table('tenant_licenses'), (int) $limit, fn (int $id) => $licenses->sync($id));
        }

        return $failures ? self::FAILURE : self::SUCCESS;
    }

    /** Oldest checks first; an unavailable provider is left alone after three failures. */
    private function check(string $label, Builder $query, int $limit, Closure $sync): int
    {
        $ids = $query->where(fn ($q) => $q->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subMinutes(15)))
            ->orderByRaw('CASE WHEN last_checked_at IS NULL THEN 0 ELSE 1 END')->orderBy('last_checked_at')->orderBy('id')
            ->limit($limit)->pluck('id');
        $success = $failed = $consecutive = 0;
        foreach ($ids as $id) {
            if ($sync((int) $id)) {
                $success++;
                $consecutive = 0;
            } else {
                $failed++;
                if (++$consecutive >= 3) {
                    break;
                }
            }
        }
        $this->line($label.' : '.$success.' en ordre ; à vérifier : '.$failed.'. Aucun paiement déclenché.');

        return $failed;
    }
}
