<?php

namespace Database\Seeders;

use App\Models\Tenant;
use App\Tenancy\TenantContext;

class DatabaseSeeder extends DemoSeeder
{
    public function run(): void
    {
        $this->assertDemoEnvironment();
        if (app()->isProduction()) {
            throw new \LogicException('Les jeux de démonstration sont interdits en production.');
        }
        // Demonstration data belongs to the initial space created by the migrations.
        $tenant = app(TenantContext::class)->id() ?? 1;
        Tenant::whereKey($tenant)->update(['is_free' => true]);
        app(TenantContext::class)->run($tenant, fn () => $this->call([
            AdminUserSeeder::class,
            ChoirSeeder::class,
            LiturgicalSeeder::class,
            InstrumentsSeeder::class,
            CorrespondenceSeeder::class,
            ActivitySeeder::class,
            AccountingSeeder::class,
        ]));
    }
}
