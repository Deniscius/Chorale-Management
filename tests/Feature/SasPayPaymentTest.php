<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SasPayCheckout;
use App\Services\SubscriptionAccess;
use App\Services\TenantRegistration;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SasPayPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SESSION = 'c9a17e2c-4b1a-4f0e-9c3d-2a1b3c4d5e6f';

    private const TRANSACTION = '9c3f2a10-4b7e-4f1a-9d2e-9b6a7c1e4a02';

    private const PAGE = 'https://pay.saspay.me/checkout/synthetic==';

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true, 'tenancy.saspay.api_key' => 'sk_never_real', 'tenancy.saspay.sandbox' => false]);
        $this->freezeSecond();
        Http::preventStrayRequests();
    }

    private function space(string $name = 'alpha'): array
    {
        $user = app(TenantRegistration::class)->create(['organization' => 'Chorale '.$name, 'name' => 'Responsable', 'username' => $name, 'email' => $name.'@example.test', 'password' => 'SecretChorale2026']);
        app(TenantContext::class)->run($user->tenant_id, fn () => $user->forceFill(['email_verified_at' => now()])->save());
        $tenant = Tenant::findOrFail($user->tenant_id);
        $tenant->forceFill(['trial_ends_at' => now()->subDay()])->save();

        return [$tenant, $user];
    }

    private function fake(array $session = [], array $transaction = [], array $created = [], int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        $wrap = fn (array $data) => Http::response(['success' => true, 'data' => $data, 'code' => 200], $status);
        Http::fake([
            'api.saspay.me/api/v1/checkout-sessions/*/status/' => $wrap($session + ['id' => self::SESSION, 'status' => 'PAID', 'transaction_id' => self::TRANSACTION]),
            'api.saspay.me/api/v1/payments/*/verify/' => $wrap($transaction + ['id' => self::TRANSACTION, 'status' => 'SUCCESS', 'requested_amount' => '2000.00', 'currency' => 'XOF', 'flow_direction' => 'INBOUND']),
            'api.saspay.me/api/v1/checkout-sessions/' => $wrap($created + ['id' => self::SESSION, 'checkout_url' => self::PAGE]),
        ]);
    }

    private function open(User $admin): void
    {
        $this->fake();
        $this->actingAs($admin)->post('/abonnement/payer')->assertRedirect(self::PAGE);
    }

    public function test_admin_is_sent_to_the_hosted_page_for_the_exact_monthly_price(): void
    {
        [$tenant, $admin] = $this->space();
        $this->actingAs($admin)->get('/abonnement')->assertOk()->assertSee('Payer un mois')->assertSee('aucun prélèvement automatique')->assertDontSee('Chariow');
        $this->open($admin);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.saspay.me/api/v1/checkout-sessions/' && $request['amount'] === '2000.00'
            && $request['currency'] === 'XOF' && $request['country'] === 'TG' && $request['return_url'] === route('billing.return') && $request->hasHeader('Authorization', 'Bearer sk_never_real'));
        $this->assertDatabaseHas('subscription_payments', ['tenant_id' => $tenant->id, 'session_id' => self::SESSION, 'status' => 'pending', 'amount' => 2000]);
        $this->assertNull($tenant->fresh()->paid_until);
    }

    public function test_a_confirmed_payment_opens_exactly_one_month_even_when_the_return_is_repeated(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $this->get('/abonnement/retour')->assertRedirect(route('billing.show'))->assertSessionHas('status');
        $until = $tenant->fresh()->paid_until;
        $this->assertTrue($until->equalTo(now()->addMonthNoOverflow()));
        $this->get('/abonnement/retour');
        $this->get('/abonnement/retour');
        $this->assertTrue($tenant->fresh()->paid_until->equalTo($until));
        $this->get('/abonnement')->assertOk()->assertSee('Mes paiements')->assertSee('Rien à payer pour le moment')->assertDontSee('Payer un mois');
        $this->get('/dashboard')->assertOk();
    }

    public function test_returning_without_a_verified_payment_never_opens_access(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $cases = [
            [['status' => 'PENDING', 'transaction_id' => null], []],
            [['status' => 'PENDING'], ['status' => 'PENDING']],
            [['status' => 'PENDING'], ['status' => 'FAILED']],
            [['id' => 'another-session'], []],
            [[], ['id' => '00000000-0000-4000-8000-000000000000']],
        ];
        foreach ($cases as [$session, $transaction]) {
            $this->fake($session, $transaction);
            $this->actingAs($admin)->get('/abonnement/retour?status=success')->assertRedirect(route('billing.show'));
            $this->assertNull($tenant->fresh()->paid_until);
            $this->assertDatabaseHas('subscription_payments', ['status' => 'pending']);
        }
        $this->get('/dashboard')->assertRedirect(route('billing.show'));
    }

    public function test_a_wrong_amount_currency_or_direction_is_kept_for_review(): void
    {
        foreach ([['requested_amount' => '20.00'], ['requested_amount' => 2000.5], ['currency' => 'XAF'], ['flow_direction' => 'OUTBOUND']] as $i => $wrong) {
            [$tenant, $admin] = $this->space('space'.$i);
            $this->open($admin);
            $this->fake([], $wrong);
            $this->actingAs($admin)->get('/abonnement/retour')->assertSessionHas('billing_error');
            $this->assertNull($tenant->fresh()->paid_until);
            $this->assertDatabaseHas('subscription_payments', ['tenant_id' => $tenant->id, 'status' => 'review']);
            DB::table('subscription_payments')->delete();
        }
    }

    public function test_a_transaction_already_used_cannot_open_another_choir(): void
    {
        [, $admin] = $this->space();
        $this->open($admin);
        $this->get('/abonnement/retour');
        [$other, $otherAdmin] = $this->space('beta');
        $second = 'aaaaaaaa-4b1a-4f0e-9c3d-2a1b3c4d5e6f';
        $this->fake(created: ['id' => $second]);
        $this->actingAs($otherAdmin)->post('/abonnement/payer')->assertRedirect(self::PAGE);
        $this->fake(['id' => $second]);
        $this->actingAs($otherAdmin)->get('/abonnement/retour')->assertSessionHas('billing_error');
        $this->assertNull($other->fresh()->paid_until);
    }

    public function test_paying_early_adds_the_month_after_the_days_already_granted(): void
    {
        [$tenant, $admin] = $this->space();
        $tenant->forceFill(['trial_ends_at' => now()->addDays(2)])->save();
        $this->open($admin);
        $this->get('/abonnement/retour');
        $first = now()->addDays(2)->addMonthNoOverflow();
        $this->assertTrue($tenant->fresh()->paid_until->equalTo($first));

        $this->travelTo($first->copy()->subDays(5));
        $this->get('/dashboard')->assertOk()->assertSee('Payer le mois suivant');
        $second = ['id' => 'aaaaaaaa-4b1a-4f0e-9c3d-2a1b3c4d5e6f', 'transaction_id' => 'bbbbbbbb-4b1a-4f0e-9c3d-2a1b3c4d5e6f'];
        $this->fake(created: $second);
        $this->post('/abonnement/payer')->assertRedirect(self::PAGE);
        $this->fake($second, ['id' => $second['transaction_id']]);
        $this->get('/abonnement/retour');
        $this->assertTrue($tenant->fresh()->paid_until->equalTo($first->copy()->addMonthNoOverflow()));
    }

    public function test_a_second_click_reuses_the_open_page_and_a_settled_payment_is_never_charged_again(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $this->fake(['status' => 'PENDING', 'transaction_id' => null]);
        $this->actingAs($admin)->post('/abonnement/payer')->assertRedirect(self::PAGE);
        $this->assertDatabaseCount('subscription_payments', 1);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');

        $this->fake();
        $this->post('/abonnement/payer')->assertRedirect(route('billing.show'))->assertSessionHas('status');
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
        $this->assertNotNull($tenant->fresh()->paid_until);
        $this->post('/abonnement/payer')->assertSessionHasErrors('payment');
    }

    public function test_an_outage_keeps_the_payment_blocks_a_second_one_and_the_task_settles_it_later(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $this->fake(status: 503);
        $this->actingAs($admin)->get('/abonnement/retour')->assertSessionHas('billing_error');
        $this->post('/abonnement/payer')->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('subscription_payments', 1);
        $this->assertDatabaseHas('subscription_payments', ['status' => 'pending', 'sync_status' => 'error']);

        $this->travel(20)->minutes();
        $this->fake();
        $this->artisan('chorale:sync-subscriptions')->assertSuccessful();
        $this->assertTrue($tenant->fresh()->hasAccess());
    }

    public function test_abandoned_and_unknown_payments_stop_blocking_the_choir(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $this->travel(5)->days();
        $this->fake(['status' => 'PENDING', 'transaction_id' => null]);
        $this->artisan('chorale:sync-subscriptions')->assertSuccessful();
        $this->assertDatabaseHas('subscription_payments', ['status' => 'expired']);

        DB::table('subscription_payments')->update(['status' => 'pending', 'expires_at' => now()->addHour()]);
        $this->fake(status: 404);
        $this->assertSame('review', app(SasPayCheckout::class)->confirmPending($tenant));
        $this->assertNull($tenant->fresh()->paid_until);
    }

    public function test_only_a_verified_admin_of_an_open_space_can_pay(): void
    {
        [$tenant, $admin] = $this->space();
        $this->fake();
        $member = app(TenantContext::class)->run($tenant->id, fn () => User::factory()->role(UserRole::Choriste)->create());
        $this->actingAs($member)->post('/abonnement/payer')->assertForbidden();
        $this->actingAs($member)->get('/abonnement/retour')->assertForbidden();
        foreach (['suspended_at' => now(), 'is_free' => true] as $field => $value) {
            $tenant->forceFill(['suspended_at' => null, 'is_free' => false, $field => $value])->save();
            $this->actingAs($admin)->post('/abonnement/payer')->assertSessionHasErrors('payment');
        }
        $this->get('/abonnement')->assertOk()->assertSee('Vous n’avez rien à payer')->assertDontSee('Payer un mois');
        $this->assertDatabaseCount('subscription_payments', 0);
        Http::assertNothingSent();
    }

    public function test_an_untrusted_payment_page_is_refused(): void
    {
        [, $admin] = $this->space();
        foreach (['http://pay.saspay.me/x', 'https://saspay.me.example.test/x', null] as $url) {
            $this->fake(created: ['checkout_url' => $url]);
            $this->actingAs($admin)->post('/abonnement/payer')->assertSessionHasErrors('payment');
        }
        $this->assertDatabaseCount('subscription_payments', 0);
    }

    public function test_sandbox_money_is_refused_in_production(): void
    {
        config(['tenancy.saspay.sandbox' => true]);
        $this->assertTrue(SasPayCheckout::ready());
        $original = app()->environment();
        app()->instance('env', 'production');
        try {
            $this->assertFalse(SasPayCheckout::ready());
        } finally {
            app()->instance('env', $original);
        }
    }

    public function test_a_chariow_expiry_never_removes_a_month_paid_with_saspay(): void
    {
        [$tenant, $admin] = $this->space();
        $this->open($admin);
        $this->get('/abonnement/retour');
        $until = $tenant->fresh()->paid_until;
        DB::table('tenant_licenses')->insert(['tenant_id' => $tenant->id, 'license_hash' => hash('sha256', 'fake'), 'provider_id' => 'license_old', 'expires_at' => now()->addYear(), 'status' => 'revoked', 'sync_status' => 'ok']);
        SubscriptionAccess::refresh($tenant);
        $this->assertTrue($tenant->fresh()->paid_until->equalTo($until));
    }
}
