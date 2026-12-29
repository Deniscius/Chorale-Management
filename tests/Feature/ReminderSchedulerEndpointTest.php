<?php

namespace Tests\Feature;

use App\Services\GitHubActionsTokenVerifier;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use Tests\TestCase;

class ReminderSchedulerEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_scheduler_rejects_missing_or_invalid_credentials(): void
    {
        $this->mock(GitHubActionsTokenVerifier::class)->shouldReceive('verify')->once()->with('wrong-token')->andReturnFalse();

        $this->postJson(route('internal.reminders.run'))->assertUnauthorized();
        $this->withToken('wrong-token')->postJson(route('internal.reminders.run'))->assertUnauthorized();
    }

    public function test_authenticated_scheduler_can_run_a_safe_simulation(): void
    {
        $this->mock(GitHubActionsTokenVerifier::class)->shouldReceive('verify')->once()->with('valid-oidc-token')->andReturnTrue();
        $this->mock(Kernel::class, function (MockInterface $mock): void {
            $mock->shouldReceive('call')->once()->with('chorale:send-reminders', ['--dry-run' => true, '--inline' => true])->andReturn(0);
        });

        $this->withToken('valid-oidc-token')
            ->postJson(route('internal.reminders.run', ['dry_run' => 1]))
            ->assertOk()
            ->assertJson(['ok' => true, 'mode' => 'simulation'])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_authenticated_daily_run_syncs_contributions_before_reminders(): void
    {
        config(['tenancy.chariow.api_key' => null]);
        $this->mock(GitHubActionsTokenVerifier::class)->shouldReceive('verify')->once()->with('valid-oidc-token')->andReturnTrue();
        $this->mock(Kernel::class, function (MockInterface $mock): void {
            $mock->shouldReceive('call')->once()->with('chorale:sync-contributions')->ordered()->andReturn(0);
            $mock->shouldReceive('call')->once()->with('chorale:sync-rehearsals')->ordered()->andReturn(0);
            $mock->shouldReceive('call')->once()->with('chorale:send-reminders', ['--inline' => true])->ordered()->andReturn(0);
        });

        $this->withToken('valid-oidc-token')->postJson(route('internal.reminders.run'))
            ->assertOk()->assertJson([
                'ok' => true,
                'mode' => 'delivery',
                'contributions_synced' => true,
                'rehearsals_synced' => true,
            ]);
    }

    public function test_configured_subscriptions_are_refreshed_before_other_tasks(): void
    {
        $this->runWithSubscriptionExit(0)->assertOk()->assertJson(['ok' => true, 'subscriptions_synced' => true]);
    }

    public function test_a_subscription_provider_failure_does_not_block_reminders(): void
    {
        $this->runWithSubscriptionExit(1)->assertOk()->assertJson(['ok' => true, 'subscriptions_synced' => false]);
    }

    public function test_simulation_never_contacts_the_subscription_provider(): void
    {
        config(['tenancy.chariow.api_key' => 'test-key', 'tenancy.chariow.product_id' => 'test-product']);
        $this->mock(GitHubActionsTokenVerifier::class)->shouldReceive('verify')->once()->andReturnTrue();
        $this->mock(Kernel::class, function (MockInterface $mock): void {
            $mock->shouldReceive('call')->once()->with('chorale:send-reminders', ['--dry-run' => true, '--inline' => true])->andReturn(0);
        });

        $this->withToken('valid-oidc-token')->postJson(route('internal.reminders.run', ['dry_run' => 1]))
            ->assertOk()->assertJson(['subscriptions_synced' => null]);
    }

    private function runWithSubscriptionExit(int $exit): TestResponse
    {
        config(['tenancy.chariow.api_key' => 'test-key', 'tenancy.chariow.product_id' => 'test-product']);
        $this->mock(GitHubActionsTokenVerifier::class)->shouldReceive('verify')->once()->andReturnTrue();
        $this->mock(Kernel::class, function (MockInterface $mock) use ($exit): void {
            $mock->shouldReceive('call')->once()->with('chorale:sync-subscriptions', ['--limit' => 25])->ordered()->andReturn($exit);
            $mock->shouldReceive('call')->once()->with('chorale:sync-contributions')->ordered()->andReturn(0);
            $mock->shouldReceive('call')->once()->with('chorale:sync-rehearsals')->ordered()->andReturn(0);
            $mock->shouldReceive('call')->once()->with('chorale:send-reminders', ['--inline' => true])->ordered()->andReturn(0);
        });

        return $this->withToken('valid-oidc-token')->postJson(route('internal.reminders.run'));
    }
}
