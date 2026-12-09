<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Models\Choir;
use App\Models\NotificationDispatch;
use App\Models\Rehearsal;
use App\Models\RehearsalRhythm;
use App\Models\User;
use App\Services\RehearsalPlanner;
use App\Services\RehearsalRhythmSynchronizer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RehearsalOrphanReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_wednesday_and_friday_repair_cancels_old_saturday_even_with_a_sent_reminder(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00:00'));
        $choir = Choir::factory()->create();
        foreach ([3, 5] as $weekday) {
            $rhythms[$weekday] = RehearsalRhythm::create([
                'choir_id' => $choir->id, 'weekday' => $weekday, 'starts_at' => '19:00', 'ends_at' => '21:00',
                'effective_from' => '2026-12-07', 'is_active' => true,
            ]);
        }
        $attributes = [
            'choir_id' => $choir->id, 'starts_at' => '19:00', 'ends_at' => '21:00',
            'type' => 'repetition', 'status' => 'planifiee', 'is_special' => false,
            'notes' => RehearsalRhythmSynchronizer::GENERATED_NOTE,
        ];
        $wednesday = Rehearsal::create($attributes + ['date' => '2026-12-09']);
        $friday = Rehearsal::create($attributes + ['date' => '2026-12-11']);
        $saturday = Rehearsal::create($attributes + ['date' => '2026-12-12']);
        $past = Rehearsal::create($attributes + ['date' => '2026-12-05']);
        $custom = Rehearsal::create($attributes + ['date' => '2026-12-19']);
        $this->travel(1)->minutes();
        $custom->update(['venue' => 'Lieu personnalisé']);
        NotificationDispatch::create([
            'user_id' => User::factory()->create()->id, 'fingerprint' => 'old-saturday',
            'kind' => 'rehearsal', 'subject_type' => $saturday->getMorphClass(), 'subject_id' => $saturday->id,
            'scheduled_for' => $saturday->date, 'notified_at' => now(),
        ]);

        $preview = app(RehearsalRhythmSynchronizer::class)->reconcileOrphans($choir->id, true);
        $this->assertSame(EventStatus::Planifiee, $saturday->fresh()->status);
        $this->assertNull($wednesday->fresh()->rehearsal_rhythm_id);
        $counts = app(RehearsalRhythmSynchronizer::class)->reconcileOrphans($choir->id);

        $this->assertSame(['linked' => 2, 'cancelled' => 1, 'protected' => 1], $counts);
        $this->assertSame($preview, $counts);
        $this->assertSame(EventStatus::Annulee, $saturday->fresh()->status);
        $this->assertSame($rhythms[3]->id, $wednesday->fresh()->rehearsal_rhythm_id);
        $this->assertSame($rhythms[5]->id, $friday->fresh()->rehearsal_rhythm_id);
        $this->assertSame(EventStatus::Planifiee, $past->fresh()->status);
        $this->assertSame(EventStatus::Planifiee, $custom->fresh()->status);
        $this->assertSame(1, NotificationDispatch::where('subject_id', $saturday->id)->count());
        $this->assertSame(0, app(RehearsalRhythmSynchronizer::class)->reconcileOrphans($choir->id)['cancelled']);

        app(RehearsalPlanner::class)->generate(CarbonImmutable::today(), CarbonImmutable::today()->addDays(10));
        $this->assertSame(1, Rehearsal::whereDate('date', '2026-12-11')->where('status', 'planifiee')->count());
        $this->assertSame(EventStatus::Annulee, $saturday->fresh()->status);
    }

    public function test_reconciliation_preserves_individual_rehearsals_reports_and_unrelated_choirs(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 09:00:00'));
        $choir = Choir::factory()->create(['slug' => 'first']);
        $other = Choir::factory()->create(['slug' => 'second']);
        $auto = [
            'date' => '2026-12-12', 'starts_at' => '19:00', 'ends_at' => '21:00',
            'type' => 'repetition', 'status' => 'planifiee', 'notes' => RehearsalRhythmSynchronizer::GENERATED_NOTE,
        ];
        $report = Rehearsal::create($auto + ['choir_id' => $choir->id, 'ai_report' => 'Travail préparé']);
        $special = Rehearsal::create($auto + ['choir_id' => $choir->id, 'is_special' => true]);
        $manual = Rehearsal::create($auto + ['choir_id' => $choir->id, 'created_by' => User::factory()->create()->id]);
        $edited = Rehearsal::create($auto + ['choir_id' => $choir->id]);
        $edited->update(['venue' => 'Personnalisée dans la même seconde']);
        $unrelated = Rehearsal::create($auto + ['choir_id' => $other->id]);

        app(RehearsalRhythmSynchronizer::class)->reconcileOrphans($choir->id);

        foreach ([$report, $special, $manual, $edited, $unrelated] as $session) {
            $this->assertSame(EventStatus::Planifiee, $session->fresh()->status);
        }
    }
}
