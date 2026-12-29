<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Livewire\Rehearsals\Index;
use App\Livewire\Reminders\History;
use App\Mail\MailDeliveryRejected;
use App\Mail\TenantAnnouncement;
use App\Models\Member;
use App\Models\Rehearsal;
use App\Models\Reminder;
use App\Models\User;
use App\Notifications\PlatformReminderNotification;
use App\Services\PlatformReminderDispatcher;
use App\Services\ReminderDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

final class RehearsalCancellationNoticeTest extends TestCase
{
    use RefreshDatabase;

    private Rehearsal $rehearsal;

    private User $singer;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-15 10:00:00');
        Mail::fake();
        Notification::fake();
        config(['chorale.reminders.enabled' => true, 'chorale.reminders.queued' => false, 'mail.delivery_enabled' => true]);
        $member = Member::factory()->active()->create(['email' => 'choriste@example.test', 'notify_email' => true, 'notify_sms' => false]);
        $this->singer = User::factory()->role(UserRole::Choriste)->create(['member_id' => $member->id]);
        $this->rehearsal = Rehearsal::factory()->create(['choir_id' => null, 'date' => '2026-10-17', 'starts_at' => '18:00', 'status' => 'planifiee', 'is_special' => false]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function remind(): void
    {
        app(ReminderDispatcher::class)->dispatchForRehearsal($this->rehearsal->fresh());
        $this->travel(5)->minutes();
    }

    private function change(array $data): void
    {
        $this->rehearsal->fresh()->update($data);
        $this->travel(5)->minutes();
    }

    private function announced(string $kind): int
    {
        return Reminder::query()->where('kind', $kind)->where('status', 'envoye')->count();
    }

    public function test_only_members_already_told_hear_about_the_cancellation(): void
    {
        $this->change(['status' => 'annulee']);
        $this->assertSame(0, Reminder::count());

        $this->change(['status' => 'planifiee']);
        $this->remind();
        Member::factory()->active()->create(['email' => 'nouveau@example.test', 'notify_email' => true]);
        $this->change(['status' => 'annulee']);

        $this->assertSame(2, $this->announced('annulation'));
        Mail::assertSent(TenantAnnouncement::class, 1);
        Mail::assertSent(TenantAnnouncement::class, fn ($mail) => $mail->hasTo('choriste@example.test')
            && str_contains($mail->render(), 'samedi 17 octobre à 18:00 est annulée'));
        Notification::assertSentTo($this->singer, PlatformReminderNotification::class, fn ($n) => $n->toDatabase($this->singer)['title'] === 'Répétition annulée');
    }

    public function test_the_message_names_the_slot_that_was_announced(): void
    {
        $this->remind();
        $this->change(['status' => 'annulee', 'date' => '2026-10-24', 'starts_at' => '09:00']);
        $this->assertStringContainsString('17 octobre à 18:00', Reminder::where('kind', 'annulation')->firstOrFail()->body);
    }

    public function test_changing_their_mind_keeps_members_informed_without_duplicates(): void
    {
        $this->remind();
        $this->change(['status' => 'annulee']);
        $this->change(['notes' => 'Salle fermée']);
        Mail::assertSent(TenantAnnouncement::class, 1);

        $this->change(['status' => 'planifiee']);
        $this->assertSame(2, $this->announced('maintien'));
        $this->change(['status' => 'annulee']);
        Mail::assertSent(TenantAnnouncement::class, 3);
        $this->assertSame(6, Reminder::count());
    }

    public function test_deleting_an_announced_rehearsal_cancels_it_instead(): void
    {
        $this->remind();
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        Livewire::test(Index::class)->call('delete', $this->rehearsal->id)->assertHasNoErrors();
        $this->assertSame('annulee', $this->rehearsal->fresh()->status->value);
        $this->assertSame(2, $this->announced('annulation'));
        Livewire::test(History::class)->assertSee('Annulation');

        $quiet = Rehearsal::factory()->create(['date' => '2026-10-30', 'status' => 'planifiee', 'rehearsal_rhythm_id' => null]);
        Livewire::test(Index::class)->call('delete', $quiet->id);
        $this->assertModelMissing($quiet);
    }

    public function test_members_told_by_the_early_reminder_are_informed_too(): void
    {
        config(['chorale.reminders.platform_days' => [7]]);
        $this->rehearsal->update(['date' => '2026-10-22']);
        app(PlatformReminderDispatcher::class)->dispatchAll();
        $this->assertSame(0, Reminder::count());
        $this->travel(5)->minutes();
        $this->change(['status' => 'annulee']);
        $this->assertSame(['application', 'mail'], Reminder::where('kind', 'annulation')->orderBy('channel')->toBase()->pluck('channel')->all());
    }

    public function test_nothing_is_sent_for_a_past_rehearsal_a_removed_member_or_disabled_reminders(): void
    {
        $this->remind();
        config(['chorale.reminders.enabled' => false]);
        $this->change(['status' => 'annulee']);
        config(['chorale.reminders.enabled' => true]);
        $this->rehearsal->fresh()->updateQuietly(['status' => 'planifiee']);
        $this->singer->member->update(['status' => 'inactif']);
        $this->change(['status' => 'annulee']);
        $this->rehearsal->fresh()->updateQuietly(['status' => 'planifiee']);
        $this->singer->member->update(['status' => 'actif']);
        $this->travelTo('2026-10-17 18:30:00');
        $this->change(['status' => 'annulee']);

        Mail::assertNotSent(TenantAnnouncement::class);
        $this->assertSame(0, $this->announced('annulation'));
    }

    public function test_a_refused_message_is_retried_and_never_blocks_the_cancellation(): void
    {
        $this->remind();
        $mailer = Mail::getFacadeRoot();
        Mail::swap(new class
        {
            public function to(): never
            {
                throw new MailDeliveryRejected('refus');
            }
        });
        $this->change(['status' => 'annulee']);
        $this->assertSame('annulee', $this->rehearsal->fresh()->status->value);
        $entry = Reminder::where('kind', 'annulation')->where('channel', 'mail')->firstOrFail();
        $this->assertSame('echec', $entry->status->value);

        Mail::swap($mailer);
        app(ReminderDispatcher::class)->dispatchAll();
        Mail::assertSent(TenantAnnouncement::class, 1);
        $this->assertSame('envoye', $entry->fresh()->status->value);
    }
}
