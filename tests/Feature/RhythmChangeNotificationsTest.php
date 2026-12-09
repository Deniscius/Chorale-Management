<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Rehearsals\Rhythms;
use App\Mail\MailDeliveryRejected;
use App\Mail\TenantAnnouncement;
use App\Models\Choir;
use App\Models\Member;
use App\Models\RehearsalRhythm;
use App\Models\RhythmChangeNotice;
use App\Models\User;
use App\Notifications\RhythmChangeNotification;
use App\Services\RhythmChangeNotifications;
use App\Services\TenantRegistration;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class RhythmChangeNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(9, 0));
        config(['mail.delivery_enabled' => true]);
        Mail::fake();
        Notification::fake();
    }

    private function rhythm(Choir $choir): RehearsalRhythm
    {
        return RehearsalRhythm::create(['choir_id' => $choir->id, 'weekday' => 6, 'starts_at' => '19:00',
            'ends_at' => '21:00', 'venue' => 'Salle A', 'effective_from' => '2026-12-01', 'is_active' => true]);
    }

    private function recipient(Choir $choir, string $email = 'contact@example.test'): array
    {
        $member = Member::factory()->active()->create(['choir_id' => $choir->id, 'email' => $email]);
        $user = User::factory()->create(['member_id' => $member->id, 'email' => 'account-'.$member->id.'@example.test']);

        return [$member, $user];
    }

    private function recordChange(RehearsalRhythm $rhythm): void
    {
        DB::transaction(function () use ($rhythm): void {
            $previous = $rhythm->getRawOriginal();
            $rhythm->update(['weekday' => 5]);
            app(RhythmChangeNotifications::class)->record($previous, $rhythm);
        });
    }

    public function test_future_replacement_notifies_only_active_members_of_the_affected_choir_including_without_accounts(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $choir = Choir::factory()->create(['slug' => 'affected']);
        $other = Choir::factory()->create(['slug' => 'unrelated']);
        [$member, $user] = $this->recipient($choir);
        Member::factory()->active()->create(['choir_id' => $choir->id, 'email' => 'no-account@example.test']);
        Member::factory()->inactive()->create(['choir_id' => $choir->id, 'email' => 'inactive@example.test']);
        [, $otherUser] = $this->recipient($other, 'other@example.test');
        $rhythm = $this->rhythm($choir);

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('weekday', '5')->set('effective_from', '2026-12-10')->call('save')->assertHasNoErrors();

        $this->assertSame(2, RhythmChangeNotice::count());
        $copy = $user->notifications()->sole();
        $this->assertStringContainsString('samedi', $copy->data['message']);
        $this->assertStringContainsString('vendredi', $copy->data['message']);
        $this->assertStringContainsString('19:00', $copy->data['message']);
        $this->assertStringContainsString('10/12/2026', $copy->data['message']);
        $this->assertSame('rhythm-change', $copy->data['kind']);
        $this->assertSame(0, $otherUser->notifications()->count());
        Notification::assertSentTo($user, RhythmChangeNotification::class);
        Notification::assertSentTo($user, RhythmChangeNotification::class, function ($notification) use ($user): bool {
            $body = $notification->toWebPush($user)['body'];

            return str_contains($body, 'vendredi') && str_contains($body, '10/12/2026') && ! str_contains($body, 'samedi');
        });
        Notification::assertNotSentTo($otherUser, RhythmChangeNotification::class);
        Mail::assertSent(TenantAnnouncement::class, fn ($mail) => $mail->hasTo('contact@example.test'));
        Mail::assertSent(TenantAnnouncement::class, fn ($mail) => $mail->hasTo('no-account@example.test'));
        Mail::assertSentCount(2);

        app(RhythmChangeNotifications::class)->deliverPending();
        $this->assertSame(1, $user->notifications()->count());
        Mail::assertSentCount(2);
    }

    public function test_saving_without_a_real_change_sends_nothing(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $choir = Choir::factory()->create();
        $this->recipient($choir);
        $rhythm = $this->rhythm($choir);

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)->call('save')->assertHasNoErrors();

        $this->assertSame(0, RhythmChangeNotice::count());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_rollback_discards_the_notices_and_never_sends(): void
    {
        $choir = Choir::factory()->create();
        [, $user] = $this->recipient($choir);
        $rhythm = $this->rhythm($choir);
        try {
            DB::transaction(function () use ($rhythm): void {
                app(RhythmChangeNotifications::class)->record(null, $rhythm);
                throw new \RuntimeException('Rollback test');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('Rollback test', $exception->getMessage());
        }

        $this->assertSame(0, RhythmChangeNotice::count());
        $this->assertSame(0, $user->notifications()->count());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_disabled_mail_keeps_the_application_notice_and_records_the_email_limit(): void
    {
        config(['mail.delivery_enabled' => false]);
        $choir = Choir::factory()->create();
        [, $user] = $this->recipient($choir);
        $this->recordChange($this->rhythm($choir));

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame('disabled', RhythmChangeNotice::sole()->email_status);
        Mail::assertNothingSent();
    }

    public function test_rejected_email_is_retryable_without_duplicating_the_application_copy(): void
    {
        $choir = Choir::factory()->create();
        [, $user] = $this->recipient($choir);
        $pending = Mockery::mock(PendingMail::class);
        $calls = 0;
        $pending->shouldReceive('send')->twice()->andReturnUsing(function () use (&$calls) {
            if (++$calls === 1) {
                throw new MailDeliveryRejected('Explicit rejection');
            }

            return null;
        });
        Mail::shouldReceive('to')->with('contact@example.test')->twice()->andReturn($pending);

        $this->recordChange($this->rhythm($choir));
        $this->assertSame('failed', RhythmChangeNotice::sole()->email_status);
        app(RhythmChangeNotifications::class)->deliverPending();
        app(RhythmChangeNotifications::class)->deliverPending();

        $this->assertSame(1, $user->notifications()->count());
        $this->assertSame('accepted', RhythmChangeNotice::sole()->email_status);
        $this->assertSame(2, RhythmChangeNotice::sole()->attempts);
    }

    public function test_uncertain_email_is_not_automatically_sent_again(): void
    {
        $choir = Choir::factory()->create();
        [, $user] = $this->recipient($choir);
        $pending = Mockery::mock(PendingMail::class);
        $pending->shouldReceive('send')->once()->andThrow(new \RuntimeException('Unknown transport result'));
        Mail::shouldReceive('to')->with('contact@example.test')->once()->andReturn($pending);

        $this->recordChange($this->rhythm($choir));
        app(RhythmChangeNotifications::class)->deliverPending();

        $this->assertSame('uncertain', RhythmChangeNotice::sole()->email_status);
        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_members_leaving_the_choir_before_commit_are_not_notified(): void
    {
        $choir = Choir::factory()->create();
        [$member, $user] = $this->recipient($choir);
        $rhythm = $this->rhythm($choir);
        DB::transaction(function () use ($rhythm, $member): void {
            app(RhythmChangeNotifications::class)->record(null, $rhythm);
            $member->update(['status' => 'inactif']);
        });

        $this->assertSame('skipped', RhythmChangeNotice::sole()->application_status);
        $this->assertSame(0, $user->notifications()->count());
        Mail::assertNothingSent();
    }

    public function test_notices_are_isolated_between_tenants(): void
    {
        config(['tenancy.enabled' => true]);
        $registration = app(TenantRegistration::class);
        $alpha = $registration->create(['organization' => 'Chorale Alpha', 'name' => 'Admin Alpha', 'username' => 'alpha', 'email' => 'alpha@example.test', 'password' => 'TestOnlySecret2026!']);
        $beta = $registration->create(['organization' => 'Chorale Beta', 'name' => 'Admin Beta', 'username' => 'beta', 'email' => 'beta@example.test', 'password' => 'TestOnlySecret2026!']);
        $context = app(TenantContext::class);
        $foreign = $context->run($beta->tenant_id, fn () => $this->recipient(Choir::firstOrFail(), 'beta-member@example.test')[1]);
        $context->run($alpha->tenant_id, function (): void {
            $choir = Choir::firstOrFail();
            $this->recipient($choir, 'alpha-member@example.test');
            $this->recordChange($this->rhythm($choir));
            $this->assertSame(1, RhythmChangeNotice::count());
        });
        $context->run($beta->tenant_id, function () use ($foreign): void {
            $this->assertSame(0, RhythmChangeNotice::count());
            $this->assertSame(0, app(RhythmChangeNotifications::class)->deliverPending());
            $this->assertSame(0, $foreign->notifications()->count());
        });
        Mail::assertSentCount(1);
        Mail::assertSent(TenantAnnouncement::class, fn ($mail) => $mail->hasTo('alpha-member@example.test'));
    }

    public function test_removing_an_active_rhythm_notifies_members_of_its_stop(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $choir = Choir::factory()->create();
        [, $user] = $this->recipient($choir);
        $rhythm = $this->rhythm($choir);

        Livewire::test(Rhythms::class)->call('remove', $rhythm->id)->assertHasNoErrors();

        $this->assertStringContainsString('arrêté', $user->notifications()->sole()->data['message']);
        $this->assertSame(1, RhythmChangeNotice::count());
    }

    public function test_scheduler_dry_run_does_not_deliver_pending_change_notices(): void
    {
        $choir = Choir::factory()->create();
        [$member, $user] = $this->recipient($choir);
        RhythmChangeNotice::create(['choir_id' => $choir->id, 'member_id' => $member->id,
            'change_id' => (string) Str::uuid(), 'notification_id' => (string) Str::uuid(),
            'payload' => ['title' => 'Changement de rythme', 'message' => 'Vendredi 19:00',
                'tenant_name' => 'Chorale', 'email_url' => 'https://example.test/chorale']]);

        $this->artisan('chorale:send-reminders', ['--dry-run' => true, '--platform-only' => true])->assertSuccessful();

        $this->assertSame('pending', RhythmChangeNotice::sole()->application_status);
        $this->assertSame(0, $user->notifications()->count());
        Mail::assertNothingSent();
    }

    public function test_inactive_rhythm_changes_and_daily_generation_do_not_send_change_messages(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $choir = Choir::factory()->create();
        $this->recipient($choir);
        $rhythm = $this->rhythm($choir);
        $rhythm->update(['is_active' => false]);

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)->set('venue', 'Autre salle')
            ->call('save')->assertHasNoErrors();
        Livewire::test(Rhythms::class)->call('generate')->assertHasNoErrors();

        $this->assertSame(0, RhythmChangeNotice::count());
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_moving_a_future_rhythm_notifies_each_choir_without_exposing_the_other_choir(): void
    {
        $beforeChoir = Choir::factory()->create(['name' => 'Chorale source', 'slug' => 'source']);
        $afterChoir = Choir::factory()->create(['name' => 'Chorale destination', 'slug' => 'destination']);
        [, $oldUser] = $this->recipient($beforeChoir, 'old@example.test');
        [, $newUser] = $this->recipient($afterChoir, 'new@example.test');
        $rhythm = $this->rhythm($beforeChoir);

        DB::transaction(function () use ($rhythm, $afterChoir): void {
            $before = $rhythm->getRawOriginal();
            $rhythm->update(['choir_id' => $afterChoir->id, 'effective_from' => '2026-12-15']);
            app(RhythmChangeNotifications::class)->record($before, $rhythm);
        });

        $oldMessage = $oldUser->notifications()->sole()->data['message'];
        $newMessage = $newUser->notifications()->sole()->data['message'];
        $this->assertStringContainsString('15/12/2026', $oldMessage);
        $this->assertStringContainsString('arrêté', $oldMessage);
        $this->assertStringNotContainsString('Chorale destination', $oldMessage);
        $this->assertStringContainsString('15/12/2026', $newMessage);
        $this->assertStringNotContainsString('Chorale source', $newMessage);
        Mail::assertSentCount(2);
    }
}
