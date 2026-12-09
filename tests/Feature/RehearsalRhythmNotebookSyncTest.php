<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Livewire\Rehearsals\Rhythms;
use App\Models\Choir;
use App\Models\Member;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\RehearsalRhythm;
use App\Models\User;
use App\Services\PersonalNotebook;
use App\Services\RehearsalPlanner;
use App\Services\RehearsalRhythmRemoval;
use App\Services\RehearsalRhythmSynchronizer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

final class RehearsalRhythmNotebookSyncTest extends TestCase
{
    use RefreshDatabase;

    private function rhythm(): RehearsalRhythm
    {
        return RehearsalRhythm::create([
            'choir_id' => Choir::factory()->create()->id,
            'weekday' => 6,
            'starts_at' => '15:00',
            'ends_at' => '18:00',
            'venue' => 'Salle A',
            'effective_from' => '2026-11-01',
            'is_active' => true,
        ]);
    }

    public function test_changing_weekday_updates_future_notebook_appointments(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $member = Member::factory()->active()->create();
        $rhythm = $this->rhythm();
        $this->assertSame(2, app(RehearsalPlanner::class)->generate(
            CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-15')
        ));

        $before = $rhythm->getRawOriginal();
        $rhythm->update(['weekday' => 7, 'starts_at' => '10:00', 'ends_at' => '12:00', 'venue' => 'Salle B']);
        $counts = app(RehearsalRhythmSynchronizer::class)->synchronize($rhythm, $before);

        $this->assertSame(2, $counts['cancelled']);
        $this->assertSame(0, $counts['protected']);
        $this->assertSame(0, Rehearsal::query()->whereDate('date', '2026-11-07')->where('status', 'planifiee')->count());

        $notebook = app(PersonalNotebook::class)->for($member);
        $times = $notebook['timeline']->where('kind', 'rehearsal')->pluck('at')
            ->map(fn ($date) => $date->format('Y-m-d H:i'))->all();
        $this->assertContains('2026-11-08 10:00', $times);
        $this->assertNotContains('2026-11-07 15:00', $times);
        $this->assertSame('Salle B', Rehearsal::query()
            ->whereDate('date', '2026-11-08')->where('status', 'planifiee')->firstOrFail()->venue);
    }

    public function test_changing_time_updates_untouched_sessions_but_preserves_manual_overrides(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-14'));
        $manual = Rehearsal::query()->whereDate('date', '2026-11-07')->firstOrFail();
        $manual->update(['venue' => 'Salle spéciale']);

        $before = $rhythm->getRawOriginal();
        $rhythm->update(['starts_at' => '16:00', 'venue' => 'Salle B']);
        $counts = app(RehearsalRhythmSynchronizer::class)->synchronize($rhythm, $before);

        $this->assertSame(1, $counts['protected']);
        $this->assertSame('Salle spéciale', $manual->fresh()->venue);
        $this->assertSame('15:00', $manual->fresh()->starts_at);
        $this->assertSame('16:00', Rehearsal::query()
            ->whereDate('date', '2026-11-14')->where('rehearsal_rhythm_id', $rhythm->id)->firstOrFail()->starts_at);
    }

    public function test_legacy_reconciliation_repairs_old_appointments_without_overwriting_manually_edited_sessions(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $member = Member::factory()->active()->create();
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(
            CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-14')
        );
        $custom = Rehearsal::query()->whereDate('date', '2026-11-14')->firstOrFail();
        $this->travel(1)->minutes();
        $custom->update(['venue' => 'Séance déplacée manuellement']);

        // Simulate a historical rhythm edit made by the old system: no sync ran.
        $rhythm->update(['weekday' => 7, 'starts_at' => '10:00', 'venue' => 'Salle B']);
        Livewire::test(Rhythms::class)->call('repairNotebook', $rhythm->id)->assertHasNoErrors();

        $this->assertSame(EventStatus::Annulee, Rehearsal::query()
            ->whereDate('date', '2026-11-07')->firstOrFail()->status);
        $this->assertSame('Séance déplacée manuellement', $custom->fresh()->venue);
        $appointments = app(PersonalNotebook::class)->for($member)['timeline']
            ->where('kind', 'rehearsal')->pluck('at')
            ->map(fn ($date) => $date->format('Y-m-d H:i'))->all();
        $this->assertContains('2026-11-08 10:00', $appointments);
        $this->assertNotContains('2026-11-07 15:00', $appointments);
    }

    public function test_returning_to_old_weekday_recovers_only_auto_cancelled_appointments(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $rhythm = $this->rhythm();
        $planner = app(RehearsalPlanner::class);
        $sync = app(RehearsalRhythmSynchronizer::class);
        $planner->generate(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-14'));
        $saturday = Rehearsal::query()->whereDate('date', '2026-11-07')->firstOrFail();
        $originalId = $saturday->id;

        $before = $rhythm->getRawOriginal();
        $rhythm->update(['weekday' => 7, 'starts_at' => '10:00']);
        $sync->synchronize($rhythm, $before);
        $this->assertSame(EventStatus::Annulee, $saturday->fresh()->status);

        $before = $rhythm->getRawOriginal();
        $rhythm->update(['weekday' => 6, 'starts_at' => '15:00']);
        $sync->synchronize($rhythm, $before);
        $this->assertSame(EventStatus::Planifiee, $saturday->fresh()->status);
        $this->assertSame(RehearsalRhythmSynchronizer::GENERATED_NOTE, $saturday->fresh()->notes);
        $this->assertSame($originalId, Rehearsal::query()
            ->whereDate('date', '2026-11-07')->where('status', 'planifiee')->firstOrFail()->id);
        $this->assertSame(1, Rehearsal::query()->whereDate('date', '2026-11-07')->count());
    }

    public function test_obsolete_sessions_are_cancelled_even_after_platform_notifications_without_deleting_history(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(
            CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07')
        );
        $session = Rehearsal::query()->firstOrFail();
        $user = User::factory()->create();
        NotificationDispatch::query()->create([
            'user_id' => $user->id,
            'fingerprint' => 'test-rehearsal-notified-'.$session->id,
            'kind' => 'rehearsal',
            'subject_type' => $session->getMorphClass(),
            'subject_id' => $session->id,
            'scheduled_for' => $session->date,
            'notified_at' => now(),
        ]);

        $previous = $rhythm->getRawOriginal();
        $rhythm->update(['weekday' => 7, 'starts_at' => '11:00']);
        $result = app(RehearsalRhythmSynchronizer::class)->synchronize($rhythm, $previous);
        $this->assertSame(0, $result['protected']);
        $this->assertSame(1, $result['cancelled']);
        $this->assertSame(EventStatus::Annulee, $session->fresh()->status);
        $this->assertSame('15:00', $session->fresh()->starts_at);
        $this->assertSame(1, NotificationDispatch::query()->where('subject_id', $session->id)->count());
    }

    public function test_manually_cancelled_rehearsals_are_never_reactivated_by_schedule_generation(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $rhythm = $this->rhythm();
        $planner = app(RehearsalPlanner::class);
        $planner->generate(CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07'));
        $session = Rehearsal::query()->firstOrFail();
        $session->update(['status' => EventStatus::Annulee->value]);
        $this->assertSame(0, $planner->generate(CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07')));
        $this->assertSame(1, Rehearsal::query()->count());
        $this->assertSame(EventStatus::Annulee, $session->fresh()->status);
    }

    public function test_synchronizing_one_rhythm_does_not_generate_all_other_choir_rhythms(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $rhythm = $this->rhythm();
        $other = RehearsalRhythm::create([
            'choir_id' => $rhythm->choir_id,
            'weekday' => 3,
            'starts_at' => '17:00',
            'effective_from' => '2026-11-01',
            'is_active' => true,
        ]);
        $counts = app(RehearsalRhythmSynchronizer::class)->synchronize($rhythm, null);
        $this->assertGreaterThan(0, $counts['created']);
        $this->assertSame(0, Rehearsal::query()->where('rehearsal_rhythm_id', $other->id)->count());
    }

    public function test_livewire_rhythm_save_immediately_changes_notebook_schedule(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $member = Member::factory()->active()->create();
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(
            CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-14')
        );

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('weekday', '7')
            ->set('starts_at', '11:00')
            ->set('ends_at', '13:00')
            ->call('save')
            ->assertHasNoErrors();

        $dates = app(PersonalNotebook::class)->for($member)['timeline']
            ->where('kind', 'rehearsal')->pluck('at')
            ->map(fn ($date) => $date->format('Y-m-d H:i'))->all();
        $this->assertContains('2026-11-08 11:00', $dates);
        $this->assertNotContains('2026-11-07 15:00', $dates);
    }

    public function test_livewire_save_repairs_untouched_future_sessions_created_before_rhythm_linking(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        Rehearsal::create([
            'choir_id' => $rhythm->choir_id, 'date' => '2026-11-07', 'starts_at' => '15:00', 'ends_at' => '18:00',
            'venue' => 'Salle A', 'type' => 'repetition', 'status' => 'planifiee', 'is_special' => false,
            'notes' => RehearsalRhythmSynchronizer::GENERATED_NOTE,
        ]);

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('weekday', '7')->set('starts_at', '10:00')->set('ends_at', '12:00')->set('venue', 'Salle B')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(EventStatus::Annulee, Rehearsal::query()->whereDate('date', '2026-11-07')->firstOrFail()->status);
        $this->assertSame('10:00', Rehearsal::query()->whereDate('date', '2026-11-08')->where('status', 'planifiee')->firstOrFail()->starts_at);
    }

    public function test_future_effective_date_versions_a_rhythm_without_a_calendar_gap(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-22'));

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('effective_from', '2026-11-15')->set('weekday', '7')->set('starts_at', '10:00')->set('ends_at', '12:00')
            ->call('save')->assertHasNoErrors();

        $this->assertSame('15:00', Rehearsal::query()->whereDate('date', '2026-11-14')->where('status', 'planifiee')->firstOrFail()->starts_at);
        $this->assertSame('10:00', Rehearsal::query()->whereDate('date', '2026-11-15')->where('status', 'planifiee')->firstOrFail()->starts_at);
        $this->assertSame('2026-11-14', $rhythm->fresh()->effective_until->toDateString());
    }

    public function test_retired_rhythm_no_longer_appears_in_notebook_but_past_records_are_kept(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $user = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($user);
        $member = Member::factory()->active()->create();
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-14'));

        $sessionIds = Rehearsal::query()->where('rehearsal_rhythm_id', $rhythm->id)->pluck('id');
        $this->assertSame('deleted', app(RehearsalRhythmRemoval::class)->remove($rhythm->id));
        $this->assertNull($rhythm->fresh());
        $this->assertSame(2, Rehearsal::query()->whereIn('id', $sessionIds)->whereNull('rehearsal_rhythm_id')->count());
        $this->assertSame(2, Rehearsal::query()->whereIn('id', $sessionIds)
            ->where('status', EventStatus::Annulee->value)->count());
        $this->assertSame(0, app(PersonalNotebook::class)->for($member)['timeline']
            ->where('kind', 'rehearsal')->count());
    }

    public function test_successive_livewire_edits_keep_automatically_updated_sessions_in_sync(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07'));
        $session = Rehearsal::query()->sole();
        $this->travel(1)->minutes();

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('starts_at', '16:00')->call('save')->assertHasNoErrors();
        $this->assertSame('16:00', $session->fresh()->starts_at);
        $this->travel(1)->minutes();

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('weekday', '7')->set('starts_at', '10:00')->call('save')->assertHasNoErrors();

        $this->assertSame(EventStatus::Annulee, $session->fresh()->status);
        $this->assertSame('10:00', Rehearsal::query()->where('rehearsal_rhythm_id', $rhythm->id)
            ->whereDate('date', '2026-11-08')->where('status', 'planifiee')->sole()->starts_at);
        $this->assertSame(0, Rehearsal::query()->where('rehearsal_rhythm_id', $rhythm->id)
            ->where('status', 'planifiee')->get()->filter(fn ($session) => $session->date->dayOfWeekIso !== 7)->count());
    }

    public function test_livewire_save_preserves_a_manual_override_made_in_the_creation_second(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07'));
        $session = Rehearsal::query()->sole();
        $session->update(['venue' => 'Lieu personnalisé']);

        Livewire::test(Rhythms::class)->call('edit', $rhythm->id)
            ->set('starts_at', '16:00')->call('save')->assertHasNoErrors();

        $this->assertSame('Lieu personnalisé', $session->fresh()->venue);
        $this->assertSame('15:00', $session->fresh()->starts_at);
    }

    public function test_removal_does_not_cancel_a_legacy_session_from_another_weekly_slot(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        $legacy = Rehearsal::create([
            'choir_id' => $rhythm->choir_id, 'date' => '2026-11-08', 'starts_at' => '10:00', 'ends_at' => '12:00',
            'venue' => 'Salle A', 'type' => 'repetition', 'status' => 'planifiee', 'is_special' => false,
            'notes' => RehearsalRhythmSynchronizer::GENERATED_NOTE,
        ]);

        app(RehearsalRhythmRemoval::class)->remove($rhythm->id);

        $this->assertSame(EventStatus::Planifiee, $legacy->fresh()->status);
    }

    public function test_new_rhythm_can_explicitly_replace_an_existing_rhythm_from_its_start_date(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-22'));
        $this->travel(1)->minutes();

        Livewire::test(Rhythms::class)->set('choir_id', (string) $rhythm->choir_id)
            ->set('replaces_id', (string) $rhythm->id)
            ->set('effective_from', '2026-11-15')->set('weekday', '7')
            ->set('starts_at', '10:00')->set('ends_at', '12:00')
            ->call('save')->assertHasNoErrors();

        $this->assertSame('2026-11-14', $rhythm->fresh()->effective_until->toDateString());
        $this->assertSame(1, Rehearsal::query()->whereDate('date', '2026-11-14')->where('status', 'planifiee')->count());
        $this->assertSame(0, Rehearsal::query()->whereDate('date', '2026-11-21')->where('status', 'planifiee')->count());
        $this->assertSame('10:00', Rehearsal::query()->whereDate('date', '2026-11-15')->where('status', 'planifiee')->sole()->starts_at);
    }

    public function test_new_schedule_replaces_the_only_current_rhythm_by_default(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-11-07'), CarbonImmutable::parse('2026-11-07'));

        Livewire::test(Rhythms::class)->set('choir_id', (string) $rhythm->choir_id)
            ->assertSet('replaces_id', (string) $rhythm->id)
            ->set('weekday', '7')->set('starts_at', '10:00')
            ->call('save')->assertHasNoErrors();

        $this->assertSame('2026-11-03', $rhythm->fresh()->effective_until->toDateString());
        $this->assertSame(0, Rehearsal::query()->whereDate('date', '2026-11-07')->where('status', 'planifiee')->count());
        $this->assertSame(1, Rehearsal::query()->whereDate('date', '2026-11-08')->where('status', 'planifiee')->count());
    }

    public function test_multiple_current_rhythms_require_an_explicit_replacement_choice(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        RehearsalRhythm::create([
            'choir_id' => $rhythm->choir_id, 'weekday' => 7, 'starts_at' => '10:00',
            'effective_from' => '2026-11-01', 'is_active' => true,
        ]);

        Livewire::test(Rhythms::class)->set('choir_id', (string) $rhythm->choir_id)
            ->assertSet('replaces_id', '')->call('save')->assertHasErrors('replaces_id');

        $this->assertNull($rhythm->fresh()->effective_until);
        $this->assertSame(2, RehearsalRhythm::query()->count());
    }

    public function test_replacement_cannot_target_a_rhythm_from_a_different_choir(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        $other = Choir::factory()->create(['name' => 'Chorale secondaire', 'slug' => 'chorale-secondaire']);

        Livewire::test(Rhythms::class)->set('choir_id', (string) $other->id)
            ->set('replaces_id', (string) $rhythm->id)->call('save')->assertHasErrors('replaces_id');
        $this->assertTrue($rhythm->fresh()->is_active);
        $this->assertNull($rhythm->fresh()->effective_until);
    }

    public function test_removing_a_used_rhythm_keeps_past_and_personalized_rehearsals(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-04 09:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $rhythm = $this->rhythm();
        app(RehearsalPlanner::class)->generate(CarbonImmutable::parse('2026-10-31'), CarbonImmutable::parse('2026-11-14'));
        $future = Rehearsal::query()->whereDate('date', '2026-11-07')->sole();
        $custom = Rehearsal::query()->whereDate('date', '2026-11-14')->sole();
        $past = Rehearsal::factory()->create(['choir_id' => $rhythm->choir_id, 'rehearsal_rhythm_id' => $rhythm->id, 'date' => '2026-10-31']);
        $this->travel(1)->minutes();
        $custom->update(['venue' => 'Lieu personnalisé']);

        Livewire::test(Rhythms::class)->call('remove', $rhythm->id)->assertHasNoErrors();
        $this->assertNull($rhythm->fresh());
        $this->assertSame(EventStatus::Annulee, $future->fresh()->status);
        $this->assertSame(EventStatus::Planifiee, $custom->fresh()->status);
        $this->assertSame('Lieu personnalisé', $custom->fresh()->venue);
        $this->assertNotNull($past->fresh());
        $this->assertNull($past->fresh()->rehearsal_rhythm_id);
    }

    public function test_rhythms_are_sorted_by_next_actual_occurrence_with_inactive_and_expired_last(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-06 16:00:00'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $saturday = $this->rhythm();
        $monday = RehearsalRhythm::create([
            'choir_id' => $saturday->choir_id, 'weekday' => 1, 'starts_at' => '15:00',
            'effective_from' => '2026-11-01', 'is_active' => true,
        ]);
        $future = RehearsalRhythm::create([
            'choir_id' => $saturday->choir_id, 'weekday' => 6, 'starts_at' => '10:00',
            'effective_from' => '2026-12-01', 'is_active' => true,
        ]);
        $inactive = RehearsalRhythm::create([
            'choir_id' => $saturday->choir_id, 'weekday' => 7, 'starts_at' => '09:00',
            'effective_from' => '2026-11-01', 'is_active' => false,
        ]);
        $expired = RehearsalRhythm::create([
            'choir_id' => $saturday->choir_id, 'weekday' => 5, 'starts_at' => '15:00',
            'effective_from' => '2026-10-01', 'effective_until' => '2026-11-06', 'is_active' => true,
        ]);

        $this->assertSame('2026-11-07 15:00', $saturday->nextOccurrence()->format('Y-m-d H:i'));
        $this->assertSame('2026-12-05 10:00', $future->nextOccurrence()->format('Y-m-d H:i'));
        $this->assertNull($inactive->nextOccurrence());
        $this->assertNull($expired->nextOccurrence());
        Livewire::test(Rhythms::class)->assertViewHas('rhythms', fn ($rhythms) => $rhythms->take(3)->modelKeys() === [$saturday->id, $monday->id, $future->id]
        );
    }
}
