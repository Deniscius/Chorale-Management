<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Services\RehearsalRhythmSynchronizer;
use App\Tenancy\TenantContext;
use Illuminate\Console\Command;

final class RepairRehearsalOrphans extends Command
{
    protected $signature = 'chorale:repair-rehearsal-orphans {--tenant= : Espace ciblé obligatoire} {--choir= : Chorale ciblée obligatoire} {--dry-run : Afficher les corrections sans les appliquer}';

    protected $description = 'Rattache ou annule les anciennes séances automatiques sans rythme, sans supprimer leur historique';

    public function handle(RehearsalRhythmSynchronizer $synchronizer, TenantContext $context): int
    {
        $tenantId = filter_var($this->option('tenant'), FILTER_VALIDATE_INT);
        $choirId = filter_var($this->option('choir'), FILTER_VALIDATE_INT);
        if (! $tenantId || $tenantId < 1 || ! $choirId || $choirId < 1) {
            $this->error('Indiquez un espace et une chorale valides avec --tenant et --choir.');

            return self::INVALID;
        }
        $tenant = Tenant::query()->findOrFail($tenantId);
        if (! $tenant->hasAccess()) {
            $this->error('Cet espace n’a pas d’accès actif.');

            return self::FAILURE;
        }
        $result = $context->run($tenantId, fn () => $synchronizer->reconcileOrphans($choirId, (bool) $this->option('dry-run')));
        $this->info(($this->option('dry-run') ? 'Simulation : ' : '').json_encode($result, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
